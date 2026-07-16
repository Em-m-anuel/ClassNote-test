<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MoyenneUe extends Model
{
    use HasFactory;

    protected $table = 'moyennes_ues';
    protected $primaryKey = 'id_moyenne_ue';
    public $timestamps = true;

    protected $fillable = [
        'id_etudiant',
        'id_ue',
        'moyenne',
        'credits_acquis',
        'compense',
        'acquise',
    ];

    public function etudiant()
    {
        return $this->belongsTo(Etudiant::class, 'id_etudiant', 'id_etudiant');
    }

    public function ue()
    {
        return $this->belongsTo(Ue::class, 'id_ue', 'id_ue');
    }
}