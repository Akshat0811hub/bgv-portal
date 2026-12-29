<?php

namespace App\Http\Controllers;

use App\Models\Cases;
use App\Support\ReportSeverity;

class TrackingController extends Controller
{
    public function show(string $token)
    {
        $case = Cases::with(['checks:id,case_id,check_type,custom_name,status,completed_at', 'clientOrganization:id,name'])
            ->withCount('documents')
            ->where('tracking_token', $token)
            ->firstOrFail();

        $totalChecks = $case->checks->count();
        $completedChecks = $case->checks->whereIn('status', Cases::COMPLETED_CHECK_STATUSES)->count();
        $inProgressChecks = $case->checks->whereIn('status', ['In Progress', 'Insufficiency', 'Amber', 'On Hold'])->count();

        // 4-step visual timeline
        $step1Done = true; // Initiated
        $step2Done = $case->documents_count > 0 || $completedChecks > 0 || $inProgressChecks > 0; // Documents Received
        $step3Done = $completedChecks > 0 || $inProgressChecks > 0 || $case->isCompletedStatus(); // Verification In Progress
        $step4Done = $case->isCompletedStatus(); // Final Report Ready

        $tat = $case->tatInfo();
        $caseMeta = ReportSeverity::forCase($case->status);

        return view('tracking.show', compact(
            'case',
            'totalChecks',
            'completedChecks',
            'step1Done',
            'step2Done',
            'step3Done',
            'step4Done',
            'tat',
            'caseMeta'
        ));
    }
}
