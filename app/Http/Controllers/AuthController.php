<?php
namespace App\Http\Controllers;

use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $utilisateur = Utilisateur::where('email', $request->email)
                                  ->where('active', 1)
                                  ->with('role')
                                  ->first();

        if (!$utilisateur || !Hash::check($request->password, $utilisateur->password)) {
            return response()->json(['message' => 'Identifiants invalides'], 401);
        }

        // Supprimer les anciens tokens
        $utilisateur->tokens()->delete();

        $token = $utilisateur->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message'      => 'Connexion réussie',
            'token'        => $token,
            'utilisateur'  => [
                'id'     => $utilisateur->id_utilisateur,
                'nom'    => $utilisateur->nom,
                'prenom' => $utilisateur->prenom,
                'email'  => $utilisateur->email,
                'role'   => $utilisateur->role->libelle,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion réussie']);
    }

    public function me(Request $request)
    {
        $utilisateur = $request->user()->load('role');

        return response()->json([
            'id'     => $utilisateur->id_utilisateur,
            'nom'    => $utilisateur->nom,
            'prenom' => $utilisateur->prenom,
            'email'  => $utilisateur->email,
            'role'   => $utilisateur->role->libelle,
        ]);
    }
}