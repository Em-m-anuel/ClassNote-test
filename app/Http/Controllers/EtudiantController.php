<?php
namespace App\Http\Controllers;

use App\Models\Etudiant;
use Illuminate\Http\Request;

class EtudiantController extends BaseController
{
    protected $model = Etudiant::class;

    protected $relationsToCheck = ['evaluations', 'absences'];

    protected $allowedWith = [
        'utilisateur:id_utilisateur,nom,prenom,email',
        'evaluations:id_evaluation,id_etudiant,id_matiere,note,type',
        'evaluations.matiere:id_matiere,libelle,id_ue',
        'absences:id_absence,id_etudiant,id_matiere,heures',
        'moyennesMatieres:id_etudiant,id_matiere,moyenne',
        'resultatsSemestres:id_etudiant,id_semestre,moyenne_semestre',
        'resultatAnnuel',
        'moyennesUes'
    ];

    protected $filterCallbacks = [
        'nom'           => 'filterByNom',
        'active'        => 'filterByActive',
        'id_matiere'    => 'filterByMatiere',
        'id_enseignant' => 'filterByEnseignant',
        'id_utilisateur'   => 'filterByUtilisateur',

    ];

    protected function filterByUtilisateur($query, $value)
    {
        return $query->where('id_utilisateur', $value);
    }

protected function filterByNom($query, $value)
{
    $value = trim($value);

    if (strlen($value) < 2) {
        return $query; // évite spam requêtes
    }

    return $query->where(function ($q) use ($value) {
        $q->where('nom', 'like', $value . '%')
          ->orWhere('prenom', 'like', $value . '%');
    });
}

protected function filterByMatiere($query, $value)
{
    return $query->whereIn('id_etudiant', function ($q) use ($value) {
        $q->select('id_etudiant')
          ->from('evaluations')
          ->where('id_matiere', $value);
    });
}

protected function filterByEnseignant($query, $value)
{
    return $query->whereIn('id_etudiant', function ($q) use ($value) {
        $q->select('evaluations.id_etudiant')
          ->from('evaluations')
          ->join('matieres', 'evaluations.id_matiere', '=', 'matieres.id_matiere')
          ->join('enseignant_matiere', 'matieres.id_matiere', '=', 'enseignant_matiere.id_matiere')
          ->where('enseignant_matiere.id_utilisateur', $value);
    });
}

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'nom'                    => 'sometimes|required|string|max:100',
            'prenom'                 => 'sometimes|required|string|max:100',
            'date_naissance'         => 'nullable|date',
            'lieu_naissance'         => 'nullable|string|max:150',
            'type_bac'               => 'nullable|string|max:50',
            'etablissement_origine'  => 'nullable|string|max:150',
            'id_utilisateur'         => 'nullable|exists:utilisateurs,id_utilisateur',
            'active'                 => 'boolean',
        ];

        if ($id === null) {
            $rules['nom']    = 'required|string|max:100';
            $rules['prenom'] = 'required|string|max:100';
        }

        return $request->validate($rules);
    }

    public function show(Request $request, $id)
    {
        // Sécurise le profil: un étudiant connecté ne peut lire que SON enregistrement.
        $user = auth()->user();
        if ($user && (int) $user->id_role === 4) {
            $ownIdEtudiant = $user->etudiant?->id_etudiant;
            if (!$ownIdEtudiant) {
                return response()->json(['message' => 'Profil étudiant introuvable'], 404);
            }
            if ((int) $id !== (int) $ownIdEtudiant) {
                return response()->json(['message' => 'Accès refusé'], 403);
            }
        }

        return parent::show($request, $id);
    }
}