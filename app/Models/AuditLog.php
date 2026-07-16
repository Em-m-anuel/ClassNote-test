<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';
    protected $primaryKey = 'id_log';
    public $timestamps = false; // seulement created_at

    protected $fillable = [
        'id_utilisateur',
        'action',
        'table_name',
        'id_enregistrement',
        'anciennes_valeurs',
        'nouvelles_valeurs',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'anciennes_valeurs' => 'array',
        'nouvelles_valeurs' => 'array',
    ];

    public function utilisateur()
    {
        return $this->belongsTo(Utilisateur::class, 'id_utilisateur', 'id_utilisateur');
    }
}