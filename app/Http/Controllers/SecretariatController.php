<?php

namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\Evaluation;
use App\Models\Absence;
use App\Models\Matiere;
use App\Models\Ue;
use App\Models\Semestre;
use App\Models\ResultatAnnuel;
use App\Models\ResultatSemestre;
use App\Models\MoyenneMatiere;
use App\Models\MoyenneUe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;

class SecretariatController extends Controller
{
    const SEUIL_ABSENCE_ALERTE = 10;

    /**
     * Dashboard : statistiques globales
     */
    public function dashboardStats()
    {
        $totalEtudiants = Etudiant::count();
        $bulletinsGeneres = ResultatAnnuel::count();
        $progression = $totalEtudiants > 0 
            ? round(($bulletinsGeneres / $totalEtudiants) * 100, 2) 
            : 0;

        // Étudiants sans résultat annuel + ceux avec decision_jury 'En attente'
        $etudiantsAvecResultat = ResultatAnnuel::pluck('id_etudiant')->toArray();
        $sansResultat = Etudiant::whereNotIn('id_etudiant', $etudiantsAvecResultat)->count();
        $enAttente = ResultatAnnuel::where('decision_jury', 'En attente')->count();
        $dossiersAttente = $sansResultat + $enAttente;

        // Décisions jury : admis = 'Diplômé(e)' ou 'Admis'
        $admis = ResultatAnnuel::whereIn('decision_jury', ['Diplômé(e)', 'Admis'])->count();

        return response()->json([
            'total_etudiants' => $totalEtudiants,
            'bulletins_generes' => $bulletinsGeneres,
            'progression' => $progression,
            'dossiers_attente' => $dossiersAttente,
            'decisions_jury' => $admis,
        ]);
    }

    /**
     * Liste des étudiants avec recherche et pagination
     */
    public function etudiants(Request $request)
    {
        $search = $request->input('search');
        $query = Etudiant::with('utilisateur');

        if ($search) {
            $query->whereHas('utilisateur', function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%");
            });
        }

        $etudiants = $query->paginate(15);
        $etudiants->getCollection()->transform(function ($etudiant) {
            return [
                'id_etudiant' => $etudiant->id_etudiant,
                'id_utilisateur' => $etudiant->utilisateur->id_utilisateur ?? null,
                'matricule' => $etudiant->matricule,
                'nom' => $etudiant->utilisateur->nom ?? '',
                'prenom' => $etudiant->utilisateur->prenom ?? '',
                'date_naissance' => $etudiant->date_naissance,
                'lieu_naissance' => $etudiant->lieu_naissance,
                'email' => $etudiant->utilisateur->email ?? '',
            ];
        });

        return response()->json($etudiants);
    }

    /**
     * Notes agrégées par étudiant et matière
     */
    public function notesAggregated(Request $request)
    {
        $semestreId = $request->input('semestre');
        $matiereId = $request->input('matiere');
        $search = $request->input('search');

        // On utilise MoyenneMatiere qui contient déjà les notes finales
        $query = MoyenneMatiere::with(['etudiant.utilisateur', 'matiere.ue.semestre']);

        if ($matiereId) {
            $query->where('id_matiere', $matiereId);
        }
        if ($semestreId) {
            $query->whereHas('matiere.ue.semestre', function ($q) use ($semestreId) {
                $q->where('id_semestre', $semestreId);
            });
        }
        if ($search) {
            $query->whereHas('etudiant.utilisateur', function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%");
            });
        }

        $moyennes = $query->get();

        $rows = [];
        foreach ($moyennes as $m) {
            $rows[] = [
                'etudiant_id' => $m->id_etudiant,
                'etudiant_nom' => $m->etudiant->utilisateur->nom ?? '',
                'etudiant_prenom' => $m->etudiant->utilisateur->prenom ?? '',
                'matiere_id' => $m->id_matiere,
                'matiere_libelle' => $m->matiere->libelle ?? '',
                'note_cc' => $m->note_cc,
                'note_examen' => $m->note_examen,
                'note_rattrapage' => $m->note_rattrapage,
                'moyenne_finale' => $m->moyenne,
            ];
        }

        $page = $request->input('page', 1);
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $paginated = new LengthAwarePaginator(
            array_slice($rows, $offset, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return response()->json($paginated);
    }

    /**
     * Liste des absences avec pagination, filtres et statut calculé
     */
    public function absences(Request $request)
    {
        $search = $request->input('search');
        $semestreId = $request->input('semestre');
        $matiereId = $request->input('matiere');

        $query = Absence::with(['etudiant.utilisateur', 'matiere.ue.semestre']);

        if ($search) {
            $query->whereHas('etudiant.utilisateur', function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%");
            });
        }
        if ($semestreId) {
            $query->whereHas('matiere.ue.semestre', function ($q) use ($semestreId) {
                $q->where('id_semestre', $semestreId);
            });
        }
        if ($matiereId) {
            $query->where('id_matiere', $matiereId);
        }

        $absences = $query->paginate(15);
        $absences->getCollection()->transform(function ($absence) {
            $heures = $absence->heures !== null ? (float)$absence->heures : null;
            $statut = $this->getStatutAbsence($heures);
            return [
                'id_absence' => $absence->id_absence,
                'etudiant_id' => $absence->id_etudiant,
                'etudiant_nom' => $absence->etudiant->utilisateur->nom ?? '',
                'etudiant_prenom' => $absence->etudiant->utilisateur->prenom ?? '',
                'matiere_id' => $absence->id_matiere,
                'matiere_libelle' => $absence->matiere->libelle ?? '',
                'heures' => $heures,
                'statut_label' => $statut['label'],
                'statut_couleur' => $statut['couleur'],
                'statut_bg' => $statut['bg'],
            ];
        });

        return response()->json($absences);
    }

    private function getStatutAbsence($heures)
    {
        if ($heures === null) {
            return ['label' => '—', 'couleur' => 'var(--text-light)', 'bg' => ''];
        }
        if ($heures == 0) {
            return ['label' => 'Aucune', 'couleur' => 'var(--green)', 'bg' => 'rgba(34,197,94,.1)'];
        }
        if ($heures < self::SEUIL_ABSENCE_ALERTE) {
            return ['label' => 'Normal', 'couleur' => 'var(--color-blue-bright)', 'bg' => 'rgba(59,130,246,.1)'];
        }
        return ['label' => 'Excessif', 'couleur' => 'var(--red)', 'bg' => 'rgba(239,68,68,.1)'];
    }

    /**
     * Liste des bulletins (vue tableau)
     */
    public function bulletinsList(Request $request)
    {
        $search = $request->input('search');
        $decisionFilter = $request->input('decision');

        $query = Etudiant::with('utilisateur');
        if ($search) {
            $query->whereHas('utilisateur', function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%");
            });
        }
        $etudiants = $query->get();

        $resultatsSemestres = ResultatSemestre::with('semestre')->get()->groupBy('id_etudiant');
        $resultatsAnnuels = ResultatAnnuel::all()->keyBy('id_etudiant');

        $rows = [];
        foreach ($etudiants as $etudiant) {
            $moyS5 = null;
            $moyS6 = null;
            if (isset($resultatsSemestres[$etudiant->id_etudiant])) {
                foreach ($resultatsSemestres[$etudiant->id_etudiant] as $rs) {
                    if (str_contains($rs->semestre->libelle ?? '', 'S5')) {
                        $moyS5 = $rs->moyenne_semestre;
                    } elseif (str_contains($rs->semestre->libelle ?? '', 'S6')) {
                        $moyS6 = $rs->moyenne_semestre;
                    }
                }
            }

            $annuel = $resultatsAnnuels[$etudiant->id_etudiant] ?? null;
            $moyAnn = $annuel ? $annuel->moyenne_annuelle : null;
            $decision = $annuel ? $annuel->decision_jury : 'En attente';
            $mention = $annuel ? $annuel->mention : $this->getMention($moyAnn);
            // Rang non stocké ici, on peut le calculer à la volée si besoin
            $rang = null; // Optionnel

            if ($decisionFilter && $decision !== $decisionFilter) {
                continue;
            }

            $rows[] = [
                'id_etudiant' => $etudiant->id_etudiant,
                'nom' => $etudiant->utilisateur->nom ?? '',
                'prenom' => $etudiant->utilisateur->prenom ?? '',
                'date_naissance' => $etudiant->date_naissance,
                'lieu_naissance' => $etudiant->lieu_naissance,
                'moyenne_s5' => $moyS5,
                'moyenne_s6' => $moyS6,
                'moyenne_annuelle' => $moyAnn,
                'mention' => $mention,
                'decision' => $decision,
                'rang' => $rang,
            ];
        }

        $page = $request->input('page', 1);
        $perPage = 10;
        $offset = ($page - 1) * $perPage;
        $paginated = new LengthAwarePaginator(
            array_slice($rows, $offset, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return response()->json($paginated);
    }

    /**
     * Détail d'un bulletin (S5, S6 ou annuel)
     */
    public function bulletinShow(Request $request, $etudiantId)
    {
        $type = $request->input('type'); // 'S5', 'S6', 'annual'
        if (!in_array($type, ['S5', 'S6', 'annual'])) {
            return response()->json(['error' => 'Type invalide'], 400);
        }

        $etudiant = Etudiant::with('utilisateur')->findOrFail($etudiantId);
        $nomComplet = trim(($etudiant->utilisateur->prenom ?? '') . ' ' . ($etudiant->utilisateur->nom ?? ''));

        // Récupérer les moyennes par matière
        $moyennesMatieres = MoyenneMatiere::with('matiere.ue.semestre')
            ->where('id_etudiant', $etudiantId)
            ->get()
            ->keyBy('id_matiere');

        // Récupérer les moyennes par UE
        $moyennesUes = MoyenneUe::with('ue.semestre')
            ->where('id_etudiant', $etudiantId)
            ->get()
            ->keyBy('id_ue');

        // Total des absences pour pénalités
        $totalAbsences = Absence::where('id_etudiant', $etudiantId)->sum('heures') ?? 0;

        // Statistiques de classe pour les matières et UE (à implémenter si besoin)
        // On peut calculer à la volée depuis les modèles, ici on simplifie ou on laisse null

        if ($type === 'annual') {
            $resultatAnnuel = ResultatAnnuel::where('id_etudiant', $etudiantId)->first();
            $moyenneAnnuelle = $resultatAnnuel?->moyenne_annuelle;
            $decisionAnnuelle = $resultatAnnuel?->decision_jury ?? 'En attente';
            $mention = $resultatAnnuel?->mention ?? $this->getMention($moyenneAnnuelle);

            // Récupérer les résultats semestriels
            $resultatsSem = ResultatSemestre::with('semestre')
                ->where('id_etudiant', $etudiantId)
                ->get()
                ->keyBy(function ($item) {
                    return str_contains($item->semestre->libelle ?? '', 'S5') ? 'S5' : 'S6';
                });

            $semestresData = [];
            $totalCreditsValides = 0;
            $totalCreditsAll = 0;

            foreach (['S5', 'S6'] as $semLabel) {
                // Récupérer toutes les UE de ce semestre via les matières
                $uesIds = Matiere::whereHas('ue.semestre', function ($q) use ($semLabel) {
                    $q->where('libelle', 'like', "%{$semLabel}%");
                })->pluck('id_ue')->unique();

                $ues = Ue::with('matieres')->whereIn('id_ue', $uesIds)->get();
                $uesData = [];
                $creditsSemestre = 0;
                $creditsValidesSem = 0;

                foreach ($ues as $ue) {
                    $moyenneUe = $moyennesUes[$ue->id_ue] ?? null;
                    $acquise = $moyenneUe && $moyenneUe->acquise;
                    $compense = $moyenneUe && $moyenneUe->compense;
                    $matieresData = [];
                    $creditsUe = 0;
                    $coeffUe = 0;

                    foreach ($ue->matieres as $matiere) {
                        $moyenneMatiere = $moyennesMatieres[$matiere->id_matiere] ?? null;
                        $note = $moyenneMatiere?->moyenne;
                        $statsClasse = $this->getStatsMatiere($matiere->id_matiere);

                        $matieresData[] = [
                            'libelle' => $matiere->libelle,
                            'credits' => $matiere->credits,
                            'coefficient' => $matiere->coefficient,
                            'note_etudiant' => $note,
                            'moyenne_classe' => $statsClasse['moyenne'] ?? null,
                            'min_classe' => $statsClasse['min'] ?? null,
                            'max_classe' => $statsClasse['max'] ?? null,
                        ];
                        $creditsUe += $matiere->credits;
                        $coeffUe += $matiere->coefficient;
                    }

                    $statsUe = $this->getStatsUe($ue->id_ue);
                    $uesData[] = [
                        'code' => $ue->code,
                        'libelle' => $ue->libelle,
                        'credits' => $creditsUe,
                        'coefficient_total' => $coeffUe,
                        'moyenne_etudiant' => $moyenneUe?->moyenne,
                        'moyenne_classe' => $statsUe['moyenne'] ?? null,
                        'acquise' => $acquise,
                        'compense' => $compense,
                        'matieres' => $matieresData,
                    ];

                    $creditsSemestre += $creditsUe;
                    if ($acquise || $compense) {
                        $creditsValidesSem += $creditsUe;
                    }
                }

                $moyenneSemestre = $resultatsSem[$semLabel]->moyenne_semestre ?? null;
                $statsSem = $this->getStatsSemestre($semLabel);
                $decisionSem = $resultatsSem[$semLabel]->decision ?? ($moyenneSemestre !== null && $moyenneSemestre >= 10 ? "Semestre {$semLabel} validé" : "Semestre {$semLabel} non validé");

                $semestresData[] = [
                    'libelle' => $semLabel,
                    'moyenne_etudiant' => $moyenneSemestre,
                    'moyenne_classe' => $statsSem['moyenne'] ?? null,
                    'min_classe' => $statsSem['min'] ?? null,
                    'max_classe' => $statsSem['max'] ?? null,
                    'credits_totaux' => $creditsSemestre,
                    'credits_valides' => $creditsValidesSem,
                    'decision' => $decisionSem,
                    'coefficient_total' => 0, // non utilisé
                    'ues' => $uesData,
                ];

                $totalCreditsAll += $creditsSemestre;
                $totalCreditsValides += $creditsValidesSem;
            }

            // Pénalité absences
            $penaliteParHeure = 0.01;
            $moyenneFinale = $moyenneAnnuelle !== null ? max(0, $moyenneAnnuelle - $totalAbsences * $penaliteParHeure) : null;

            $response = [
                'etudiant' => [
                    'id' => $etudiant->id_etudiant,
                    'nom_complet' => $nomComplet,
                    'date_naissance' => $etudiant->date_naissance,
                    'lieu_naissance' => $etudiant->lieu_naissance,
                ],
                'type' => 'annual',
                'annee_universitaire' => $this->getAnneeUniversitaire(),
                'date_edition' => now()->isoFormat('LL'),
                'semestres' => $semestresData,
                'total_credits' => $totalCreditsAll,
                'credits_valides' => $totalCreditsValides,
                'moyenne_annuelle' => $moyenneAnnuelle,
                'moyenne_annuelle_apres_penalite' => $moyenneFinale,
                'mention' => $mention,
                'decision' => $decisionAnnuelle,
                'rang' => null,
                'total_absences_heures' => $totalAbsences,
                'penalite_par_heure' => $penaliteParHeure,
                'moyenne_classe_annuelle' => null,
            ];
        } else {
            // Bulletin semestriel
            $semestreLabel = $type;
            $resultatSemestre = ResultatSemestre::with('semestre')
                ->where('id_etudiant', $etudiantId)
                ->whereHas('semestre', fn($q) => $q->where('libelle', 'like', "%{$semestreLabel}%"))
                ->first();

            $moyenneSemestre = $resultatSemestre?->moyenne_semestre;
            $decisionSemestre = $resultatSemestre?->decision ?? ($moyenneSemestre !== null && $moyenneSemestre >= 10 ? "Semestre {$semestreLabel} validé" : "Semestre {$semestreLabel} non validé");

            // Récupérer les UE de ce semestre
            $uesIds = Matiere::whereHas('ue.semestre', function ($q) use ($semestreLabel) {
                $q->where('libelle', 'like', "%{$semestreLabel}%");
            })->pluck('id_ue')->unique();
            $ues = Ue::with('matieres')->whereIn('id_ue', $uesIds)->get();

            $uesData = [];
            $creditsSemestre = 0;
            $creditsValides = 0;
            $totalCoeffAll = 0;

            foreach ($ues as $ue) {
                $moyenneUe = $moyennesUes[$ue->id_ue] ?? null;
                $acquise = $moyenneUe && $moyenneUe->acquise;
                $compense = $moyenneUe && $moyenneUe->compense;
                $matieresData = [];
                $creditsUe = 0;
                $coeffUe = 0;

                foreach ($ue->matieres as $matiere) {
                    $moyenneMatiere = $moyennesMatieres[$matiere->id_matiere] ?? null;
                    $note = $moyenneMatiere?->moyenne;
                    $statsClasse = $this->getStatsMatiere($matiere->id_matiere);

                    $matieresData[] = [
                        'libelle' => $matiere->libelle,
                        'credits' => $matiere->credits,
                        'coefficient' => $matiere->coefficient,
                        'note_etudiant' => $note,
                        'moyenne_classe' => $statsClasse['moyenne'] ?? null,
                        'min_classe' => $statsClasse['min'] ?? null,
                        'max_classe' => $statsClasse['max'] ?? null,
                    ];
                    $creditsUe += $matiere->credits;
                    $coeffUe += $matiere->coefficient;
                    $totalCoeffAll += $matiere->coefficient;
                }

                $statsUe = $this->getStatsUe($ue->id_ue);
                $uesData[] = [
                    'code' => $ue->code,
                    'libelle' => $ue->libelle,
                    'credits' => $creditsUe,
                    'coefficient_total' => $coeffUe,
                    'moyenne_etudiant' => $moyenneUe?->moyenne,
                    'moyenne_classe' => $statsUe['moyenne'] ?? null,
                    'acquise' => $acquise,
                    'compense' => $compense,
                    'matieres' => $matieresData,
                ];

                $creditsSemestre += $creditsUe;
                if ($acquise || $compense) {
                    $creditsValides += $creditsUe;
                }
            }

            $penaliteParHeure = 0.01;
            $moyenneFinale = $moyenneSemestre !== null ? max(0, $moyenneSemestre - $totalAbsences * $penaliteParHeure) : null;
            $statsSem = $this->getStatsSemestre($semestreLabel);
            $mention = $this->getMention($moyenneSemestre);

            $response = [
                'etudiant' => [
                    'id' => $etudiant->id_etudiant,
                    'nom_complet' => $nomComplet,
                    'date_naissance' => $etudiant->date_naissance,
                    'lieu_naissance' => $etudiant->lieu_naissance,
                ],
                'type' => $semestreLabel,
                'annee_universitaire' => $this->getAnneeUniversitaire(),
                'date_edition' => now()->isoFormat('LL'),
                'ues' => $uesData,
                'total_credits_semestre' => $creditsSemestre,
                'credits_valides' => $creditsValides,
                'moyenne_semestre' => $moyenneSemestre,
                'moyenne_apres_penalite' => $moyenneFinale,
                'moyenne_classe_semestre' => $statsSem['moyenne'] ?? null,
                'min_classe_semestre' => $statsSem['min'] ?? null,
                'max_classe_semestre' => $statsSem['max'] ?? null,
                'mention' => $mention,
                'decision' => $decisionSemestre,
                'rang' => $resultatSemestre?->id_resultat_semestre ? null : null,
                'total_absences_heures' => $totalAbsences,
                'penalite_par_heure' => $penaliteParHeure,
                'coefficient_total' => $totalCoeffAll,
            ];
        }

        return response()->json($response);
    }

    // ---------- Méthodes privées utilitaires ----------
    private function getMention($moyenne)
    {
        if ($moyenne === null) return 'Non évalué';
        if ($moyenne >= 16) return 'Très Bien';
        if ($moyenne >= 14) return 'Bien';
        if ($moyenne >= 12) return 'Assez Bien';
        if ($moyenne >= 10) return 'Passable';
        return 'Insuffisant';
    }

    private function getStatsMatiere($matiereId)
    {
        $moyennes = MoyenneMatiere::where('id_matiere', $matiereId)
            ->whereNotNull('moyenne')
            ->pluck('moyenne')
            ->toArray();
        return $this->computeStats($moyennes);
    }

    private function getStatsUe($ueId)
    {
        $moyennes = MoyenneUe::where('id_ue', $ueId)
            ->whereNotNull('moyenne')
            ->pluck('moyenne')
            ->toArray();
        return $this->computeStats($moyennes);
    }

    private function getStatsSemestre($semestreLabel)
    {
        $semestre = Semestre::where('libelle', 'like', "%{$semestreLabel}%")->first();
        if (!$semestre) return $this->computeStats([]);
        $moyennes = ResultatSemestre::where('id_semestre', $semestre->id_semestre)
            ->whereNotNull('moyenne_semestre')
            ->pluck('moyenne_semestre')
            ->toArray();
        return $this->computeStats($moyennes);
    }

    private function computeStats(array $values)
    {
        if (empty($values)) {
            return ['moyenne' => null, 'min' => null, 'max' => null, 'std' => null];
        }
        $avg = array_sum($values) / count($values);
        $min = min($values);
        $max = max($values);
        $variance = array_sum(array_map(fn($x) => pow($x - $avg, 2), $values)) / count($values);
        $std = sqrt($variance);
        return ['moyenne' => round($avg, 2), 'min' => round($min, 2), 'max' => round($max, 2), 'std' => round($std, 2)];
    }

    private function getAnneeUniversitaire()
    {
        $now = now();
        $year = $now->year;
        return $now->month >= 9 ? "{$year}/" . ($year + 1) : ($year - 1) . "/{$year}";
    }
}