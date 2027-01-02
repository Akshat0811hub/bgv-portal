<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cases;
use App\Models\ClientOrganization;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $counts = Cases::selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $totalAll = $counts->sum();
        $stats = [
            'pending'       => (int) ($counts['Pending'] ?? 0),
            'in_progress'   => (int) ($counts['In Progress'] ?? 0),
            'insufficiency' => (int) ($counts['Insufficiency'] ?? 0),
            'amber'         => (int) ($counts['Amber'] ?? 0),
            'discrepancy'   => (int) (($counts['Completed - Discrepancy Found'] ?? 0) + ($counts['Discrepancy Found'] ?? 0)),
            'green'         => (int) ($counts['Completed - Green (Clear)'] ?? 0),
            'on_hold'       => (int) ($counts['On Hold'] ?? 0),
        ];

        // Filterable case list (search / status / organization).
        $query = Cases::with('clientOrganization')
            ->withCheckProgress()
            ->latest()->orderByDesc('id');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('candidate_name', 'like', "%$s%")
                ->orWhere('case_number', 'like', "%$s%")
                ->orWhere('candidate_email', 'like', "%$s%")
                ->orWhere('candidate_phone', 'like', "%$s%")
                ->orWhereHas('clientOrganization', fn ($o) => $o->where('name', 'like', "%$s%"))
            );
        }
        if ($request->filled('status')) {
            $statuses = $request->status === 'Completed - Discrepancy Found'
                ? ['Discrepancy Found', 'Completed - Discrepancy Found']
                : [$request->status];
            $query->whereIn('status', $statuses);
        }
        if ($request->filled('org')) {
            $query->where('client_organization_id', $request->org);
        }

        $cases = $query->paginate(10)->withQueryString();
        $organizations = ClientOrganization::orderBy('name')->get(['id', 'name']);
        $companyProgress = ClientOrganization::orderBy('name')->withCount([
            'cases',
            'cases as completed_cases_count' => fn ($query) => $query->where('status', 'like', 'Completed%'),
            'caseChecks',
            'caseChecks as completed_checks_count' => fn ($query) => $query->whereIn('case_checks.status', Cases::COMPLETED_CHECK_STATUSES),
        ])->paginate(8, ['id', 'name'], 'company_page')->withQueryString();

        $pendingApprovalInvoices = collect();
        if (config('features.enterprise_enabled') && \Illuminate\Support\Facades\Schema::hasTable('monthly_invoices') && \Illuminate\Support\Facades\Schema::hasColumn('monthly_invoices', 'approval_status')) {
            $pendingApprovalInvoices = \App\Models\MonthlyInvoice::with('clientOrganization:id,name')
                ->where('approval_status', 'Pending Approval')
                ->latest('updated_at')
                ->get();
        }

        $pendingEmailDrafts = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('email_drafts')) {
            $pendingEmailDrafts = \App\Models\EmailDraft::with('mailAccount:id,label')
                ->where('status', 'pending')
                ->orderByDesc('received_at')
                ->limit(5)
                ->get();
        }

        return view('admin.dashboard', compact('stats', 'totalAll', 'cases', 'organizations', 'companyProgress', 'pendingApprovalInvoices', 'pendingEmailDrafts'));
    }
}
