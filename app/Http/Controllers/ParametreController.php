<?php
namespace App\Http\Controllers;

use App\Models\Parametre;
use Illuminate\Http\Request;

class ParametreController extends BaseController
{
    protected $model = Parametre::class;

    protected $filterCallbacks = [
        'cle'    => 'filterByCle',
        'active' => 'filterByActive',
    ];

    protected $allowedWith = [];

    protected function filterByCle($query, $value)
    {
        return $query->where('cle', 'like', '%' . $value . '%');
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'cle'         => 'sometimes|required|string|max:100|unique:parametres,cle' . ($id ? ",$id,id_parametre" : ''),
            'valeur'      => 'sometimes|required|string|max:255',
            'libelle'     => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['cle']     = 'required|string|max:100|unique:parametres,cle';
            $rules['valeur']  = 'required|string|max:255';
            $rules['libelle'] = 'required|string|max:255';
        }

        return $request->validate($rules);
    }
}