<?php

namespace App\Services;

use App\Support\ReportSeverity;
use setasign\Fpdi\Fpdi;

class CaseReportPdf extends Fpdi
{
    public function __construct(private string $caseNumber)
    {
        parent::__construct();
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle('Background Verification Report - '.$caseNumber);
        $this->SetAuthor('Orbit Verify');
    }

    public function Footer(): void
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(
            0,
            4,
            'CONFIDENTIAL - Orbit Verify (Orbitouch Outsourcing Pvt. Ltd.) | '.$this->caseNumber.' | Page '.$this->PageNo().'/{nb}',
            0,
            0,
            'C'
        );
    }

    /**
     * Draw the reference-template Verification Photo / Documentary Snapshot frame
     * and return the inner content box coordinates ['x', 'y', 'w', 'h'] in mm.
     */
    public function evidenceHeader(array $evidence, int $page, int $count): array
    {
        $margin = 11.0;
        $pageW = $this->GetPageWidth();
        $pageH = $this->GetPageHeight();
        $usableW = $pageW - ($margin * 2);

        $checkNum = $evidence['check_number'] ?? null;
        $checkPrefix = $checkNum ? 'CHECK '.str_pad((string) $checkNum, 2, '0', STR_PAD_LEFT) : 'DOCUMENT';
        $checkTitle = $evidence['check'] ?? 'Supporting Evidence';
        $candidate = $evidence['candidate'] ?? '';
        $client = $evidence['client'] ?? '';
        $severity = ReportSeverity::forCheck($evidence['status'] ?? null);

        // 1. Running Header Box (2 columns, bordered)
        $y = 9.0;
        $rhH = 12.0;
        $leftW = $usableW * 0.56;
        $rightW = $usableW - $leftW;

        $this->SetDrawColor(203, 213, 225);
        $this->SetFillColor(255, 255, 255);
        $this->Rect($margin, $y, $leftW, $rhH);
        $this->Rect($margin + $leftW, $y, $rightW, $rhH);

        $logoOffset = 2.5;
        $logoPath = ReportSeverity::logoPath();
        if ($logoPath) {
            $this->Image($logoPath, $margin + 1.8, $y + 1.5, 13.8, 9.0, 'PNG');
            $logoOffset = 17.5;
        }

        $this->SetXY($margin + $logoOffset, $y + 1.8);
        $this->SetFont('Helvetica', 'B', 7.5);
        $this->SetTextColor(15, 32, 68);
        $this->Cell($leftW - $logoOffset - 2, 3.8, $this->label('ORBIT VERIFY - BACKGROUND VERIFICATION REPORT', $leftW - $logoOffset - 2));

        $this->SetXY($margin + $logoOffset, $y + 6.0);
        $this->SetFont('Helvetica', 'B', 7.2);
        $this->SetTextColor(51, 65, 85);
        $subLeft = ($checkNum ? 'Check '.str_pad((string) $checkNum, 2, '0', STR_PAD_LEFT).' - ' : '').'Verification Snapshot ('.$checkTitle.')';
        $this->Cell($leftW - $logoOffset - 2, 3.8, $this->label($subLeft, $leftW - $logoOffset - 2));

        $this->SetXY($margin + $leftW + 2.5, $y + 1.8);
        $this->SetFont('Helvetica', '', 7.2);
        $this->SetTextColor(51, 65, 85);
        $this->Cell($rightW - 5, 3.8, $this->label('Candidate: '.$candidate, $rightW - 5), 0, 0, 'R');

        $this->SetXY($margin + $leftW + 2.5, $y + 6.0);
        $refLine = 'Case Ref: '.$this->caseNumber.($client !== '' ? ' | Client: '.$client : '');
        $this->Cell($rightW - 5, 3.8, $this->label($refLine, $rightW - 5), 0, 0, 'R');

        // 2. Dark Navy Section Bar
        $y += $rhH + 3.0;
        $barH = 8.0;
        $this->SetFillColor(15, 32, 68);
        $this->Rect($margin, $y, $usableW, $barH, 'F');

        $this->SetXY($margin + 3, $y + 1.8);
        $this->SetFont('Helvetica', 'B', 8.5);
        $this->SetTextColor(255, 255, 255);
        $navyLeft = strtoupper($checkPrefix.' SNAPSHOT - '.$checkTitle);
        $this->Cell($usableW * 0.75, 4.5, $this->label($navyLeft, $usableW * 0.75));

        $this->SetXY($margin + $usableW * 0.75, $y + 1.8);
        $this->SetFont('Helvetica', 'B', 8);
        $this->SetTextColor(153, 246, 228);
        $proofBadge = $checkNum ? 'Check '.str_pad((string) $checkNum, 2, '0', STR_PAD_LEFT).' Proof' : 'Supporting Proof';
        $this->Cell($usableW * 0.25 - 3, 4.5, $this->label($proofBadge, $usableW * 0.25 - 3), 0, 0, 'R');

        // 3. Snapshot Zone Header Bar
        $y += $barH + 2.5;
        $zoneHeadH = 6.5;
        $this->SetFillColor(226, 232, 240);
        $this->SetDrawColor(148, 163, 184);
        $this->Rect($margin, $y, $usableW, $zoneHeadH, 'DF');

        $this->SetXY($margin, $y + 1.2);
        $this->SetFont('Helvetica', 'B', 7.5);
        $this->SetTextColor(15, 32, 68);
        $this->Cell($usableW, 4, 'VERIFICATION PHOTO / DOCUMENTARY SNAPSHOT ZONE', 0, 0, 'C');

        // 4. Snapshot Zone Frame (fills page down to bottom Source + Severity Bar)
        $frameTop = $y + $zoneHeadH;
        $bottomBarH = 9.0;
        $bottomBarY = $pageH - 13.0 - $bottomBarH;
        $frameH = $bottomBarY - $frameTop - 2.5;

        $this->SetDrawColor(148, 163, 184);
        $this->SetFillColor(255, 255, 255);
        $this->Rect($margin, $frameTop, $usableW, $frameH, 'DF');

        // 5. Bottom Source & Severity Bar
        $sevW = 34.0;
        $srcW = $usableW - $sevW;

        $this->SetFillColor(248, 250, 252);
        $this->SetDrawColor(148, 163, 184);
        $this->Rect($margin, $bottomBarY, $srcW, $bottomBarH, 'DF');

        $this->SetXY($margin + 2.5, $bottomBarY + 1.0);
        $this->SetFont('Helvetica', 'B', 7.5);
        $this->SetTextColor(15, 32, 68);
        $this->Cell($srcW - 5, 3.5, $this->label('Source: '.$evidence['name'], $srcW - 5));

        $this->SetXY($margin + 2.5, $bottomBarY + 4.8);
        $this->SetFont('Helvetica', '', 7.0);
        $this->SetTextColor(100, 116, 139);
        $metaLine = 'Uploaded by '.$evidence['uploader'].' | Supporting evidence | Document page '.$page.' of '.$count;
        $this->Cell($srcW - 5, 3.5, $this->label($metaLine, $srcW - 5));

        [$bgR, $bgG, $bgB] = $severity['rgb_bg'];
        [$txR, $txG, $txB] = $severity['rgb_text'];
        $this->SetFillColor($bgR, $bgG, $bgB);
        $this->SetDrawColor(148, 163, 184);
        $this->Rect($margin + $srcW, $bottomBarY, $sevW, $bottomBarH, 'DF');

        $this->SetXY($margin + $srcW, $bottomBarY + 2.3);
        $this->SetFont('Helvetica', 'B', 8.0);
        $this->SetTextColor($txR, $txG, $txB);
        $this->Cell($sevW, 4.5, $this->label($severity['severity_label'], $sevW - 2), 0, 0, 'C');

        $pad = 2.0;

        return [
            'x' => $margin + $pad,
            'y' => $frameTop + $pad,
            'w' => $usableW - ($pad * 2),
            'h' => $frameH - ($pad * 2),
        ];
    }

    private function label(string $text, float $width): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]/', ' ', $text);
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: 'Document';
        if ($this->GetStringWidth($text) <= $width) {
            return $text;
        }
        while ($text !== '' && $this->GetStringWidth($text.'...') > $width) {
            $text = substr($text, 0, -1);
        }

        return $text.'...';
    }
}
