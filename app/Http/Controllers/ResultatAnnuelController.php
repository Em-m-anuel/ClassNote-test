<?php
namespace App\Http\Controllers;

use App\Models\ResultatAnnuel;
use Illuminate\Http\Request;

class ResultatAnnuelController extends BaseController
{
    protected $model = ResultatAnnuel::class;

    protected $allowedWith = ['etudiant', 'anneeUniversitaire'];

    protected $filterCallbacks = [
        'id_etudiant'   => 'filterByEtudiant',
        'id_annee'      => 'filterByAnnee',
        'decision_jury' => 'filterByDecision',
        'mention'       => 'filterByMention',
    ];

    protected function filterByEtudiant($query, $value)
    {
        return $query->where('id_etudiant', $value);
    }

    protected function filterByAnnee($query, $value)
    {
        return $query->where('id_annee', $value);
    }

    protected function filterByDecision($query, $value)
    {
        return $query->where('decision_jury', $value);
    }

    protected function filterByMention($query, $value)
    {
        return $query->where('mention', $value);
    }
}