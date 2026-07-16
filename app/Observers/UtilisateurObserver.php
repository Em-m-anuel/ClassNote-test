<?php

namespace App\Observers;

use App\Models\Utilisateur;

class UtilisateurObserver
{
    /**
     * Handle the Utilisateur "created" event.
     */
    public function created(Utilisateur $utilisateur): void
    {
        //
    }

    /**
     * Handle the Utilisateur "updated" event.
     */
    public function updated(Utilisateur $utilisateur): void
    {
        // Si le nom ou le prénom change dans la table utilisateurs
        if ($utilisateur->isDirty(['nom', 'prenom'])) {
            // On met à jour l'étudiant lié s'il existe
            if ($utilisateur->etudiant) {
                $utilisateur->etudiant()->update([
                    'nom' => $utilisateur->nom,
                    'prenom' => $utilisateur->prenom,
                ]);
            }
        }
    }

    /**
     * Handle the Utilisateur "deleted" event.
     */
    public function deleted(Utilisateur $utilisateur): void
    {
        //
    }

    /**
     * Handle the Utilisateur "restored" event.
     */
    public function restored(Utilisateur $utilisateur): void
    {
        //
    }

    /**
     * Handle the Utilisateur "force deleted" event.
     */
    public function forceDeleted(Utilisateur $utilisateur): void
    {
        //
    }
}
