<?php
namespace App\Http\Controllers;

use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;

class UtilisateurController extends BaseController
{
    protected $model = Utilisateur::class;

    protected $relationsToCheck = ['etudiant'];

    protected $allowedWith = ['role', 'etudiant', 'matieres'];

    protected $filterCallbacks = [
        'nom'     => 'filterByNom',
        'id_role' => 'filterByRole',
        'active'  => 'filterByActive',
    ];

    protected function filterByNom($query, $value)
    {
        return $query->where(function ($q) use ($value) {
            $q->where('nom', 'like', '%' . $value . '%')
              ->orWhere('prenom', 'like', '%' . $value . '%')
              ->orWhere('email', 'like', '%' . $value . '%');
        });
    }

    protected function filterByRole($query, $value)
    {
        return $query->where('id_role', $value);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);

        return DB::transaction(function () use ($data, $request) {
            $data['password'] = Hash::make($data['password']);

            // Extraire les champs étudiant avant de créer l'utilisateur
            $etudiantFields = Arr::only($data, [
                'matricule', 'date_naissance', 'lieu_naissance',
                'type_bac', 'etablissement_origine'
            ]);
            $userData = Arr::except($data, array_keys($etudiantFields));

            $user = $this->model::create($userData);

            if ((int) $user->id_role === 4) {
                $user->etudiant()->create(array_merge([
                    'nom'    => $user->nom,
                    'prenom' => $user->prenom,
                    'active' => 1,
                ], $etudiantFields));
            }

            $this->logAudit('CREATE_USER_WITH_STUDENT', $user);
            return response()->json($user->load('etudiant'), 201);
        });
    }

    public function update(Request $request, $id)
    {
        $item = $this->model::find($id);
        if (!$item) {
            return response()->json(['message' => 'Non trouvé'], 404);
        }

        $anciennesValeurs = $item->toArray();
        $data = $this->validateData($request, $id);

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        return DB::transaction(function () use ($item, $data, $anciennesValeurs) {
            $etudiantFields = Arr::only($data, [
                'matricule', 'date_naissance', 'lieu_naissance',
                'type_bac', 'etablissement_origine'
            ]);
            $userData = Arr::except($data, array_keys($etudiantFields));

            $item->update($userData);

            // Si c'est un étudiant
            if ((int) $item->id_role === 4) {
                $syncData = array_merge(
                    Arr::only($userData, ['nom', 'prenom']),
                    array_filter($etudiantFields, fn($v) => $v !== null && $v !== '')
                );

                // updateOrCreate : crée si n'existe pas, met à jour sinon
                $item->etudiant()->updateOrCreate(
                    ['id_utilisateur' => $item->id_utilisateur],
                    array_merge(['active' => 1], $syncData)
                );
            }

            $this->logAudit('UPDATE', $item, $anciennesValeurs);

            return response()->json([
                'message' => 'Utilisateur mis à jour',
                'data'    => $item->fresh()->load('etudiant')  // fresh() pour recharger depuis DB
            ]);
        });
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'nom'       => $id ? 'sometimes|required|string|max:100' : 'required|string|max:100',
            'prenom'    => $id ? 'sometimes|required|string|max:100' : 'required|string|max:100',
            'email'     => ($id ? 'sometimes|required|email|unique:utilisateurs,email,' . $id . ',id_utilisateur' : 'required|email|unique:utilisateurs,email'),
            'password'  => $id ? 'nullable|string' : 'required|string',
            'id_role'   => $id ? 'sometimes|required|exists:roles,id_role' : 'required|exists:roles,id_role',
            'active'    => 'boolean',
        ];

        // Validation des champs étudiant si id_role == 4
        if ((int) $request->id_role === 4) {
            $rules['matricule']               = $id ? 'nullable|string|max:100' : 'required|string|max:100';
            $rules['date_naissance']          = 'nullable|date';
            $rules['lieu_naissance']          = 'nullable|string|max:150';
            $rules['type_bac']                = 'nullable|string|max:50';
            $rules['etablissement_origine']   = 'nullable|string|max:150';
        }

        return $request->validate($rules);
    }
}