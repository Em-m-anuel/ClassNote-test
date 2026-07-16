<?php
namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\Evaluation;
use App\Models\Matiere;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class ImportController extends Controller
{
    /**
     * Reçoit le fichier CSV/Excel, valide chaque ligne contre la DB
     * et retourne le résultat de prévisualisation.
     */
    public function preview(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $file = $request->file('file');
        $ext  = strtolower($file->getClientOriginalExtension());

        // Lire les lignes brutes
        $rows = $ext === 'csv'
            ? $this->readCsv($file->getRealPath())
            : $this->readExcel($file->getRealPath());

        if (empty($rows)) {
            return response()->json(['message' => 'Fichier vide ou illisible'], 422);
        }

        // Charger tous les matricules et libellés une seule fois (évite N+1)
        $matriculesValides = Etudiant::where('active', 1)
            ->pluck('id_etudiant', 'matricule'); // ['MAT001' => 3, ...]

        $matieresValides = Matiere::where('active', 1)
            ->pluck('id_matiere', 'libelle');    // ['Virtualisation' => 8, ...]

        $result = [];

        foreach ($rows as $i => $row) {
            $matricule  = trim($row['matricule']  ?? $row['Matricule']  ?? '');
            $matiere    = trim($row['matiere']    ?? $row['Matiere']    ?? '');
            $cc         = trim($row['cc']         ?? $row['CC']         ?? '');
            $examen     = trim($row['examen']     ?? $row['Examen']     ?? '');
            $rattrapage = trim($row['rattrapage'] ?? $row['Rattrapage'] ?? '');

            $errors = [];

            // Vérification matricule
            $idEtudiant = $matriculesValides[$matricule] ?? null;
            if (!$matricule) {
                $errors[] = 'Matricule manquant';
            } elseif (!$idEtudiant) {
                $errors[] = 'Matricule introuvable en base';
            }

            // Vérification matière
            $idMatiere = $matieresValides[$matiere] ?? null;
            if (!$matiere) {
                $errors[] = 'Matière manquante';
            } elseif (!$idMatiere) {
                $errors[] = 'Matière inconnue';
            }

            // Vérification notes
            foreach (['cc' => $cc, 'examen' => $examen, 'rattrapage' => $rattrapage] as $type => $val) {
                if ($val === '') continue;
                $n = filter_var($val, FILTER_VALIDATE_FLOAT);
                if ($n === false) {
                    $errors[] = "Note $type invalide (format incorrect)";
                } elseif ($n < 0 || $n > 20) {
                    $errors[] = "Note $type invalide (doit être entre 0 et 20, valeur: $val)";
                }
            }

            $result[] = [
                '_id'           => $i + 1,
                'matricule'     => $matricule,
                'matiere'       => $matiere,
                'cc'            => $cc,
                'examen'        => $examen,
                'rattrapage'    => $rattrapage,
                'id_etudiant'   => $idEtudiant,
                'id_matiere'    => $idMatiere,
                'errors'        => $errors,
                'valid'         => empty($errors),
            ];
        }

        return response()->json([
            'rows'       => $result,
            'total'      => count($result),
            'valid'      => collect($result)->where('valid', true)->count(),
            'error_count'=> collect($result)->where('valid', false)->count(),
        ]);
    }

    // ── Lecteurs ────────────────────────────────────────────────────────────────

    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        $headers = null;

        while (($line = fgetcsv($handle, 1000, ',')) !== false) {
            if (!$headers) {
                $headers = array_map('strtolower', array_map('trim', $line));
                continue;
            }
            $rows[] = array_combine($headers, $line);
        }
        fclose($handle);
        return $rows;
    }

    private function readExcel(string $path): array
    {
        // Nécessite : composer require phpoffice/phpspreadsheet
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet       = $spreadsheet->getActiveSheet();
        $rows        = [];
        $headers     = null;

        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            foreach ($row->getCellIterator() as $cell) {
                $cells[] = trim((string) $cell->getValue());
            }
            if (!$headers) {
                $headers = array_map('strtolower', $cells);
                continue;
            }
            if (array_filter($cells)) { // ignorer les lignes vides
                $rows[] = array_combine($headers, array_slice($cells, 0, count($headers)));
            }
        }
        return $rows;
    }

    /**
     * Revalide une seule ligne après édition côté client
     */
    public function revalidateRow(Request $request)
    {
        $request->validate([
            'matricule'  => 'required|string',
            'matiere'    => 'required|string',
            'cc'         => 'nullable|string',
            'examen'     => 'nullable|string',
            'rattrapage' => 'nullable|string',
        ]);

        $matriculesValides = Etudiant::where('active', 1)->pluck('id_etudiant', 'matricule');
        $matieresValides   = Matiere::where('active', 1)->pluck('id_matiere', 'libelle');

        $matricule  = trim($request->matricule);
        $matiere    = trim($request->matiere);
        $errors     = [];

        $idEtudiant = $matriculesValides[$matricule] ?? null;
        if (!$idEtudiant) $errors[] = 'Matricule introuvable en base';

        $idMatiere = $matieresValides[$matiere] ?? null;
        if (!$idMatiere) $errors[] = 'Matière inconnue';

        foreach (['cc' => $request->cc, 'examen' => $request->examen, 'rattrapage' => $request->rattrapage] as $type => $val) {
            if ($val === '' || $val === null) continue;
            $n = filter_var($val, FILTER_VALIDATE_FLOAT);
            if ($n === false) {
                $errors[] = "Note $type invalide (format incorrect)";
            } elseif ($n < 0 || $n > 20) {
                $errors[] = "Note $type invalide (doit être entre 0 et 20)";
            }
        }

        return response()->json([
            'valid'       => empty($errors),
            'errors'      => $errors,
            'id_etudiant' => $idEtudiant,
            'id_matiere'  => $idMatiere,
        ]);
    }

    /**
     * Enregistrement en masse des lignes validées
     */
    public function store(Request $request)
    {
        $request->validate([
            'rows'                  => 'required|array|min:1',
            'rows.*.id_etudiant'    => 'required|integer|exists:etudiants,id_etudiant',
            'rows.*.id_matiere'     => 'required|integer|exists:matieres,id_matiere',
            'rows.*.cc'             => 'nullable|numeric|min:0|max:20',
            'rows.*.examen'         => 'nullable|numeric|min:0|max:20',
            'rows.*.rattrapage'     => 'nullable|numeric|min:0|max:20',
        ]);

        $userId  = Auth::id();
        $today   = now()->toDateString();
        $created = 0;

        DB::transaction(function () use ($request, $userId, $today, &$created) {
            foreach ($request->rows as $row) {
                foreach (['CC' => 'cc', 'Examen' => 'examen', 'Rattrapage' => 'rattrapage'] as $type => $field) {
                    $note = $row[$field];
                    if ($note === '' || $note === null) continue;

                    Evaluation::updateOrCreate(
                        [
                            'id_etudiant' => $row['id_etudiant'],
                            'id_matiere'  => $row['id_matiere'],
                            'type'        => $type,
                        ],
                        [
                            'note'                 => (float) $note,
                            'date_saisie'          => $today,
                            'id_utilisateur_saisie'=> $userId,
                            'active'               => 1,
                        ]
                    );
                    $created++;
                }

                // Recalcul après chaque étudiant/matière
                app(\App\Services\CalculService::class)
                    ->recalculerDepuisMatiere($row['id_etudiant'], $row['id_matiere']);
            }
        });

        return response()->json([
            'message' => "$created note(s) importée(s) avec succès.",
            'count'   => $created,
        ]);
    }
}