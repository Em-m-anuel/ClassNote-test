<?php
namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Http\Request;

class RoleController extends BaseController
{
    protected $model = Role::class;

    protected $relationsToCheck = ['utilisateurs'];

    protected $allowedWith = ['utilisateurs'];

    protected $filterCallbacks = [
        'libelle' => 'filterByLibelle',
        'active'  => 'filterByActive',
    ];

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'libelle'     => 'sometimes|required|string|max:50|unique:roles,libelle' . ($id ? ",$id,id_role" : ''),
            'description' => 'nullable|string',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['libelle'] = 'required|string|max:50|unique:roles,libelle';
        }

        return $request->validate($rules);
    }
}