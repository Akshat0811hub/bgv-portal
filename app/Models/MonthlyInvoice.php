<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonthlyInvoice extends Model
{
    protected $fillable = [
        'client_organization_id', 'billing_month', 'amount_paise',
        'approval_status', 'approved_at', 'approved_by',
    ];

    protected $casts = [
        'billing_month' => 'date',
        'amount_paise'  => 'integer',
        'approved_at'   => 'datetime',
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

        $monthStart = now()->startOfMonth()->toDateString();
        $hasApprovalCol = Schema::hasColumn('monthly_invoices', 'approval_status');

        DB::transaction(function () use ($case, $monthStart, $autoApprove, $hasApprovalCol) {
            $invoice = self::where('client_organization_id', $case->client_organization_id)
                ->whereDate('billing_month', $monthStart)
                ->lockForUpdate()
                ->first();

            if ($invoice) {
                $updates = [
                    'amount_paise' => (int) $invoice->amount_paise + (int) $case->total_price_paise,
                ];
                if ($hasApprovalCol && ! $autoApprove) {
                    $updates['approval_status'] = 'Pending Approval';
                    $updates['approved_at'] = null;
                    $updates['approved_by'] = null;
                }
                $invoice->update($updates);
            } else {
                $attrs = [
                    'client_organization_id' => $case->client_organization_id,
                    'billing_month'          => $monthStart,
                    'amount_paise'           => (int) $case->total_price_paise,
                ];
                if ($hasApprovalCol) {
                    $attrs['approval_status'] = $autoApprove ? 'Approved' : 'Pending Approval';
                    $attrs['approved_at'] = $autoApprove ? now() : null;
                    $attrs['approved_by'] = $autoApprove ? auth()->id() : null;
                }
                self::create($attrs);
            }
        });
    }

    /**
     * Adjust an organization's current month invoice by a signed paise delta
     * when Admin edits case or batch pricing after creation.
     */
    public static function adjustOrgInvoice(?int $orgId, int $deltaPaise): void
    {
        if (! config('features.enterprise_enabled') || ! $orgId || $deltaPaise === 0) {
            return;
        }
        if (! Schema::hasTable('monthly_invoices')) {
            return;
        }

        $monthStart = now()->startOfMonth()->toDateString();
        $hasApprovalCol = Schema::hasColumn('monthly_invoices', 'approval_status');

        DB::transaction(function () use ($orgId, $deltaPaise, $monthStart, $hasApprovalCol) {
            $invoice = self::where('client_organization_id', $orgId)
                ->whereDate('billing_month', $monthStart)
                ->lockForUpdate()
                ->first();

            if ($invoice) {
                $invoice->update([
                    'amount_paise' => max(0, (int) $invoice->amount_paise + $deltaPaise),
                ]);
            } elseif ($deltaPaise > 0) {
                $attrs = [
                    'client_organization_id' => $orgId,
                    'billing_month'          => $monthStart,
                    'amount_paise'           => $deltaPaise,
                ];
                if ($hasApprovalCol) {
                    $attrs['approval_status'] = 'Approved';
                    $attrs['approved_at'] = now();
                    $attrs['approved_by'] = auth()->id();
                }
                self::create($attrs);
            }
        });
    }
}
