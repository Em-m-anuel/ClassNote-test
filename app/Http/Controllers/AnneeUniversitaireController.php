<?php
namespace App\Http\Controllers;

use App\Models\AnneeUniversitaire;
use Illuminate\Http\Request;

class AnneeUniversitaireController extends BaseController
{
    protected $model = AnneeUniversitaire::class;

    protected $relationsToCheck = ['semestres'];

    protected $allowedWith = ['semestres', 'semestres.ues'];

    protected $filterCallbacks = [
        'libelle' => 'filterByLibelle',
        'active'  => 'filterByActive',
    ];

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'libelle' => 'sometimes|required|string|max:20|unique:annees_universitaires,libelle' . ($id ? ",$id,id_annee" : ''),
            'active'  => 'boolean',
        ];

        if ($id === null) {
            $rules['libelle'] = 'required|string|max:20|unique:annees_universitaires,libelle';
        }

        return $request->validate($rules);
    }
}