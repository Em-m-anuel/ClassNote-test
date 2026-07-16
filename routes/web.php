<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{
    AdminController,
    ParametreController, RoleController, UtilisateurController,
    AnneeUniversitaireController, SemestreController, UeController,
    MatiereController, EtudiantController, EvaluationController,
    AbsenceController, MoyenneMatiereController, MoyenneUeController,
    ResultatSemestreController, ResultatAnnuelController, CalculController, 
    ImportController, ExportController, SecretariatController
};

Route::get('/', function () { return view('welcome'); });

// Route AJAX accessible sans auth pour les tests
Route::get('/moyennes-matieres',  [MoyenneMatiereController::class, 'index']);
Route::get('/moyennes-ues',       [MoyenneUeController::class, 'index']);
Route::get('/absences',           [AbsenceController::class, 'index']);
Route::get('/resultats-semestres',[ResultatSemestreController::class, 'index']);
Route::get('/resultats-annuels',  [ResultatAnnuelController::class, 'index']);

// --- ROUTES PROTÉGÉES (AUTH) ---
Route::middleware('auth')->group(function () {

    // 1. DASHBOARDS SPÉCIFIQUES (Pages Blade avec Layout)
    // --------------------------------------------------
    
    // Route Admin (ID Rôle 1)
    Route::get('/admin/dashboard', [AdminController::class, 'users'])
        ->middleware(['auth', 'role:1'])
        ->name('admin.dashboard');

    Route::prefix('admin')->name('admin.')->middleware('role:1')->group(function () {
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::get('/audit', [AdminController::class, 'audit'])->name('audit');
        Route::get('/referentiels', [AdminController::class, 'referentiels'])->name('referentiels');
        Route::get('/import-export', [AdminController::class, 'importExport'])->name('import-export');
        Route::get('/params', [AdminController::class, 'params'])->name('params');
    });

    // Route Enseignant (ID Rôle 2)
    Route::prefix('enseignant')->name('enseignant.')->middleware(['auth', 'role:2'])->group(function () {
        Route::get('/dashboard', fn() => view('enseignant.dashboard'))->name('dashboard');
        Route::get('/resultats', fn() => view('enseignant.resultats'))->name('resultats');
        
        // API Routes pour récupérer les données
        Route::get('/api/matieres', function () {
            $matieres = \App\Models\Matiere::where('active', 1)
                ->with(['ue.semestre'])
                ->get()
                ->map(fn($m) => [
                    'id' => $m->id_matiere,
                    'code' => $m->code ?? "MAT-{$m->id_matiere}",
                    'name' => $m->libelle,
                    'sem' => $m->ue?->semestre?->libelle ?? 'S?',
                    'credits' => $m->credits,
                    'coefficient' => $m->coefficient,
                ]);
            return response()->json($matieres);
        });
        
        // API pour récupérer les étudiants et évaluations d'une matière
        Route::get('/api/matiere/{id_matiere}/etudiants-evaluations', function ($id_matiere) {
            $matiere = \App\Models\Matiere::find($id_matiere);
            if (!$matiere) return response()->json(['message' => 'Matière non trouvée'], 404);
            
            $evaluations = \App\Models\Evaluation::where('id_matiere', $id_matiere)
                ->with('etudiant')
                ->get()
                ->groupBy('id_etudiant');
            
            $data = $evaluations->map(function($evals, $id_etudiant) {
                $etudiant = $evals->first()->etudiant;
                $notesMap = [];
                foreach ($evals as $eval) {
                    $notesMap[$eval->type] = $eval->note;
                }
                return [
                    'id_etudiant' => $id_etudiant,
                    'nom' => "{$etudiant->prenom} {$etudiant->nom}",
                    'numero' => $etudiant->numero_etudiant ?? "E-{$id_etudiant}",
                    'init' => substr($etudiant->prenom ?? '', 0, 1) . substr($etudiant->nom ?? '', 0, 1),
                    'cc' => $notesMap['CC'] ?? null,
                    'exam' => $notesMap['Examen'] ?? null,
                    'ratt' => $notesMap['Rattrapage'] ?? null,
                ];
            })->values();
            
            return response()->json($data);
        });
    });

    // Route Étudiant (ID Rôle 4)
    Route::prefix('etudiant')->name('etudiant.')->middleware(['auth', 'role:4'])->group(function () {
        Route::get('/dashboard', fn() => view('etudiant.dashboard'))->name('dashboard');
        Route::get('/notes',     fn() => view('etudiant.notes'))    ->name('notes');
        Route::get('/absences',  fn() => view('etudiant.absences')) ->name('absences');
        Route::get('/bulletins', fn() => view('etudiant.bulletins'))->name('bulletins');
        Route::get('/profil',    fn() => view('etudiant.profil'))   ->name('profil');
    });

    // Route Secrétariat (ID Rôle 3) - Pages Blade
    Route::prefix('secretariat')->name('secretariat.')->middleware(['auth', 'role:3'])->group(function () {
        Route::get('/dashboard', fn() => view('secretariat.dashboard'))->name('dashboard');
        Route::get('/etudiants', fn() => view('secretariat.etudiants'))->name('etudiants');
        Route::get('/notes', fn() => view('secretariat.notes'))->name('notes');
        Route::get('/absences', fn() => view('secretariat.absences'))->name('absences');
        Route::get('/bulletins', fn() => view('secretariat.bulletins'))->name('bulletins');
    });

    // 2. API RESOURCES (pour les appels AJAX)
    // --------------------------------------------------
    
    // Routes API partagées entre Admin (1) et Secrétariat (3)
    Route::middleware(['auth', 'role:1,3'])->group(function () {
        Route::apiResource('parametres', ParametreController::class);
        Route::apiResource('roles', RoleController::class);
        Route::apiResource('utilisateurs', UtilisateurController::class);
        Route::apiResource('semestres', SemestreController::class);
        Route::post('import/preview',         [ImportController::class, 'preview']);
        Route::post('import/revalidate-row',  [ImportController::class, 'revalidateRow']);
        Route::post('import/store',           [ImportController::class, 'store']);
        Route::get('export/matieres',         [ExportController::class, 'matieres']);
        Route::get('export/semestres',        [ExportController::class, 'semestres']);
    });

    // Routes API accessibles à tous les rôles authentifiés (avec restrictions internes)
    Route::apiResource('ues', UeController::class);
    Route::apiResource('matieres', MatiereController::class);
    Route::apiResource('etudiants', EtudiantController::class);
    Route::apiResource('evaluation', EvaluationController::class);
    Route::apiResource('absences', AbsenceController::class);
    Route::apiResource('annees-universitaires', AnneeUniversitaireController::class);

    // ⚙️ API (DATA)
    Route::prefix('api/secretariat')->middleware(['auth', 'role:3'])->group(function () {

        Route::get('/dashboard', [SecretariatController::class, 'dashboardStats']);
        Route::get('/etudiants', [SecretariatController::class, 'etudiants']);
        Route::get('/notes', [SecretariatController::class, 'notesAggregated']);
        Route::get('/absences', [SecretariatController::class, 'absences']);
        Route::get('/bulletins', [SecretariatController::class, 'bulletinsList']);
        Route::get('/bulletins/{id}', [SecretariatController::class, 'bulletinShow']);

    });

    // Résultats (Lecture seule)
    Route::apiResource('moyennes-matieres', MoyenneMatiereController::class)->only(['index', 'show']);
    Route::apiResource('resultats-annuels', ResultatAnnuelController::class)->only(['index', 'show']);

    // Recalcul (Admin seulement)
    Route::post('calcul/etudiant/{id_etudiant}', [CalculController::class, 'recalculerEtudiant'])
        ->middleware('role:1');

    // Profile commun
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';