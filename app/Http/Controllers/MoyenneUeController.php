<?php
namespace App\Http\Controllers;

use App\Models\MoyenneUe;
use Illuminate\Http\Request;

class MoyenneUeController extends BaseController
{
    protected $model = MoyenneUe::class;

    protected $allowedWith = ['etudiant', 'ue', 'ue.semestre'];

    protected $filterCallbacks = [
        'id_etudiant'  => 'filterByEtudiant',
        'id_ue'        => 'filterByUe',
        'id_semestre'  => 'filterBySemestre',
        'acquise'      => 'filterByAcquise',
        'compense'     => 'filterByCompense',
    ];

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterByUe($query, $value)
    {
        return $query->where('id_ue', $value);
    }

    protected function filterBySemestre($query, $value)
    {
        return $query->whereHas('ue', fn($q) => $q->where('id_semestre', $value));
    }

    protected function filterByAcquise($query, $value)
    {
        return $query->where('acquise', $value);
    }

    protected function filterByCompense($query, $value)
    {
        return $query->where('compense', $value);
    }
}