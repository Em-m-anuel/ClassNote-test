<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnneeUniversitaire extends Model
{
    use HasFactory;

    protected $table = 'annees_universitaires';
    protected $primaryKey = 'id_annee';
    public $timestamps = true;

    protected $fillable = ['libelle', 'active'];

    public function semestres()
    {
        return $this->hasMany(Semestre::class, 'id_annee', 'id_annee');
    }

    public function resultatsAnnuels()
    {
        return $this->hasMany(ResultatAnnuel::class, 'id_annee', 'id_annee');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}