<?php
namespace App\Http\Controllers;

use App\Models\ResultatSemestre;
use Illuminate\Http\Request;

class ResultatSemestreController extends BaseController
{
    protected $model = ResultatSemestre::class;

    protected $allowedWith = ['etudiant', 'semestre', 'semestre.anneeUniversitaire'];

    protected $filterCallbacks = [
        'id_etudiant'  => 'filterByEtudiant',
        'id_semestre'  => 'filterBySemestre',
        'id_annee'     => 'filterByAnnee',
        'valide'       => 'filterByValide',
    ];

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterBySemestre($query, $value)
    {
        return $query->where('id_semestre', $value);
    }

    protected function filterByAnnee($query, $value)
    {
        return $query->whereHas('semestre', fn($q) => $q->where('id_annee', $value));
    }

    protected function filterByValide($query, $value)
    {
        return $query->where('valide', $value);
    }
}