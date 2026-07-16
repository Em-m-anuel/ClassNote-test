<?php

namespace App\Observers;

use App\Models\Etudiant;

class EtudiantObserver
{
    /**
     * Handle the Etudiant "created" event.
     */
    public function created(Etudiant $etudiant): void
    {
        //
    }

    /**
     * Handle the Etudiant "updated" event.
     */
    public function updated(Etudiant $etudiant): void
    {
        if ($etudiant->isDirty(['nom', 'prenom'])) {
            $etudiant->utilisateur()->update([
                'nom' => $etudiant->nom,
                'prenom' => $etudiant->prenom,
            ]);
        }
    }

    /**
     * Handle the Etudiant "deleted" event.
     */
    public function deleted(Etudiant $etudiant): void
    {
        //
    }

    /**
     * Handle the Etudiant "restored" event.
     */
    public function restored(Etudiant $etudiant): void
    {
        //
    }

    /**
     * Handle the Etudiant "force deleted" event.
     */
    public function forceDeleted(Etudiant $etudiant): void
    {
        //
    }
}
