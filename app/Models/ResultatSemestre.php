<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResultatSemestre extends Model
{
    use HasFactory;

    protected $table = 'resultats_semestres';
    protected $primaryKey = 'id_resultat_semestre';
    public $timestamps = true;

    protected $fillable = [
        'id_etudiant',
        'id_semestre',
        'moyenne_semestre',
        'credits_total',
        'valide',
        'decision',
    ];

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'id_etudiant', 'id_etudiant');
    }

    public function semestre()
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }
}