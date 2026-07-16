<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\Utilisateur; 
use App\Observers\UtilisateurObserver;

use App\Models\Etudiant;
use App\Observers\EtudiantObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Etudiant::observe(EtudiantObserver::class);
        Utilisateur::observe(UtilisateurObserver::class);
        //
    }
}
