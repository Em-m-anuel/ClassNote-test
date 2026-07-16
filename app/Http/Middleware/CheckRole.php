<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        // On vérifie si l'id_role de l'utilisateur est dans la liste autorisée
        if (!in_array($request->user()->id_role, $roles)) {
            abort(403, 'Action non autorisée.');
        }
        return $next($request);
    }
}
