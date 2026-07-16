# AUDIT DE CONFORMITÉ — ANALYSE_PROJET.md vs CDC
## Application Gestion des Bulletins LP ASUR — INPTIC
> Document produit après comparaison ligne à ligne entre ANALYSE_PROJET.md et CDC v1.0  
> Statut : Liste exhaustive des écarts, manques et améliorations à apporter

---

## RÉSUMÉ EXÉCUTIF

| Catégorie | Éléments conformes | Manques / Écarts | Erreurs |
|-----------|-------------------|-----------------|---------|
| Base de données | 9 tables présentes | 5 colonnes manquantes, 2 tables à corriger | 1 redondance critique |
| Règles métier | 4/10 documentées | 6 règles absentes ou incomplètes | 2 erreurs de logique |
| Sécurité / Accès | Middleware rôle présent | Policies absentes, faille /register | 2 failles critiques |
| Fonctionnalités | ~60% couvertes | PDF bulletin absent, stats absent, batch incomplet | 3 fonctionnalités manquantes |
| Architecture | Structure MVC correcte | Events/Jobs/Queue absents | Performance non garantie |

---

# SECTION 1 — BASE DE DONNÉES

## ✅ Ce qui est conforme

- Les 14 tables métier principales sont présentes : `roles`, `utilisateurs`, `etudiants`, `annees_universitaires`, `semestres`, `ues`, `matieres`, `evaluations`, `absences`, `moyennes_matieres`, `moyennes_ues`, `resultats_semestres`, `resultats_annuels`, `parametres`, `audit_logs`
- La table `enseignant_matiere` (Many-to-Many enseignant ↔ matière) est présente
- Les FK principales sont définies
- La table `audit_logs` avec `old_values / new_values` en JSON est conforme

---

## ❌ PROBLÈME CRITIQUE 1 — Redondance des notes dans `moyennes_matieres`

**Constat actuel :**
```
evaluations      → (id_etudiant, id_matiere, type='CC', note)
evaluations      → (id_etudiant, id_matiere, type='Examen', note)
evaluations      → (id_etudiant, id_matiere, type='Rattrapage', note)
moyennes_matieres → (id_etudiant, id_matiere, note_cc, note_examen, note_rattrapage, ...)
```

Les notes CC/Examen/Rattrapage sont **stockées deux fois** : une fois dans `evaluations` (3 lignes séparées par type) et une fois dénormalisées dans `moyennes_matieres`. C'est une dette technique majeure :
- Risque de désynchronisation entre les deux tables
- Quelle est la source de vérité lors d'une modification ?
- Doublons lors d'un import Excel

**Correction recommandée — deux options :**

**Option A (recommandée) :** Unifier dans `evaluations` avec une seule ligne par (étudiant, matière) :
```sql
-- Une seule ligne par couple (étudiant, matière)
evaluations : id_etudiant, id_matiere, note_cc, note_examen, note_rattrapage,
              created_by, updated_by, created_at, updated_at
              UNIQUE (id_etudiant, id_matiere)
```
Supprimer note_cc/note_examen/note_rattrapage de `moyennes_matieres`.

**Option B (conserver la structure actuelle) :** Supprimer note_cc, note_examen, note_rattrapage de `moyennes_matieres` et lire toujours depuis `evaluations`.

---

## ❌ PROBLÈME CRITIQUE 2 — `matieres` manque les pondérations CC/Exam

**Constat :** La table `matieres` n'a pas de colonnes `cc_weight` / `exam_weight`.

**CDC (section 5.1)** : "Paramétrage des pondérations CC/Examen (40%/60% par défaut, **modifiable**)"

Sans ces colonnes sur la matière, il est impossible d'avoir des pondérations différentes par matière. Si tout est global (via `parametres`), une modification impacte TOUTES les matières en même temps.

**Correction à apporter :**
```sql
ALTER TABLE matieres
  ADD COLUMN cc_weight  DECIMAL(4,2) NOT NULL DEFAULT 0.40,
  ADD COLUMN exam_weight DECIMAL(4,2) NOT NULL DEFAULT 0.60;
-- + contrainte : cc_weight + exam_weight = 1.00
```

---

## ❌ PROBLÈME 3 — `etudiants` sans lien vers `annees_universitaires`

**Constat :** La table `etudiants` n'a pas de colonne `id_annee`.

**Impact :** Il est impossible de savoir à quelle promotion (2024-2025, 2025-2026...) appartient un étudiant. La route `/secretariat/etudiants` retourne tous les étudiants de toutes les années en même temps, sans filtrage.

**Correction :**
```sql
ALTER TABLE etudiants
  ADD COLUMN id_annee INTEGER NOT NULL,
  ADD FOREIGN KEY (id_annee) REFERENCES annees_universitaires(id_annee);
```

---

## ❌ PROBLÈME 4 — `enseignant_matiere` sans année universitaire

**Constat :** La table `enseignant_matiere` n'a que (id_utilisateur, id_matiere).

**Impact :** Un enseignant assigné à une matière en 2024-2025 reste assigné toutes les années suivantes. Il n'y a pas de notion d'année dans l'assignation.

**Correction :**
```sql
ALTER TABLE enseignant_matiere
  ADD COLUMN id_annee INTEGER NOT NULL,
  ADD FOREIGN KEY (id_annee) REFERENCES annees_universitaires(id_annee),
  -- Changer la PK composite :
  ADD UNIQUE (id_utilisateur, id_matiere, id_annee);
```

---

## ❌ PROBLÈME 5 — `moyennes_matieres` manque la distinction brute/nette

**Constat :** La table `moyennes_matieres` n'a qu'une colonne `moyenne` et une colonne `penalite_absence`.

**CDC (règle métier RM-02)** : La pénalité est déduite de la moyenne brute pour obtenir une moyenne nette. Les bulletins doivent afficher les deux (la moyenne calculée et la pénalité appliquée).

**Correction :**
```sql
-- Renommer et ajouter :
ALTER TABLE moyennes_matieres
  ADD COLUMN moyenne_brute DECIMAL(5,2) NULL COMMENT 'Avant pénalité',
  CHANGE COLUMN moyenne moyenne_nette DECIMAL(5,2) NULL COMMENT 'Après pénalité (= source de vérité pour calculs)';
```

---

## ❌ PROBLÈME 6 — `resultats_annuels` / `resultats_semestres` : types string au lieu d'ENUM

**Constat :**
- `decision_jury` : `string(50)` — pas d'ENUM
- `mention` : `string(20)` — pas d'ENUM
- `decision` dans `resultats_semestres` : `string(50)` — pas d'ENUM

**Problème :** Sans ENUM, rien n'empêche d'écrire "Diplômée" au lieu de "Diplômé(e)", "passable" au lieu de "Passable", etc. Les comparaisons applicatives deviennent fragiles.

**Correction :**
```sql
-- resultats_annuels
ALTER TABLE resultats_annuels
  MODIFY COLUMN decision_jury ENUM('diplome','reprise_soutenance','redouble') NULL,
  MODIFY COLUMN mention ENUM('passable','assez_bien','bien','tres_bien') NULL;

-- resultats_semestres
ALTER TABLE resultats_semestres
  MODIFY COLUMN decision ENUM('valide','non_valide','admissible_s6') NOT NULL DEFAULT 'non_valide';
```

---

## ❌ PROBLÈME 7 — `semestres` manque un champ `ordre`

**Constat :** La table `semestres` n'a que `libelle` (ex: "S5"). Pour calculer la moyenne annuelle = (S5 + S6) / 2, le code doit déduire l'ordre depuis le libellé (string parsing fragile).

**Correction :**
```sql
ALTER TABLE semestres
  ADD COLUMN ordre TINYINT UNSIGNED NOT NULL COMMENT '5 pour S5, 6 pour S6';
```

---

## ⚠️ AMÉLIORATION 8 — Contraintes UNIQUE manquantes sur les tables de résultats

Les contraintes UNIQUE sur les couples métier ne sont pas documentées (et probablement absentes en base) :

```sql
-- Empêcher les doublons silencieux
ALTER TABLE moyennes_matieres  ADD UNIQUE (id_etudiant, id_matiere);
ALTER TABLE moyennes_ues       ADD UNIQUE (id_etudiant, id_ue);
ALTER TABLE resultats_semestres ADD UNIQUE (id_etudiant, id_semestre);
ALTER TABLE resultats_annuels  ADD UNIQUE (id_etudiant, id_annee);
ALTER TABLE absences           ADD UNIQUE (id_etudiant, id_matiere);
```
Sans ces contraintes, un bug de recalcul peut créer des lignes dupliquées invisibles.

---

## ⚠️ AMÉLIORATION 9 — `audit_logs` manque `user_agent`

**CDC (section 8.2)** : "Journalisation de toutes les modifications portant sur les notes et absences (horodatage, utilisateur responsable)"

La table actuelle est correcte mais `user_agent` (navigateur/client) n'est pas documenté. Mineur mais utile pour les investigations sécurité.

---

# SECTION 2 — RÈGLES MÉTIER

## ✅ Ce qui est documenté

La section 10 (CalculService) liste les méthodes mais ne documente pas les formules. Les méthodes `calculerMoyenneMatiere()`, `calculerMoyenneUe()`, etc. sont présentes.

---

## ❌ RÈGLE MANQUANTE 1 — Note unique sans pondération

**CDC (section 4.1)** : "Si une seule note est disponible (CC ou examen uniquement), elle est retenue comme moyenne sans pondération."

Cette règle n'est **nulle part documentée** dans ANALYSE_PROJET.md. Elle doit être explicitement implémentée dans `CalculService::calculerMoyenneMatiere()`.

**Logique manquante :**
```php
if ($cc !== null && $examen !== null) {
    $brute = ($cc * $cc_weight) + ($examen * $exam_weight);
} elseif ($cc !== null) {
    $brute = $cc;  // ← sans pondération, pas × 0.40
} elseif ($examen !== null) {
    $brute = $examen;  // ← sans pondération
} else {
    $brute = null;
}
```

---

## ❌ RÈGLE MANQUANTE 2 — Plancher à 0 sur la pénalité d'absence

**CDC (règle implicite)** : La pénalité ne peut pas rendre la moyenne négative.

```php
// Cette ligne doit exister dans CalculService :
$nette = max(0, $brute - $penalite);
// Et NON :
$nette = $brute - $penalite;  // ← peut donner une valeur négative
```
Non documenté dans l'analyse, vérifier l'implémentation réelle.

---

## ❌ RÈGLE MANQUANTE 3 — Deux passes obligatoires pour la compensation

**CDC (section 4.5)** : La validation d'une UE par compensation nécessite `moyenne_semestre >= 10`, mais `moyenne_semestre` est elle-même calculée à partir des `moyennes_ues`.

Cela crée une **dépendance en deux passes** :
1. Passe 1 : calculer toutes les moyennes UE → calculer moyenne semestre
2. Passe 2 : valider chaque UE (acquise directement OU compensée selon moy_semestre calculée en passe 1)

Ce point n'est pas documenté dans l'analyse. Si `recalculerDepuisMatiere()` fait tout en une seule passe, la compensation sera incorrecte.

---

## ❌ RÈGLE MANQUANTE 4 — Recalcul cascade complet (ordre des étapes)

L'analyse mentionne simplement "recalcule les moyennes" sans documenter l'ordre obligatoire :

```
1. moyenne_matiere (CC×40% + Exam×60%, ou rattrapage, ou note unique)
2. pénalité_absence appliquée → moyenne_nette
3. moyenne_ue = Σ(moyenne_nette_i × coeff_i) / Σ(coeff_i)
4. moyenne_semestre = Σ(moyenne_ue_j × coeff_ue_j) / Σ(coeff_ue_j)
5. validation UE (directe si ≥10, compensée si moy_semestre ≥10)
6. crédits acquis par UE et total semestre
7. validation semestre (crédits = 30)
8. moyenne_annuelle = (moy_S5 + moy_S6) / 2
9. décision jury + mention
```

Si l'étape 4 est faite après l'étape 5, la compensation sera toujours fausse.

---

## ❌ RÈGLE MANQUANTE 5 — Statistiques de promotion

**CDC (section 5.5)** : "Chaque bulletin intègre : [...] statistiques de promotion (**moyenne classe, min, max, écart-type**)"

Ce calcul n'est **nulle part mentionné** dans l'analyse. Il manque :
- Un service `PromotionStatisticsService` (ou méthodes dans `CalculService`)
- Les données calculées : pour chaque matière/UE/semestre → min, max, moyenne de classe, écart-type

Sans ces données, les bulletins seront non conformes au modèle Excel de référence.

---

## ❌ RÈGLE MANQUANTE 6 — Règle "Reprise de soutenance" paramétrable

**CDC (section 4.7)** : "La règle de diplomation avec reprise de soutenance devra être **paramétrable** dans l'application."

La table `parametres` existe mais le lien avec cette règle spécifique n'est pas documenté. La clé de paramètre correspondante (`reprise_soutenance_active` ou équivalent) n'est pas définie.

---

# SECTION 3 — SÉCURITÉ ET ACCÈS

## ❌ FAILLE CRITIQUE 1 — Route `/register` ouverte

**Constat dans l'analyse (section 5, routes auth) :**
```
/register | GET/POST | RegisteredUserController | create/store
```

**Problème :** Dans un système universitaire fermé, **personne ne doit pouvoir créer son propre compte**. Seul l'administrateur crée des comptes. La route `/register` est une faille de sécurité critique — n'importe qui peut créer un compte étudiant ou autre.

**Correction :** Supprimer la route `/register` ou la restreindre au middleware `role:administrateur`.

---

## ❌ FAILLE CRITIQUE 2 — IDs de rôle codés en dur

**Constat (section 16, bugs potentiels)** : "certains IDs de rôle sont codés en dur (1, 2, 3, 4)"

Ceci est correctement identifié comme un bug dans l'analyse mais **sans solution proposée**. Si la DB est réinitialisée avec un seeder différent, tous les contrôles de rôle seront silencieusement cassés.

**Correction :**
```php
// Créer un Enum ou une constante centralisée :
// app/Enums/RoleEnum.php
enum RoleEnum: string {
    case ADMINISTRATEUR = 'administrateur';
    case ENSEIGNANT     = 'enseignant';
    case SECRETARIAT    = 'secretariat';
    case ETUDIANT       = 'etudiant';
}

// Dans CheckRole.php, comparer par libellé, pas par ID :
if ($user->role->libelle !== $roleName) { abort(403); }
```

---

## ❌ MANQUE SÉCURITÉ 3 — Absence de Laravel Policies

**Constat :** L'analyse mentionne "basée sur des rôles, pas sur une granularité fine de permissions" (section 13) et recommande d'en ajouter.

**CDC (section 5.7)** : Le rôle Étudiant doit avoir accès **uniquement à ses propres données**. Or sans Policy, un étudiant avec un compte actif pourrait appeler `/api/secretariat/bulletins/{id}` avec l'ID d'un autre étudiant.

**Policies manquantes à créer :**
- `StudentPolicy` : un étudiant ne peut voir que ses propres données
- `EvaluationPolicy` : un enseignant ne peut saisir que pour ses matières assignées
- `BulletinPolicy` : accès aux bulletins selon le rôle

---

## ❌ MANQUE SÉCURITÉ 4 — Pas de middleware `CheckStudentOwnership`

**Constat :** Le middleware `CheckRole` existe mais il n'y a pas de middleware ou Policy vérifiant que l'étudiant connecté n'accède qu'à ses propres données.

**Routes vulnérables :**
- `/etudiant/notes` → charge les données de quel étudiant ? Si c'est depuis `Auth::user()->etudiant`, c'est correct. Si c'est un ID passé en paramètre sans vérification, c'est une faille.
- `/etudiant/bulletins` → même problème potentiel

---

# SECTION 4 — FONCTIONNALITÉS MANQUANTES

## ❌ FONCTIONNALITÉ MANQUANTE 1 — Génération PDF des bulletins

**CDC (section 5.5)** : "Export en format **PDF** et HTML"

**Constat :** L'analyse ne mentionne **aucune route, aucun contrôleur, aucun service** pour la génération PDF. Le SecretariatController a `bulletinShow()` qui retourne du JSON, mais pas de génération PDF.

**À ajouter :**
- Dépendance Composer : `barryvdh/laravel-dompdf` ou `knplabs/knp-snappy-bundle`
- Contrôleur : `BulletinController` avec méthodes `pdfS5()`, `pdfS6()`, `pdfAnnuel()`
- Vues Blade dédiées (layout bulletin pour DomPDF)
- Routes :
  - `GET /bulletins/{id}/s5/pdf`
  - `GET /bulletins/{id}/s6/pdf`
  - `GET /bulletins/{id}/annuel/pdf`
  - `GET /bulletins/{id}/s5/html`

---

## ❌ FONCTIONNALITÉ MANQUANTE 2 — Tableau récapitulatif de jury

**CDC (section 5.6)** : "Génération d'un tableau récapitulatif de la promotion avec toutes les décisions"

**Constat :** Aucune route, aucun contrôleur, aucune vue pour ce tableau. L'ExportController a `matieres()` et `semestres()` mais pas de récapitulatif jury.

**À ajouter :**
- Route : `GET /jury/recapitulatif`
- Méthode : `JuryController::recapitulatif()`
- Export Excel : `JuryController::exportExcel()`

---

## ❌ FONCTIONNALITÉ MANQUANTE 3 — Recalcul batch (toute la promotion)

**CDC (section 5.3 + 8.4)** : "Calculs disponibles en mode batch (traitement simultané de l'ensemble des étudiants)"

**Constat :** `CalculController::recalculerPromotion()` est mentionné dans la description du contrôleur mais **n'a pas de route définie** dans la liste des routes (section 5). Seule la route `/calcul/etudiant/{id_etudiant}` est présente.

**À ajouter :**
```php
// routes/web.php
Route::post('/calcul/promotion/{id_annee}', [CalculController::class, 'recalculerPromotion'])
    ->middleware('role:administrateur,secretariat');
```

---

## ❌ FONCTIONNALITÉ MANQUANTE 4 — Statistiques de promotion dans les bulletins

**CDC (section 5.5)** : "statistiques de promotion (moyenne classe, min, max, écart-type)"

**Constat :** L'analyse ne mentionne nulle part le calcul de ces statistiques. Le `SecretariatController::dashboardStats()` retourne des statistiques globales mais pas les statistiques par matière/UE nécessaires pour les bulletins.

**À ajouter :**
- `PromotionStatisticsService` avec `calculerParMatiere()`, `calculerParUe()`, `calculerParSemestre()`
- Ces données alimentent les bulletins (S5, S6, annuel)

---

## ❌ FONCTIONNALITÉ MANQUANTE 5 — Export Excel du récapitulatif jury

**CDC (section 5.6)** : "Export Excel du relevé de notes par matière ou par semestre"

L'ExportController a `matieres()` et `semestres()`, ce qui couvre partiellement ce besoin, mais le **tableau récapitulatif jury** (toutes décisions, toutes mentions) n'est pas exportable.

---

## ⚠️ AMÉLIORATION — Page enseignant : saisie de notes seulement (pas "resultats")

**CDC (section 5.7)** : L'enseignant a le droit de **saisir des notes pour ses propres matières uniquement**.

**Constat :** La page `/enseignant/resultats` est une page de "consultation des résultats" alors que le CDC définit l'enseignant comme ayant accès à la saisie. La page de saisie enseignant semble absente ou confondue avec les résultats.

---

# SECTION 5 — ARCHITECTURE

## ❌ MANQUE ARCHITECTURE 1 — Absence de Queue/Jobs pour le recalcul

**CDC (section 8.4)** : "Temps de réponse inférieur à 2 secondes pour le calcul des moyennes d'une promotion de 50 étudiants"

**Constat :** Le recalcul est **synchrone** via `CalculService`. Pour 50 étudiants × 14 matières × 4 UE × 2 semestres = des dizaines de requêtes SQL par étudiant. En synchrone, un import Excel qui déclenche un recalcul pour 24 étudiants peut prendre plusieurs secondes, voire créer un timeout HTTP.

**À ajouter :**
```php
// app/Jobs/RecalculerEtudiantJob.php
// app/Jobs/RecalculerPromotionJob.php
// Dispatch depuis EvaluationController et ImportController
dispatch(new RecalculerEtudiantJob($etudiant->id))->onQueue('calculations');
```

---

## ❌ MANQUE ARCHITECTURE 2 — Observers mentionnés mais non documentés

**Constat :** Le dossier `app/Observers/` est présent dans l'arborescence mais **aucun Observer n'est documenté** dans l'analyse. Quel Observer est enregistré ? Sur quel modèle ? Que fait-il ?

**Correction dans l'analyse :** Documenter explicitement les Observers :
- `EvaluationObserver` : sur `created`/`updated`/`deleted` → déclenche `CalculService::recalculerDepuisMatiere()`
- `AbsenceObserver` : sur `created`/`updated` → déclenche recalcul pénalité

---

## ⚠️ AMÉLIORATION ARCHITECTURE — Contrôleurs Closure dans les routes

**Constat (sections 5 et 7)** : De nombreuses routes utilisent des Closures directement dans `routes/web.php` :
```php
Route::get('/enseignant/dashboard', function () { return view('enseignant.dashboard'); });
Route::get('/etudiant/notes', function () { return view('etudiant.notes'); });
// etc.
```

**Problème :** Les Closures dans les routes empêchent le cache de routes (`php artisan route:cache`), ce qui dégrade les performances. Elles rendent aussi le code moins testable.

**Correction :** Créer des contrôleurs dédiés pour toutes les pages :
- `EnseignantController`
- `EtudiantController` (pour les vues, distinct du CRUD admin)
- `SecretariatPageController`

---

## ⚠️ AMÉLIORATION ARCHITECTURE — `SecretariatController` God Controller

**Constat (section 16)** : Correctement identifié comme trop volumineux, mais **sans plan de découpage concret**.

**Plan proposé :**
```
SecretariatController (actuel) → à diviser en :
├── SecretariatDashboardController   (dashboardStats)
├── SecretariatEtudiantController    (etudiants, dossier)
├── SecretariatNoteController        (notes, saisie grille)
├── SecretariatAbsenceController     (absences)
└── BulletinController               (bulletins S5/S6/annuel, PDF/HTML)
```

---

## ⚠️ AMÉLIORATION — `BaseController` : logique d'audit dans le contrôleur

**Constat :** `BaseController::logAudit()` est une méthode du contrôleur. La journalisation appartient à la couche infrastructure, pas à la couche HTTP.

**Correction :** Déplacer dans un `AuditService` ou dans les Observers Eloquent.

---

# SECTION 6 — DOCUMENTATION MANQUANTE

## Points non documentés dans ANALYSE_PROJET.md

| Point | Impact |
|-------|--------|
| Contenu exact des Observers | Ne sait pas ce qui déclenche les recalculs |
| Formule précise de `calculerMoyenneUe()` | Coefficient UE = somme coeff matières ? Non précisé |
| Formule précise de `calculerResultatSemestre()` | Même ambiguïté |
| Paramètres existants dans la table `parametres` | Quelles clés ? Quelles valeurs par défaut ? |
| Format exact du fichier Excel d'import | Colonnes attendues ? |
| Comportement lors d'une matière sans aucune note | Exclue du calcul UE ou compte comme 0 ? |
| Politique de soft delete vs hard delete | `active = false` partout, mais pas documenté |

---

# SECTION 7 — CHECKLIST DE CORRECTIONS PRIORITAIRES

## 🔴 Bloquant — À corriger avant toute mise en production

| # | Action | Fichier(s) concerné(s) |
|---|--------|----------------------|
| B1 | Supprimer la route `/register` ou la protéger | `routes/auth.php` |
| B2 | Remplacer les IDs de rôle hardcodés par un Enum/constante | `routes/web.php`, `AuthenticatedSessionController.php`, `CheckRole.php` |
| B3 | Ajouter `id_annee` dans `etudiants` | Migration + Model |
| B4 | Résoudre la redondance notes `evaluations` ↔ `moyennes_matieres` | Migration + CalculService |
| B5 | Ajouter les contraintes UNIQUE sur toutes les tables de résultats | Migrations |
| B6 | Documenter et corriger la règle "note unique sans pondération" | `CalculService.php` |
| B7 | Documenter et corriger les deux passes de calcul (compensation) | `CalculService.php` |

## 🟡 Important — À ajouter pour conformité CDC

| # | Action | Impact CDC |
|---|--------|-----------|
| I1 | Ajouter `cc_weight` / `exam_weight` dans `matieres` | Paramétrage par matière |
| I2 | Ajouter `id_annee` dans `enseignant_matiere` | Assignation par promotion |
| I3 | Créer `BulletinController` avec génération PDF/HTML | Section 5.5 CDC |
| I4 | Créer `PromotionStatisticsService` (min, max, moy, écart-type) | Section 5.5 CDC |
| I5 | Créer `JuryController` avec tableau récapitulatif + export | Section 5.6 CDC |
| I6 | Ajouter la route `/calcul/promotion/{id}` | Section 8.4 CDC |
| I7 | Ajouter `moyenne_brute` dans `moyennes_matieres` | RM-02, bulletins |
| I8 | Convertir `decision_jury`, `mention`, `decision` en ENUM | Intégrité données |
| I9 | Créer Laravel Policies pour isolation données étudiant | Section 5.7 CDC |
| I10 | Documenter les clés de `parametres` (cc_weight, pénalité, etc.) | Section 4 CDC |

## 🟠 Améliorations — Qualité et performance

| # | Action |
|---|--------|
| A1 | Remplacer les Closures de routes par des contrôleurs dédiés |
| A2 | Découper `SecretariatController` en sous-contrôleurs |
| A3 | Déplacer `logAudit()` hors du BaseController → AuditService ou Observer |
| A4 | Ajouter `Jobs/Queue` pour le recalcul asynchrone (performance) |
| A5 | Documenter les Observers dans l'analyse |
| A6 | Ajouter `ordre` dans `semestres` (éviter le parsing de libellé) |
| A7 | Ajouter `user_agent` dans `audit_logs` |

---

## CONCLUSION

L'analyse existante couvre correctement la **structure générale** du projet (tables, modèles, routes, contrôleurs). Cependant, par rapport au cahier des charges LP ASUR, il manque :

1. **La génération PDF des bulletins** (fonctionnalité centrale du CDC, complètement absente)
2. **Les statistiques de promotion** pour les bulletins (min/max/moy/écart-type)
3. **Le tableau récapitulatif jury** exportable
4. **La correction de l'architecture des notes** (redondance évaluations ↔ moyennes_matieres)
5. **La sécurité étudiant** (Policies d'isolation)
6. **Deux règles métier clés** incorrectement ou pas du tout implémentées (note unique, double passe compensation)

Le reste est conforme ou partiellement conforme et peut être complété avec les corrections listées.
