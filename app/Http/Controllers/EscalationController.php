<?php

namespace App\Http\Controllers;

use App\Models\Cases;
use App\Models\Escalation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class EscalationController extends Controller
{
    private function ensureTable(): void
    {
        abort_unless(config('features.enterprise_enabled'), 404);

        if (! Schema::hasTable('escalations')) {
            Artisan::call('migrate', ['--force' => true]);
        }
    }

    public function clientIndex(Request $request)
    {
        $this->ensureTable();
        $user = $request->user();

        $cases = Cases::forClient($user)
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'case_number', 'candidate_name', 'status']);

        $escalations = Escalation::with('bgvCase:id,case_number,candidate_name')
            ->when(
                $user->managesCompany(),
                fn ($q) => $q->where('client_organization_id', $user->client_organization_id),
                fn ($q) => $q->where('user_id', $user->id)
            )
            ->latest()
            ->limit(30)
            ->get();

        $levels = Escalation::LEVELS;
        $preselectLevel = (int) $request->query('level', 1);
        if (! isset($levels[$preselectLevel])) {
            $preselectLevel = 1;
        }
        $preselectCaseId = $request->query('case_id');

        return view('client.support.index', compact(
            'cases',
            'escalations',
            'levels',
            'preselectLevel',
            'preselectCaseId'
        ));
    }

    public function store(Request $request)
    {
        $this->ensureTable();
        $user = $request->user();

        $data = $request->validate([
            'level'   => 'required|integer|in:1,2,3',
            'case_id' => 'nullable|integer|exists:cases,id',
            'subject' => 'required|string|max:200',
            'message' => 'nullable|string|max:2000',
        ]);

        $caseId = null;
        if (! empty($data['case_id'])) {
            $case = Cases::findOrFail($data['case_id']);
            abort_unless($user->canAccessCase($case), 403);
            $caseId = $case->id;
        }

        $levelMeta = Escalation::LEVELS[(int) $data['level']];

        Escalation::create([
            'client_organization_id' => $user->client_organization_id,
            'user_id'                => $user->id,
            'case_id'                => $caseId,
            'level'                  => (int) $data['level'],
            'contact_name'           => $levelMeta['name'],
            'subject'                => trim($data['subject']),
            'message'                => isset($data['message']) ? trim($data['message']) : null,
            'status'                 => 'Open',
        ]);

        return back()->with('success', "Escalation request sent to {$levelMeta['name']} ({$levelMeta['badge']}). All admins have been notified.");
    }

    public function adminIndex(Request $request)
    {
        $this->ensureTable();

        $query = Escalation::with([
            'clientOrganization:id,name',
            'user:id,name,email',
            'bgvCase:id,case_number,candidate_name,status',
        ])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('level')) {
            $query->where('level', (int) $request->level);
        }

        $escalations = $query->paginate(20)->withQueryString();
        $openCount = Escalation::where('status', 'Open')->count();
        $inProgressCount = Escalation::where('status', 'In Progress')->count();
        $resolvedCount = Escalation::where('status', 'Resolved')->count();

        return view('admin.escalations.index', compact(
            'escalations',
            'openCount',
            'inProgressCount',
            'resolvedCount'
        ));
    }

    public function updateStatus(Request $request, Escalation $escalation)
    {
        $this->ensureTable();

        $data = $request->validate([
            'status' => 'required|in:Open,In Progress,Resolved',
        ]);

        $escalation->update([
            'status'      => $data['status'],
            'resolved_at' => $data['status'] === 'Resolved' ? now() : null,
        ]);

        return back()->with('success', "Escalation #{$escalation->id} marked as {$data['status']}.");
    }
}
