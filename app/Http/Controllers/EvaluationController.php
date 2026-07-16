<?php
namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Services\CalculService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EvaluationController extends BaseController
{
    protected $model = Evaluation::class;

    protected $allowedWith = ['etudiant', 'matiere', 'matiere.ue', 'utilisateurSaisie'];

    protected $filterCallbacks = [
        'id_etudiant'   => 'filterByEtudiant', 
        'id_matiere'    => 'filterByMatiere',
        'type'          => 'filterByType',
        'active'        => 'filterByActive',
        'id_enseignant' => 'filterByEnseignant',
    ];

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterByMatiere($query, $value)
    {
        return $query->where('id_matiere', $value);
    }

    protected function filterByEnseignant($query, $value)
    {
        return $query->whereHas('matiere.enseignants', function ($q) use ($value) {
            $q->where('utilisateurs.id_utilisateur', $value);
        });
    }

    protected function filterByType($query, $value)
    {
        return $query->where('type', $value);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['id_utilisateur_saisie'] = Auth::id();

        $evaluation = Evaluation::updateOrCreate(
            ['id_etudiant' => $data['id_etudiant'], 'id_matiere' => $data['id_matiere'], 'type' => $data['type']],
            $data
        );

        // Recalcul en cascade après saisie
        app(CalculService::class)->recalculerDepuisMatiere($data['id_etudiant'], $data['id_matiere']);

        $this->logAudit('CREATE', $evaluation);

        return response()->json(['message' => 'Note enregistrée, moyennes recalculées', 'data' => $evaluation], 201);
    }

    public function update(Request $request, $id)
    {
        $evaluation = Evaluation::find($id);

        if (!$evaluation) {
            return response()->json(['message' => 'Non trouvé'], 404);
        }

        $anciennesValeurs = $evaluation->toArray();
        $data = $this->validateData($request, $id);
        $data['id_utilisateur_saisie'] = Auth::id();

        $evaluation->update($data);

        // Recalcul en cascade après modification
        app(CalculService::class)->recalculerDepuisMatiere($evaluation->id_etudiant, $evaluation->id_matiere);

        $this->logAudit('UPDATE', $evaluation, $anciennesValeurs);

        return response()->json(['message' => 'Note mise à jour, moyennes recalculées', 'data' => $evaluation]);
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'id_etudiant' => 'sometimes|required|exists:etudiants,id_etudiant',
            'id_matiere'  => 'sometimes|required|exists:matieres,id_matiere',
            'type'        => 'sometimes|required|in:CC,Examen,Rattrapage',
            'note'        => 'nullable|numeric|min:0|max:20',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['id_etudiant'] = 'required|exists:etudiants,id_etudiant';
            $rules['id_matiere']  = 'required|exists:matieres,id_matiere';
            $rules['type']        = 'required|in:CC,Examen,Rattrapage';
        }

        return $request->validate($rules);
    }
}