<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Evaluation extends Model
{
    use HasFactory;

    protected $table = 'evaluations';
    protected $primaryKey = 'id_evaluation';
    public $timestamps = true;

    protected $fillable = [
        'id_etudiant',
        'id_matiere',
        'type',
        'note',
        'date_saisie',
        'id_utilisateur_saisie',
        'active',
    ];

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'id_etudiant', 'id_etudiant');
    }

    public function matiere()
    {
        return $this->belongsTo(Matiere::class, 'id_matiere', 'id_matiere');
    }

    public function utilisateurSaisie()
    {
        return $this->belongsTo(Utilisateur::class, 'id_utilisateur_saisie', 'id_utilisateur');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}