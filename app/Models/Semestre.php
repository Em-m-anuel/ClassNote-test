<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Semestre extends Model
{
    use HasFactory;

    protected $table = 'semestres';
    protected $primaryKey = 'id_semestre';
    public $timestamps = true;

    protected $fillable = ['libelle', 'id_annee', 'credits_total', 'active'];

    public function anneeUniversitaire()
    {
        return $this->belongsTo(AnneeUniversitaire::class, 'id_annee', 'id_annee');
    }

    public function ues()
    {
        return $this->hasMany(Ue::class, 'id_semestre', 'id_semestre');
    }

    public function resultats()
    {
        return $this->hasMany(ResultatSemestre::class, 'id_semestre', 'id_semestre');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}