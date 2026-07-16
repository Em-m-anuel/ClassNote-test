<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Matiere extends Model
{
    use HasFactory;

    protected $table = 'matieres';
    protected $primaryKey = 'id_matiere';
    public $timestamps = true;

    protected $fillable = [
        'libelle',
        'coefficient',
        'credits',
        'id_ue',
        'active',
    ];

    public function ue()
    {
        return $this->belongsTo(Ue::class, 'id_ue', 'id_ue');
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class, 'id_matiere', 'id_matiere');
    }

    public function absences()
    {
        return $this->hasMany(Absence::class, 'id_matiere', 'id_matiere');
    }

    public function moyennesMatieres()
    {
        return $this->hasMany(MoyenneMatiere::class, 'id_matiere', 'id_matiere');
    }

    public function enseignants()
    {
        return $this->belongsToMany(Utilisateur::class, 'enseignant_matiere', 'id_matiere', 'id_utilisateur')
                    ->withTimestamps();
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}