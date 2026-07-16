<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Parametre extends Model
{
    use HasFactory;

    protected $table = 'parametres';
    protected $primaryKey = 'id_parametre';
    public $timestamps = true;

    protected $fillable = [
        'cle',
        'valeur',
        'libelle',
        'description',
        'active',
    ];

    /**
     * Récupère une valeur de paramètre par sa clé
     */
    public static function valeur(string $cle, $defaut = null)
    {
        $param = self::where('cle', $cle)->where('active', 1)->first();
        return $param ? $param->valeur : $defaut;
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}