<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonthlyInvoice extends Model
{
    protected $fillable = [
        'client_organization_id', 'billing_month', 'amount_paise',
        'approval_status', 'approved_at', 'approved_by', 'is_manual',
    ];

    protected $casts = [
        'billing_month' => 'date',
        'amount_paise'  => 'integer',
        'approved_at'   => 'datetime',
        'is_manual'     => 'boolean',
    ];

    public function clientOrganization()
    {
        return $this->belongsTo(ClientOrganization::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === 'Pending Approval';
    }

    /**
     * Automatically add a newly created case's total (Pack + Add-on + 18% GST)
     * to the company's current monthly invoice. Client-created cases mark the
     * invoice as "Pending Approval" so Admin gets notified to review & approve.
     */
    public static function recordCaseBill(Cases $case, bool $autoApprove = false): void
    {
        if (! config('features.enterprise_enabled')) {
            return;
        }
        if (! $case->client_organization_id || (int) $case->total_price_paise <= 0) {
            return;
        }
        if (! Schema::hasTable('monthly_invoices')) {
            return;
        }

        self::syncOrgInvoiceFromCases((int) $case->client_organization_id, null, $autoApprove);
    }

    /**
     * Recalculate an organization's invoice amount directly from its active
     * (non-deleted) cases in that month so History price edits, single case
     * edits, and case/batch deletions always stay 100% in sync.
     */
    public static function syncOrgInvoiceFromCases(?int $orgId, ?string $monthYm = null, ?bool $autoApprove = null): void
    {
        if (! config('features.enterprise_enabled') || ! $orgId) {
            return;
        }
        if (! Schema::hasTable('monthly_invoices')) {
            return;
        }

        $start = $monthYm
            ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $monthYm)
            : now()->startOfMonth();
        $startDate = $start->toDateString();
        $nextDate = $start->copy()->addMonth()->toDateString();

        $hasApprovalCol = Schema::hasColumn('monthly_invoices', 'approval_status');
        $hasManualCol = Schema::hasColumn('monthly_invoices', 'is_manual');

        $activeTotalPaise = (int) Cases::where('client_organization_id', $orgId)
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $nextDate)
            ->sum('total_price_paise');

        DB::transaction(function () use ($orgId, $activeTotalPaise, $startDate, $nextDate, $hasApprovalCol, $hasManualCol, $autoApprove) {
            $invoice = self::where('client_organization_id', $orgId)
                ->where('billing_month', '>=', $startDate)
                ->where('billing_month', '<', $nextDate)
                ->lockForUpdate()
                ->first();

            if ($invoice) {
                $updates = [
                    'amount_paise' => max(0, $activeTotalPaise),
                ];
                if ($hasManualCol) {
                    $updates['is_manual'] = false;
                }
                if ($hasApprovalCol && $autoApprove === false) {
                    $updates['approval_status'] = 'Pending Approval';
                    $updates['approved_at'] = null;
                    $updates['approved_by'] = null;
                }
                $invoice->update($updates);
            } elseif ($activeTotalPaise > 0) {
                $attrs = [
                    'client_organization_id' => $orgId,
                    'billing_month'          => $startDate,
                    'amount_paise'           => $activeTotalPaise,
                ];
                if ($hasManualCol) {
                    $attrs['is_manual'] = false;
                }
                if ($hasApprovalCol) {
                    $isApproved = $autoApprove !== false;
                    $attrs['approval_status'] = $isApproved ? 'Approved' : 'Pending Approval';
                    $attrs['approved_at'] = $isApproved ? now() : null;
                    $attrs['approved_by'] = $isApproved ? auth()->id() : null;
                }
                self::create($attrs);
            }
        });
    }

    /**
     * Backwards-compatible wrapper that syncs the org invoice from active cases.
     */
    public static function adjustOrgInvoice(?int $orgId, int $deltaPaise): void
    {
        self::syncOrgInvoiceFromCases($orgId);
    }
}
