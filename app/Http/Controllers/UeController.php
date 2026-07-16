<?php
namespace App\Http\Controllers;

use App\Models\Ue;
use Illuminate\Http\Request;

class UeController extends BaseController
{
    protected $model = Ue::class;

    protected $relationsToCheck = ['matieres'];

    protected $allowedWith = ['semestre', 'semestre.anneeUniversitaire', 'matieres'];

    protected $filterCallbacks = [
        'libelle'      => 'filterByLibelle',
        'code'         => 'filterByCode',
        'id_semestre'  => 'filterBySemestre',
        'active'       => 'filterByActive',
    ];

    protected function filterByCode($query, $value)
    {
        return $query->where('code', 'like', '%' . $value . '%');
    }

    protected function filterBySemestre($query, $value)
    {
        return $query->where('id_semestre', $value);
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'code'        => 'sometimes|required|string|max:20',
            'libelle'     => 'sometimes|required|string|max:150',
            'id_semestre' => 'sometimes|required|exists:semestres,id_semestre',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['code']        = 'required|string|max:20';
            $rules['libelle']     = 'required|string|max:150';
            $rules['id_semestre'] = 'required|exists:semestres,id_semestre';
        }

        return $request->validate($rules);
    }
}