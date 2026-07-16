<?php

namespace App\Http\Controllers;

use App\Models\AnneeUniversitaire;
use App\Models\AuditLog;
use App\Models\Etudiant;
use App\Models\Evaluation;
use App\Models\Matiere;
use App\Models\Parametre;
use App\Models\ResultatAnnuel;
use App\Models\Role;
use App\Models\Semestre;
use App\Models\Ue;
use App\Models\Utilisateur;
use Illuminate\View\View;
use Illuminate\Support\Facades\Cache;

class AdminController extends Controller
{


public function params(): View
{
    $parametres = Cache::remember('params_all', 300, function () {
        return Parametre::orderBy('cle')->get();
    });

    return view('admin.params', [
        'parametres' => $parametres,
    ]);
}


public function users(): View
{
    $users = Utilisateur::with([
            'role:id_role,libelle',
            'matieres:id_matiere,libelle'
        ])
        ->select('id_utilisateur', 'nom', 'prenom', 'email', 'id_role', 'active', 'created_at')
        ->orderByDesc('id_utilisateur')
        ->get();

    $usersData = $users->map(function ($u) {
        return [
            'id' => $u->id_utilisateur,
            'nom' => $u->nom,
            'prenom' => $u->prenom,
            'email' => $u->email,
            'login' => explode('@', $u->email ?? '')[0] ?? $u->email,
            'role' => strtolower($u->role->libelle ?? ''),
            'role_label' => $u->role->libelle ?? '—',
            'active' => (int) ($u->active ?? 1),
            'created' => $u->created_at?->format('Y-m-d') ?? '—',
            'matieres' => $u->matieres->pluck('libelle'),
        ];
    });

    return view('admin.users', [
        'users' => $usersData,
        'roles' => Role::where('active', 1)->orderBy('id_role')->get(),
        'matieres' => Matiere::where('active', 1)->orderBy('libelle')->get(),
    ]);
}

    public function audit(): View
    {
        $logs = AuditLog::with('utilisateur')
            ->orderByDesc('id_log')
            ->limit(50)
            ->get();

        return view('admin.audit', [
            'logs' => $logs,
        ]);
    }

public function referentiels(): View
{
    return view('admin.referentiels', [
        'annees' => AnneeUniversitaire::latest('id_annee')->get(),
        'semestres' => Semestre::orderBy('id_semestre')->get(),
        'ues' => Ue::orderBy('id_ue')->get(),
        'matieres' => Matiere::orderBy('id_matiere')->get(),
    ]);
}

public function importExport(): View
{
    return view('admin.import-export', [
        'annees' => AnneeUniversitaire::latest('id_annee')->get(),
        'stats' => [
            'matieres' => Matiere::count(),
            'etudiants' => Etudiant::count(),
            'evaluations' => Evaluation::count(),
            'resultats_annuels' => ResultatAnnuel::count(),
        ],
    ]);
}

}
