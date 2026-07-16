<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MoyenneMatiere extends Model
{
    use HasFactory;

    protected $table = 'moyennes_matieres';
    protected $primaryKey = 'id_moyenne_matiere';
    public $timestamps = true;

    protected $fillable = [
        'id_etudiant',
        'id_matiere',
        'note_cc',
        'note_examen',
        'note_rattrapage',
        'penalite_absence',
        'moyenne',
        'rattrapage_utilise',
    ];

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'id_etudiant', 'id_etudiant');
    }

    public function matiere()
    {
        return $this->belongsTo(Matiere::class, 'id_matiere', 'id_matiere');
    }
}