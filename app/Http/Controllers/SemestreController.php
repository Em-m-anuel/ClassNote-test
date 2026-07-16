<?php
namespace App\Http\Controllers;

use App\Models\Semestre;
use Illuminate\Http\Request;

class SemestreController extends BaseController
{
    protected $model = Semestre::class;

    protected $relationsToCheck = ['ues', 'resultats'];

    protected $allowedWith = ['anneeUniversitaire', 'ues', 'ues.matieres'];

    protected $filterCallbacks = [
        'libelle'  => 'filterByLibelle',
        'id_annee' => 'filterByAnnee',
        'active'   => 'filterByActive',
    ];

    protected function filterByAnnee($query, $value)
    {
        return $query->where('id_annee', $value);
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'libelle'       => 'sometimes|required|string|max:10',
            'id_annee'      => 'sometimes|required|exists:annees_universitaires,id_annee',
            'credits_total' => 'sometimes|required|integer|min:1',
            'active'        => 'boolean',
        ];

        if ($id === null) {
            $rules['libelle']  = 'required|string|max:10';
            $rules['id_annee'] = 'required|exists:annees_universitaires,id_annee';
        }

        return $request->validate($rules);
    }
}