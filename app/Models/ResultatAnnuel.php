<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResultatAnnuel extends Model
{
    use HasFactory;

    protected $table = 'resultats_annuels';
    protected $primaryKey = 'id_resultat_annuel';
    public $timestamps = true;

    protected $fillable = [
        'id_etudiant',
        'id_annee',
        'moyenne_annuelle',
        'credits_total',
        'decision_jury',
        'mention',
    ];

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'id_etudiant', 'id_etudiant');
    }

    public function anneeUniversitaire()
    {
        return $this->belongsTo(AnneeUniversitaire::class, 'id_annee', 'id_annee');
    }
}