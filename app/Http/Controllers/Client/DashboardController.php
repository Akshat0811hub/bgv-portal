<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\CaseCheck;
use App\Models\Cases;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $scope = Cases::forClient($request->user());
        $checkCounts = CaseCheck::whereIn('case_id', (clone $scope)->select('id'))
            ->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $completedChecks = $checkCounts->only(Cases::COMPLETED_CHECK_STATUSES)->sum();
        $caseCounts = (clone $scope)->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $stats = [
            'candidates' => $caseCounts->sum(),
            'completedCases' => $caseCounts->filter(fn ($count, $status) => str_starts_with($status, 'Completed'))->sum(),
            'completedChecks' => $completedChecks,
            'remainingChecks' => $checkCounts->sum() - $completedChecks,
            'insufficient' => $caseCounts->get('Insufficiency', 0),
        ];
        $cases = $scope->withCheckProgress()->latest()->orderByDesc('id')->limit(8)->get();

        return view('client.dashboard', compact('cases', 'stats'));
    }
}
