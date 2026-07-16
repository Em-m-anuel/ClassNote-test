<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Etudiant extends Model
{
    use HasFactory;

    protected $table = 'etudiants';
    protected $primaryKey = 'id_etudiant';
    public $timestamps = true;

    protected $fillable = [
        'nom', 
        'prenom',
        'date_naissance',
        'lieu_naissance',
        'type_bac',
        'matricule',
        'etablissement_origine',
        'id_utilisateur',
        'active',
    ];

    public function utilisateur()
    {
        return $this->belongsTo(Utilisateur::class, 'id_utilisateur', 'id_utilisateur');
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class, 'id_etudiant', 'id_etudiant');
    }

    public function absences()
    {
        return $this->hasMany(Absence::class, 'id_etudiant', 'id_etudiant');
    }

    public function moyennesMatieres()
    {
        return $this->hasMany(MoyenneMatiere::class, 'id_etudiant', 'id_etudiant');
    }

    public function moyennesUes()
    {
        return $this->hasMany(MoyenneUe::class, 'id_etudiant', 'id_etudiant');
    }

    public function resultatsSemestres()
    {
        return $this->hasMany(ResultatSemestre::class, 'id_etudiant', 'id_etudiant');
    }

    public function resultatAnnuel()
    {
        return $this->hasMany(ResultatAnnuel::class, 'id_etudiant', 'id_etudiant');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}