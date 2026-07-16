<?php

namespace App\Services;

use App\Models\Parametre;
use App\Models\Matiere;
use App\Models\Ue;
use App\Models\Semestre;
use App\Models\Evaluation;
use App\Models\Absence;
use App\Models\MoyenneMatiere;
use App\Models\MoyenneUe;
use App\Models\ResultatSemestre;
use App\Models\ResultatAnnuel;

class CalculService
{
    // Cache mémoire pour les paramètres (Problème 1)
    private array $params = [];

    /**
     * Récupère un paramètre avec cache mémoire
     */
    private function getParam(string $key, $default = null)
    {
        if (!isset($this->params[$key])) {
            $this->params[$key] = Parametre::valeur($key, $default);
        }
        return $this->params[$key];
    }

    /**
     * Point d'entrée : recalcule tout depuis une matière modifiée
     */
    public function recalculerDepuisMatiere(int $idEtudiant, int $idMatiere): void
    {
        $matiere = Matiere::find($idMatiere);
        if (!$matiere) return;

        $this->calculerMoyenneMatiere($idEtudiant, $idMatiere);

        $idUe = $matiere->id_ue;
        $this->calculerMoyenneUe($idEtudiant, $idUe);

        $idSemestre = Ue::find($idUe)->id_semestre;
        $this->calculerResultatSemestre($idEtudiant, $idSemestre);

        // Vérifier si les deux semestres sont calculés pour le résultat annuel
        $semestre = Semestre::find($idSemestre);
        $this->calculerResultatAnnuel($idEtudiant, $semestre->id_annee);
    }

    /**
     * Recalcul complet pour un étudiant (optimisé : Problème 3)
     */
    public function recalculerTout(int $idEtudiant): void
    {
        // Récupération uniquement des IDs des matières actives
        $matieres = Matiere::where('active', 1)->pluck('id_matiere');
        foreach ($matieres as $idMatiere) {
            $this->calculerMoyenneMatiere($idEtudiant, $idMatiere);
        }

        // Récupération uniquement des IDs des UE actives
        $ues = Ue::where('active', 1)->pluck('id_ue');
        foreach ($ues as $idUe) {
            $this->calculerMoyenneUe($idEtudiant, $idUe);
        }

        // Récupération des semestres actifs
        $semestres = Semestre::where('active', 1)->get();
        foreach ($semestres as $semestre) {
            $this->calculerResultatSemestre($idEtudiant, $semestre->id_semestre);
        }

        // Éviter le double calcul annuel : on prend les années uniques des semestres
        $annees = $semestres->pluck('id_annee')->unique();
        foreach ($annees as $idAnnee) {
            $this->calculerResultatAnnuel($idEtudiant, $idAnnee);
        }
    }

    /**
     * Étape 1 : Calcul moyenne d'une matière
     * Règles CDC 4.1 : CC×40% + Examen×60%, rattrapage remplace tout, pénalité absence
     * Optimisation : 4 requêtes → 2 requêtes (Problème 2) + cache paramètres (Problème 1)
     */
    public function calculerMoyenneMatiere(int $idEtudiant, int $idMatiere): ?float
    {
        $poids_cc     = (float) $this->getParam('poids_cc', 40) / 100;
        $poids_examen = (float) $this->getParam('poids_examen', 60) / 100;
        $penalite     = (float) $this->getParam('penalite_absence', 0.01);

        // Une seule requête pour les trois types d'évaluation
        $evaluations = Evaluation::where([
            'id_etudiant' => $idEtudiant,
            'id_matiere' => $idMatiere
        ])->get()->keyBy('type');

        $cc        = $evaluations->get('CC')?->note;
        $examen    = $evaluations->get('Examen')?->note;
        $rattrapage = $evaluations->get('Rattrapage')?->note;

        // Une requête pour les heures d'absence
        $heures_abs = Absence::where([
            'id_etudiant' => $idEtudiant,
            'id_matiere' => $idMatiere
        ])->value('heures') ?? 0;

        $rattrapage_utilise = false;
        $moyenne = null;

        if ($rattrapage !== null) {
            // Rattrapage remplace intégralement la moyenne initiale
            $moyenne = (float) $rattrapage;
            $rattrapage_utilise = true;
        } elseif ($cc !== null && $examen !== null) {
            $moyenne = ($cc * $poids_cc) + ($examen * $poids_examen);
        } elseif ($cc !== null) {
            $moyenne = (float) $cc;
        } elseif ($examen !== null) {
            $moyenne = (float) $examen;
        }

        // Appliquer pénalité absence
        $penalite_appliquee = $heures_abs * $penalite;
        if ($moyenne !== null) {
            $moyenne = max(0, $moyenne - $penalite_appliquee);
        }

        MoyenneMatiere::updateOrCreate(
            ['id_etudiant' => $idEtudiant, 'id_matiere' => $idMatiere],
            [
                'note_cc'           => $cc,
                'note_examen'       => $examen,
                'note_rattrapage'   => $rattrapage,
                'penalite_absence'  => $penalite_appliquee,
                'moyenne'           => $moyenne,
                'rattrapage_utilise' => $rattrapage_utilise,
            ]
        );

        return $moyenne;
    }

    /**
     * Étape 2 : Calcul moyenne d'une UE (moyenne pondérée par coefficient)
     * Optimisation : Suppression du N+1 (Problème 4)
     */
    public function calculerMoyenneUe(int $idEtudiant, int $idUe): ?float
    {
        $matieres = Matiere::where('id_ue', $idUe)->where('active', 1)->get();

        // Charger toutes les moyennes des matières en une seule requête
        $moyennesMatieres = MoyenneMatiere::where('id_etudiant', $idEtudiant)
            ->whereIn('id_matiere', $matieres->pluck('id_matiere'))
            ->get()
            ->keyBy('id_matiere');

        $somme = 0;
        $totalCoeff = 0;

        foreach ($matieres as $matiere) {
            $moy = $moyennesMatieres->get($matiere->id_matiere)?->moyenne;
            if ($moy !== null) {
                $somme += $moy * $matiere->coefficient;
                $totalCoeff += $matiere->coefficient;
            }
        }

        $moyenneUe = $totalCoeff > 0 ? $somme / $totalCoeff : null;

        MoyenneUe::updateOrCreate(
            ['id_etudiant' => $idEtudiant, 'id_ue' => $idUe],
            ['moyenne' => $moyenneUe, 'credits_acquis' => 0, 'compense' => 0, 'acquise' => 0]
        );

        return $moyenneUe;
    }

    /**
     * Étape 3 : Calcul résultat semestre + application compensation (CDC 4.5 et 4.6)
     * Optimisation : Cache paramètres
     */
    public function calculerResultatSemestre(int $idEtudiant, int $idSemestre): void
    {
        $seuil_ue      = (float) $this->getParam('seuil_validation_ue', 10);
        $seuil_comp    = (float) $this->getParam('seuil_compensation', 10);
        $credits_requis = (int) $this->getParam('credits_semestre', 30);

        $ues = Ue::where('id_semestre', $idSemestre)->where('active', 1)->get();

        // Calculer la moyenne du semestre
        $somme = 0;
        $totalCoeff = 0;
        foreach ($ues as $ue) {
            $matieres = Matiere::where('id_ue', $ue->id_ue)->where('active', 1)->get();
            $coeff_ue = $matieres->sum('coefficient');
            $moyUe = MoyenneUe::where(['id_etudiant' => $idEtudiant, 'id_ue' => $ue->id_ue])->value('moyenne');
            if ($moyUe !== null) {
                $somme += $moyUe * $coeff_ue;
                $totalCoeff += $coeff_ue;
            }
        }

        $moyenneSemestre = $totalCoeff > 0 ? $somme / $totalCoeff : null;

        // Appliquer la compensation sur les UE
        $creditsTotal = 0;
        foreach ($ues as $ue) {
            $matieres = Matiere::where('id_ue', $ue->id_ue)->where('active', 1)->get();
            $moyUe = MoyenneUe::where(['id_etudiant' => $idEtudiant, 'id_ue' => $ue->id_ue])->value('moyenne');
            $credits_ue = $matieres->sum('credits');

            $acquise = false;
            $compense = false;

            if ($moyUe !== null && $moyUe >= $seuil_ue) {
                $acquise = true; // Acquisition directe
            } elseif ($moyenneSemestre !== null && $moyenneSemestre >= $seuil_comp) {
                $acquise = true; // Acquisition par compensation
                $compense = true;
            }

            $credits_acquis = $acquise ? $credits_ue : 0;
            $creditsTotal += $credits_acquis;

            MoyenneUe::updateOrCreate(
                ['id_etudiant' => $idEtudiant, 'id_ue' => $ue->id_ue],
                ['moyenne' => $moyUe, 'credits_acquis' => $credits_acquis, 'compense' => $compense, 'acquise' => $acquise]
            );
        }

        $valide = $creditsTotal >= $credits_requis;

        ResultatSemestre::updateOrCreate(
            ['id_etudiant' => $idEtudiant, 'id_semestre' => $idSemestre],
            [
                'moyenne_semestre' => $moyenneSemestre,
                'credits_total'    => $creditsTotal,
                'valide'           => $valide,
                'decision'         => $valide ? 'Validé' : 'Non validé',
            ]
        );
    }

    /**
     * Étape 4 : Calcul résultat annuel + mention + décision jury (CDC 4.7 et 4.8)
     * Optimisation : Cache paramètres
     */
    public function calculerResultatAnnuel(int $idEtudiant, int $idAnnee): void
    {
        $semestres = Semestre::where('id_annee', $idAnnee)->where('active', 1)->get();

        if ($semestres->count() < 2) return;

        $resultats = ResultatSemestre::where('id_etudiant', $idEtudiant)
            ->whereIn('id_semestre', $semestres->pluck('id_semestre'))
            ->get();

        if ($resultats->count() < 2) return;

        $moyenneAnnuelle = $resultats->avg('moyenne_semestre');
        $creditsTotal    = $resultats->sum('credits_total');

        // Décision jury (CDC 4.7)
        $decision = $this->determinerDecisionJury($idEtudiant, $resultats, $creditsTotal);

        // Mention (CDC 4.8)
        $mention = $this->determinerMention($moyenneAnnuelle);

        ResultatAnnuel::updateOrCreate(
            ['id_etudiant' => $idEtudiant, 'id_annee' => $idAnnee],
            [
                'moyenne_annuelle' => $moyenneAnnuelle,
                'credits_total'    => $creditsTotal,
                'decision_jury'    => $decision,
                'mention'          => $mention,
            ]
        );
    }

    private function determinerDecisionJury(int $idEtudiant, $resultats, int $creditsTotal): string
    {
        $seuil_diplome     = (int) $this->getParam('seuil_diplome', 60);
        $reprise_active    = (bool) $this->getParam('reprise_soutenance', 1);

        if ($creditsTotal >= $seuil_diplome) {
            return 'Diplômé(e)';
        }

        // Règle reprise soutenance : tous les crédits acquis sauf UE6-2
        if ($reprise_active) {
            $ue62 = Ue::where('code', 'UE6-2')->first();
            if ($ue62) {
                $moyUe62 = MoyenneUe::where(['id_etudiant' => $idEtudiant, 'id_ue' => $ue62->id_ue])->first();
                $creditsHorsSoutenance = $creditsTotal + ($moyUe62 ? $moyUe62->credits_acquis : 0);
                if ($creditsHorsSoutenance >= $seuil_diplome && $moyUe62 && !$moyUe62->acquise) {
                    return 'Reprise de soutenance';
                }
            }
        }

        return 'Redouble la Licence 3';
    }

    private function determinerMention(?float $moyenne): ?string
    {
        if ($moyenne === null) return null;
        if ($moyenne >= 16) return 'Très Bien';
        if ($moyenne >= 14) return 'Bien';
        if ($moyenne >= 12) return 'Assez Bien';
        if ($moyenne >= 10) return 'Passable';
        return null;
    }
}