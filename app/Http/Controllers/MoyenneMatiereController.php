<?php
namespace App\Http\Controllers;

use App\Models\MoyenneMatiere;
use Illuminate\Http\Request;

class MoyenneMatiereController extends BaseController
{
    protected $model = MoyenneMatiere::class;

    protected $allowedWith = ['etudiant', 'matiere', 'matiere.ue','matiere.ue.semestre', 'matiere.absences',];

    protected $maxWithDepth = 3;

    protected $filterCallbacks = [
        'id_etudiant' => 'filterByEtudiant',
        'id_matiere'  => 'filterByMatiere',
        'id_ue'       => 'filterByUe',
        'id_semestre' => 'filterBySemestre',
    ];

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterByMatiere($query, $value)
    {
        return $query->where('id_matiere', $value);
    }

    protected function filterByUe($query, $value)
    {
        return $query->whereHas('matiere', fn($q) => $q->where('id_ue', $value));
    }

    protected function filterBySemestre($query, $value)
    {
        return $query->whereHas('matiere.ue', fn($q) => $q->where('id_semestre', $value));
    }
}