<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;

class Utilisateur extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'utilisateurs';
    protected $primaryKey = 'id_utilisateur';
    public $timestamps = true;
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'password',
        'id_role',
        'active',
    ];

    protected $hidden = ['password', 'remember_token'];

    public function role()
    {
        return $this->belongsTo(Role::class, 'id_role', 'id_role');
    }

    public function etudiant()
    {
        return $this->hasOne(Etudiant::class, 'id_utilisateur', 'id_utilisateur');
    }

    /**
     * Matières dont cet utilisateur est enseignant
     */
    public function matieres()
    {
        return $this->belongsToMany(Matiere::class, 'enseignant_matiere', 'id_utilisateur', 'id_matiere')
                    ->withTimestamps();
    }

    public function hasRole(string $role): bool
    {
        return $this->role && $this->role->libelle === $role;
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}