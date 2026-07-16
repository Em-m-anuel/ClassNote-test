<?php
namespace App\Http\Controllers;

use App\Models\Matiere;
use App\Models\Evaluation;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class ExportController extends Controller
{
    public function matieres(Request $request)
    {
        $request->validate([
            'id_matiere' => 'required|integer|exists:matieres,id_matiere',
        ]);

        $matiere = Matiere::find($request->id_matiere);

        // Récupérer toutes les évaluations de cette matière avec l'étudiant
        $evaluations = Evaluation::where('id_matiere', $request->id_matiere)
            ->where('active', 1)
            ->with('etudiant')
            ->get()
            ->groupBy('id_etudiant'); // grouper par étudiant

        // Construire les lignes
        $rows = [];
        foreach ($evaluations as $idEtudiant => $evals) {
            $etudiant = $evals->first()->etudiant;
            if (!$etudiant) continue;

            $notesMap = $evals->pluck('note', 'type'); // ['CC' => 14, 'Examen' => 16, ...]

            $rows[] = [
                'nom'        => $etudiant->nom . ' ' . $etudiant->prenom,
                'matricule'  => $etudiant->matricule ?? '—',
                'cc'         => $notesMap['CC']          ?? null,
                'examen'     => $notesMap['Examen']      ?? null,
                'rattrapage' => $notesMap['Rattrapage']  ?? null,
            ];
        }

        // Trier par nom
        usort($rows, fn($a, $b) => strcmp($a['nom'], $b['nom']));

        // ── Créer le fichier Excel ──────────────────────────────────────────
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Notes');

        // Ligne 1 : Nom de la matière (fusionnée)
        $sheet->mergeCells('A1:E1');
        $sheet->setCellValue('A1', 'Matière : ' . $matiere->libelle);
        $sheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2B6CB0']],
        ]);
        $sheet->getStyle('A1')->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getRowDimension(1)->setRowHeight(28);

        // Ligne 2 : En-têtes
        $headers = ['Nom & Prénom', 'Matricule', 'CC', 'Examen', 'Rattrapage'];
        foreach ($headers as $col => $label) {
            $cell = chr(65 + $col) . '2';
            $sheet->setCellValue($cell, $label);
        }
        $sheet->getStyle('A2:E2')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4A90D9']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        // Lignes de données
        foreach ($rows as $i => $row) {
            $line = $i + 3;
            $sheet->setCellValue('A' . $line, $row['nom']);
            $sheet->setCellValue('B' . $line, $row['matricule']);
            $sheet->setCellValue('C' . $line, $row['cc']         ?? '');
            $sheet->setCellValue('D' . $line, $row['examen']     ?? '');
            $sheet->setCellValue('E' . $line, $row['rattrapage'] ?? '');

            // Alterner la couleur des lignes
            if ($i % 2 === 0) {
                $sheet->getStyle("A{$line}:E{$line}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EBF4FF']],
                ]);
            }
        }

        // Largeurs des colonnes
        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(16);
        $sheet->getColumnDimension('C')->setWidth(10);
        $sheet->getColumnDimension('D')->setWidth(10);
        $sheet->getColumnDimension('E')->setWidth(14);

        // Centrer les notes
        $lastLine = count($rows) + 2;
        $sheet->getStyle("C3:E{$lastLine}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // ── Stream le fichier ───────────────────────────────────────────────
        $filename = 'notes_' . str_replace(' ', '_', $matiere->libelle) . '_' . now()->format('Ymd') . '.xlsx';

        $writer = new Xlsx($spreadsheet);

        return response()->stream(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'max-age=0',
        ]);
    }

    public function semestres(Request $request)
    {
        $request->validate([
            'id_semestre' => 'required|string', // 'all', '1', '2'
        ]);

        // Récupérer les semestres concernés avec UEs → Matières
        $query = \App\Models\Semestre::with(['ues.matieres' => function($q) {
            $q->where('active', 1);
        }]);

        if ($request->id_semestre !== 'all') {
            $query->where('id_semestre', $request->id_semestre);
        }

        $semestres = $query->get();

        if ($semestres->isEmpty()) {
            return response()->json(['message' => 'Aucun semestre trouvé'], 404);
        }

        // Récupérer tous les étudiants actifs
        $etudiants = \App\Models\Etudiant::where('active', 1)
            ->orderBy('nom')
            ->get();

        // Récupérer toutes les moyennes matières en une seule requête
        $moyennes = \App\Models\MoyenneMatiere::whereIn(
            'id_etudiant', $etudiants->pluck('id_etudiant')
        )->get()->groupBy('id_etudiant'); // ['id_etudiant' => Collection]

        // ── Créer le fichier Excel ──────────────────────────────────────────────
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0); // supprimer la feuille par défaut

        foreach ($semestres as $semestre) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($semestre->libelle);
            $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($sheet));

            // ── Collecter toutes les matières du semestre dans l'ordre UE ──────
            $allMatieres = collect();
            foreach ($semestre->ues as $ue) {
                foreach ($ue->matieres as $matiere) {
                    $allMatieres->push([
                        'ue'      => $ue,
                        'matiere' => $matiere,
                    ]);
                }
            }

            if ($allMatieres->isEmpty()) continue;

            // ── Ligne 1 : Titre du semestre ─────────────────────────────────────
            $totalCols = $allMatieres->count() + 2; // +2 pour Nom et Matricule
            $lastCol   = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols);

            $sheet->mergeCells("A1:{$lastCol}1");
            $sheet->setCellValue('A1', 'Notes par matière — ' . $semestre->libelle);
            $sheet->getStyle('A1')->applyFromArray([
                'font'      => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2B6CB0']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getRowDimension(1)->setRowHeight(30);

            // ── Ligne 2 : Noms des UE (fusionnées sur leurs matières) ───────────
            $col = 3; // colonne C (A=Nom, B=Matricule)
            foreach ($semestre->ues as $ue) {
                $count = $ue->matieres->count();
                if ($count === 0) continue;

                $startCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                $endCol   = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col + $count - 1);

                if ($count > 1) {
                    $sheet->mergeCells("{$startCol}2:{$endCol}2");
                }
                $sheet->setCellValue("{$startCol}2", $ue->libelle);
                $sheet->getStyle("{$startCol}2:{$endCol}2")->applyFromArray([
                    'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2C7A7B']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                $col += $count;
            }

            // ── Ligne 3 : En-têtes fixes + noms des matières ────────────────────
            $sheet->setCellValue('A3', 'Nom & Prénom');
            $sheet->setCellValue('B3', 'Matricule');

            $col = 3;
            foreach ($allMatieres as $item) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                $sheet->setCellValue("{$colLetter}3", $item['matiere']->libelle);
                $col++;
            }

            $sheet->getStyle("A3:{$lastCol}3")->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4A90D9']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getRowDimension(3)->setRowHeight(20);

            // ── Lignes de données : un étudiant par ligne ───────────────────────
            foreach ($etudiants as $i => $etudiant) {
                $line            = $i + 4;
                $etudiantMoyennes = $moyennes[$etudiant->id_etudiant] ?? collect();

                $sheet->setCellValue("A{$line}", $etudiant->nom . ' ' . $etudiant->prenom);
                $sheet->setCellValue("B{$line}", $etudiant->matricule ?? '—');

                $col = 3;
                foreach ($allMatieres as $item) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);

                    $moyenne = $etudiantMoyennes
                        ->firstWhere('id_matiere', $item['matiere']->id_matiere);

                    $sheet->setCellValue(
                        "{$colLetter}{$line}",
                        $moyenne ? round((float) $moyenne->moyenne, 2) : ''
                    );
                    $col++;
                }

                // Alterner couleur de ligne
                if ($i % 2 === 0) {
                    $sheet->getStyle("A{$line}:{$lastCol}{$line}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EBF4FF']],
                    ]);
                }
            }

            // ── Largeurs colonnes ────────────────────────────────────────────────
            $sheet->getColumnDimension('A')->setWidth(28);
            $sheet->getColumnDimension('B')->setWidth(16);
            for ($c = 3; $c <= $totalCols; $c++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                $sheet->getColumnDimension($colLetter)->setWidth(14);
            }

            // Centrer les notes
            $lastDataLine = count($etudiants) + 3;
            $sheet->getStyle("C4:{$lastCol}{$lastDataLine}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // ── Stream ──────────────────────────────────────────────────────────────
        $label    = $request->id_semestre === 'all' ? 'tous_semestres' : 'semestre_' . $request->id_semestre;
        $filename = "notes_{$label}_" . now()->format('Ymd') . '.xlsx';
        $writer   = new Xlsx($spreadsheet);

        return response()->stream(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'max-age=0',
        ]);
    }
}