<?php
namespace App\Http\Controllers;

use App\Models\Absence;
use App\Services\CalculService;
use Illuminate\Http\Request;

class AbsenceController extends BaseController
{
    protected $model = Absence::class;
    protected $allowedWith = [
        'etudiant',
        'matiere',
        'matiere.ue',
        'matiere.ue.semestre'
    ];
    protected $filterCallbacks = [
        'id_etudiant' => 'filterByEtudiant',
        'id_matiere'  => 'filterByMatiere',
    ];
    protected $maxWithDepth = 3;

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterByMatiere($query, $value)
    {
        return $query->where('id_matiere', $value);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);

        $absence = Absence::updateOrCreate(
            ['id_etudiant' => $data['id_etudiant'], 'id_matiere' => $data['id_matiere']],
            ['heures' => $data['heures']]
        );

        // Recalcul après mise à jour des absences
        app(CalculService::class)->recalculerDepuisMatiere($data['id_etudiant'], $data['id_matiere']);

        return response()->json(['message' => 'Absence enregistrée, moyennes recalculées', 'data' => $absence], 201);
    }

    protected function validateData(Request $request, $id = null)
    {
        $rules = [
            'id_etudiant' => 'sometimes|required|exists:etudiants,id_etudiant',
            'id_matiere'  => 'sometimes|required|exists:matieres,id_matiere',
            'heures'      => 'sometimes|required|numeric|min:0',
            'active'      => 'boolean',
        ];

        if ($id === null) {
            $rules['id_etudiant'] = 'required|exists:etudiants,id_etudiant';
            $rules['id_matiere']  = 'required|exists:matieres,id_matiere';
            $rules['heures']      = 'required|numeric|min:0';
        }

        return $request->validate($rules);
    }
}