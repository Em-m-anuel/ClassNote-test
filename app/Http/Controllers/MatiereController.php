<?php
namespace App\Http\Controllers;

use App\Models\Matiere;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatiereController extends BaseController
{
    protected $model = Matiere::class;

    protected $relationsToCheck = ['evaluations', 'absences'];

    protected $allowedWith = ['ue', 'ue.semestre', 'matiere.ue.semestre', 'enseignants', 'evaluations', 'evaluations.etudiant'];

    protected $maxWithDepth = 3;

    protected $filterCallbacks = [
        'libelle'          => 'filterByLibelle',
        'id_ue'            => 'filterByUe',
        'active'           => 'filterByActive',
        'id_enseignant'    => 'filterByEnseignant',
        'nombre_etudiants' => 'filterByNombreEtudiants',
    ];

    protected function filterByUe($query, $value)
    { 
        return $query->where('id_ue', $value);
    }

    protected function filterByEnseignant($query, $value)
    {
        return $query->whereHas('enseignants', function ($q) use ($value) {
            $q->where('utilisateurs.id_utilisateur', $value);
        });
    }

    protected function filterByNombreEtudiants($query, $value)
    {
        $query->withCount([
            'evaluations as etudiants' => function ($q) {
                $q->select(DB::raw('count(distinct id_etudiant)'));
            },
        ]);

        if (is_numeric($value)) {
            $query->having('etudiants', '>=', intval($value));
        }

        return $query;
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'libelle'     => 'sometimes|required|string|max:150',
            'coefficient' => 'sometimes|required|integer|min:1',
            'credits'     => 'sometimes|required|integer|min:1',
            'id_ue'       => 'sometimes|required|exists:ues,id_ue',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['libelle']     = 'required|string|max:150';
            $rules['coefficient'] = 'required|integer|min:1';
            $rules['credits']     = 'required|integer|min:1';
            $rules['id_ue']       = 'required|exists:ues,id_ue';
        }

        return $request->validate($rules);
    }
}