<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ue extends Model
{
    use HasFactory;

    protected $table = 'ues';
    protected $primaryKey = 'id_ue';
    public $timestamps = true;

    protected $fillable = ['code', 'libelle', 'id_semestre', 'active'];

    public function semestre()
    {
        return $this->belongsTo(Semestre::class, 'id_semestre', 'id_semestre');
    }

    public function matieres()
    {
        return $this->hasMany(Matiere::class, 'id_ue', 'id_ue');
    }

    public function moyennesUes()
    {
        return $this->hasMany(MoyenneUe::class, 'id_ue', 'id_ue');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}