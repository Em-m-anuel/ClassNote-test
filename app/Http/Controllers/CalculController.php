<?php
namespace App\Http\Controllers;

use App\Services\CalculService;
use Illuminate\Http\Request;

class CalculController extends Controller
{
    protected CalculService $calculService;

    public function __construct(CalculService $calculService)
    {
        $this->calculService = $calculService;
    }

    /**
     * Recalcul complet pour un étudiant
     */
    public function recalculerEtudiant(Request $request, $id_etudiant)
    {
        $this->calculService->recalculerTout($id_etudiant);
        return response()->json(['message' => 'Recalcul complet effectué pour l\'étudiant ' . $id_etudiant]);
    }

    /**
     * Recalcul pour toute la promotion
     */
    public function recalculerPromotion(Request $request)
    {
        $request->validate(['id_annee' => 'required|exists:annees_universitaires,id_annee']);

        $etudiants = \App\Models\Etudiant::where('active', 1)->get();

        foreach ($etudiants as $etudiant) {
            $this->calculService->recalculerTout($etudiant->id_etudiant);
        }

        return response()->json(['message' => 'Recalcul complet de la promotion effectué', 'nb_etudiants' => $etudiants->count()]);
    }
}