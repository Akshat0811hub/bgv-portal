<?php

namespace App\Support;

use Illuminate\Support\Collection;

class ReportSeverity
{
    public static function forCheck(?string $status): array
    {
        return match ($status) {
            'Clear', 'Completed' => [
                'status_label'   => 'Completed / Approved',
                'severity_label' => 'CLEAR',
                'severity_full'  => 'CLEAR (GREEN)',
                'bg'             => '#dcfce7',
                'border'         => '#86efac',
                'text'           => '#166534',
                'bar_hex'        => '#16a34a',
                'rgb_bg'         => [220, 252, 231],
                'rgb_text'       => [22, 101, 52],
                'bucket'         => 'approved',
            ],
            'Discrepancy Found', 'Failed' => [
                'status_label'   => $status === 'Failed' ? 'Rejected / Failed' : 'Rejected / Discrepant',
                'severity_label' => 'DISCREPANT',
                'severity_full'  => 'DISCREPANT / REJECTED (RED)',
                'bg'             => '#fee2e2',
                'border'         => '#fca5a5',
                'text'           => '#991b1b',
                'bar_hex'        => '#dc2626',
                'rgb_bg'         => [254, 226, 226],
                'rgb_text'       => [153, 27, 27],
                'bucket'         => 'rejected',
            ],
            'Amber' => [
                'status_label'   => 'Attention Required',
                'severity_label' => 'AMBER',
                'severity_full'  => 'AMBER (ATTENTION REQUIRED)',
                'bg'             => '#fef3c7',
                'border'         => '#fcd34d',
                'text'           => '#92400e',
                'bar_hex'        => '#d97706',
                'rgb_bg'         => [254, 243, 199],
                'rgb_text'       => [146, 64, 14],
                'bucket'         => 'amber',
            ],
            'Insufficiency' => [
                'status_label'   => 'Insufficient',
                'severity_label' => 'INSUFFICIENT',
                'severity_full'  => 'INSUFFICIENT (YELLOW)',
                'bg'             => '#fef9c3',
                'border'         => '#fde047',
                'text'           => '#854d0e',
                'bar_hex'        => '#eab308',
                'rgb_bg'         => [254, 249, 195],
                'rgb_text'       => [133, 77, 14],
                'bucket'         => 'insufficient',
            ],
            'On Hold' => [
                'status_label'   => 'On Hold',
                'severity_label' => 'ON HOLD',
                'severity_full'  => 'ON HOLD (ORANGE)',
                'bg'             => '#ffedd5',
                'border'         => '#fdba74',
                'text'           => '#9a3412',
                'bar_hex'        => '#ea580c',
                'rgb_bg'         => [255, 237, 213],
                'rgb_text'       => [154, 52, 18],
                'bucket'         => 'on_hold',
            ],
            'In Progress' => [
                'status_label'   => 'Processing',
                'severity_label' => 'PROCESSING',
                'severity_full'  => 'PROCESSING (IN PROGRESS)',
                'bg'             => '#dbeafe',
                'border'         => '#93c5fd',
                'text'           => '#1e40af',
                'bar_hex'        => '#2563eb',
                'rgb_bg'         => [219, 234, 254],
                'rgb_text'       => [30, 64, 175],
                'bucket'         => 'processing',
            ],
            default => [
                'status_label'   => 'Pending (Not Started)',
                'severity_label' => 'PENDING',
                'severity_full'  => 'PENDING (GREY)',
                'bg'             => '#f1f5f9',
                'border'         => '#cbd5e1',
                'text'           => '#334155',
                'bar_hex'        => '#64748b',
                'rgb_bg'         => [241, 245, 249],
                'rgb_text'       => [51, 65, 85],
                'bucket'         => 'pending',
            ],
        };
    }

    public static function forCase(?string $status): array
    {
        return match ($status) {
            'Completed - Green (Clear)' => [
                'report_status'  => 'Final Consolidated',
                'severity_full'  => 'CLEAR (GREEN)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — ALL CHECKS CLEAR / APPROVED',
                'bg'             => '#dcfce7',
                'border'         => '#16a34a',
                'text'           => '#166534',
            ],
            'Completed - Discrepancy Found' => [
                'report_status'  => 'Final Consolidated',
                'severity_full'  => 'DISCREPANT / REJECTED (RED)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — DISCREPANCY / REJECTION FOUND',
                'bg'             => '#fee2e2',
                'border'         => '#dc2626',
                'text'           => '#991b1b',
            ],
            'Amber' => [
                'report_status'  => 'Interim / Review Required',
                'severity_full'  => 'AMBER (ATTENTION REQUIRED)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — ATTENTION REQUIRED (AMBER)',
                'bg'             => '#fef3c7',
                'border'         => '#d97706',
                'text'           => '#92400e',
            ],
            'Insufficiency' => [
                'report_status'  => 'Pending Clarification',
                'severity_full'  => 'INSUFFICIENT (YELLOW)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — INSUFFICIENCY RAISED',
                'bg'             => '#fef9c3',
                'border'         => '#eab308',
                'text'           => '#854d0e',
            ],
            'On Hold' => [
                'report_status'  => 'On Hold',
                'severity_full'  => 'ON HOLD (ORANGE)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — CASE ON HOLD',
                'bg'             => '#ffedd5',
                'border'         => '#ea580c',
                'text'           => '#9a3412',
            ],
            'In Progress' => [
                'report_status'  => 'Interim / Processing',
                'severity_full'  => 'PROCESSING (IN PROGRESS)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — VERIFICATION IN PROGRESS',
                'bg'             => '#dbeafe',
                'border'         => '#2563eb',
                'text'           => '#1e40af',
            ],
            default => [
                'report_status'  => 'Initiated / Pending',
                'severity_full'  => 'PENDING (NOT COMPLETED)',
                'outcome_title'  => 'OVERALL CASE OUTCOME — VERIFICATION PENDING',
                'bg'             => '#f1f5f9',
                'border'         => '#64748b',
                'text'           => '#334155',
            ],
        };
    }

    public static function summarizeChecks(Collection $checks): array
    {
        $counts = [
            'total'        => $checks->count(),
            'approved'     => 0,
            'rejected'     => 0,
            'amber'        => 0,
            'insufficient' => 0,
            'on_hold'      => 0,
            'processing'   => 0,
            'pending'      => 0,
        ];

        foreach ($checks as $check) {
            $meta = self::forCheck($check->status);
            $counts[$meta['bucket']]++;
        }

        $counts['completed'] = $counts['approved'] + $counts['rejected'] + $counts['amber'];
        $counts['not_completed'] = $counts['total'] - $counts['completed'];

        return $counts;
    }

    public static function logoPath(): ?string
    {
        $path = public_path('images/orbit-verify-logo.png');

        return is_file($path) ? $path : null;
    }

    public static function logoDataUri(): ?string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached ?: null;
        }
        $path = self::logoPath();
        if (! $path) {
            $cached = '';

            return null;
        }
        $bytes = @file_get_contents($path);
        $cached = $bytes ? 'data:image/png;base64,'.base64_encode($bytes) : '';

        return $cached ?: null;
    }
}
