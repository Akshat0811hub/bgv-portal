<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\CaseCheck;
use App\Models\Cases;
use App\Models\MonthlyInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $scope = Cases::forClient($user);
        $checkCounts = CaseCheck::whereIn('case_id', (clone $scope)->select('id'))
            ->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $completedChecks = $checkCounts->only(Cases::COMPLETED_CHECK_STATUSES)->sum();
        $caseCounts = (clone $scope)->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $totalCandidates = $caseCounts->sum();
        $completedCases = $caseCounts->filter(fn ($count, $status) => str_starts_with($status, 'Completed'))->sum();
        $stats = [
            'candidates' => $totalCandidates,
            'completedCases' => $completedCases,
            'pendingCases' => max(0, $totalCandidates - $completedCases),
            'completedChecks' => $completedChecks,
            'remainingChecks' => $checkCounts->sum() - $completedChecks,
            'insufficient' => $caseCounts->get('Insufficiency', 0),
        ];

        $billing = null;
        if ($user->client_organization_id && Schema::hasTable('monthly_invoices') && Schema::hasTable('invoice_payments')) {
            $companyId = $user->client_organization_id;
            $totalBilled = (int) MonthlyInvoice::where('client_organization_id', $companyId)->sum('amount_paise');
            $totalPaid = (int) DB::table('invoice_payments')
                ->join('monthly_invoices', 'invoice_payments.monthly_invoice_id', '=', 'monthly_invoices.id')
                ->where('monthly_invoices.client_organization_id', $companyId)
                ->sum('invoice_payments.amount_paise');
            $billing = [
                'billed' => $totalBilled,
                'paid' => $totalPaid,
                'pending' => max(0, $totalBilled - $totalPaid),
            ];
        }

        $cases = $scope->withCheckProgress()->latest()->orderByDesc('id')->limit(8)->get();

        return view('client.dashboard', compact('cases', 'stats', 'billing'));
    }
}
