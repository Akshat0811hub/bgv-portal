<?php

namespace App\Http\Controllers;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\MonthlyInvoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    private const AMOUNT_RULES = ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'min:0.01'];

    private function ensureBillingTables(): void
    {
        abort_unless(config('features.enterprise_enabled'), 404);

        if (
            ! Schema::hasTable('monthly_invoices') ||
            ! Schema::hasTable('invoice_payments') ||
            ! Schema::hasColumn('client_organizations', 'package_price_paise') ||
            ! Schema::hasColumn('monthly_invoices', 'approval_status')
        ) {
            Artisan::call('migrate', ['--force' => true]);
        }
        if (Schema::hasTable('monthly_invoices') && ! Schema::hasColumn('monthly_invoices', 'is_manual')) {
            Schema::table('monthly_invoices', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->boolean('is_manual')->default(false);
            });
        }
    }

    public function index(Request $request)
    {
        $admin = $request->user()->isAdmin();
        $canViewClientBilling = $request->user()->is_verified && $request->user()->isClient() && $request->user()->client_organization_id !== null;
        abort_unless($admin || $canViewClientBilling, 403);
        $this->ensureBillingTables();

        $data = $request->validate(['month' => 'sometimes|required|date_format:Y-m']);
        $month = $data['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('!Y-m', $month);
        $startDate = $start->toDateString();
        $nextDate = $start->copy()->addMonth()->toDateString();

        $companies = ClientOrganization::query()
            ->when(! $admin, fn ($query) => $query->whereKey($request->user()->client_organization_id))
            ->orderBy('name')
            ->get(['id', 'name', 'package_name', 'package_price_paise', 'package_checks']);

        $invoices = MonthlyInvoice::whereIn('client_organization_id', $companies->modelKeys())
            ->where('billing_month', '>=', $startDate)->where('billing_month', '<', $nextDate)
            ->withSum('payments as paid_paise', 'amount_paise')->get()->keyBy('client_organization_id');

        $paymentQuery = DB::table('invoice_payments')
            ->join('monthly_invoices', 'invoice_payments.monthly_invoice_id', '=', 'monthly_invoices.id')
            ->whereIn('monthly_invoices.client_organization_id', $companies->modelKeys())
            ->where('invoice_payments.received_on', '>=', $startDate)
            ->where('invoice_payments.received_on', '<', $nextDate);

        $receipts = (clone $paymentQuery)
            ->groupBy('monthly_invoices.client_organization_id')
            ->selectRaw('monthly_invoices.client_organization_id, SUM(invoice_payments.amount_paise) AS received')
            ->pluck('received', 'client_organization_id');

        $payments = $paymentQuery->join('client_organizations', 'client_organizations.id', '=', 'monthly_invoices.client_organization_id')
            ->orderByDesc('invoice_payments.received_on')->orderByDesc('invoice_payments.id')
            ->paginate(15, ['client_organizations.name', 'monthly_invoices.billing_month', 'invoice_payments.received_on', 'invoice_payments.amount_paise'])
            ->withQueryString();

        // Monthly Package vs Additional Checks + 18% GST accrual per company
        $caseAccruals = Cases::query()
            ->whereIn('client_organization_id', $companies->modelKeys())
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $nextDate)
            ->groupBy('client_organization_id')
            ->selectRaw('client_organization_id, COUNT(*) AS case_count, SUM(package_price_paise) AS pack_paise, SUM(additional_price_paise) AS addon_paise, SUM(gst_paise) AS gst_paise, SUM(total_price_paise) AS total_paise')
            ->get()
            ->keyBy('client_organization_id');

        // Auto-reconcile any non-manual invoice whose stored amount doesn't match active cases (e.g. after deletes or History edits)
        $reconciledAny = false;
        foreach ($companies as $co) {
            $inv = $invoices->get($co->id);
            $accrualTotal = (int) ($caseAccruals->get($co->id)->total_paise ?? 0);
            if ($inv && ! $inv->is_manual && $accrualTotal >= 0 && (int) $inv->amount_paise !== $accrualTotal) {
                $alreadyPaid = (int) ($inv->paid_paise ?? 0);
                $syncedAmount = max($alreadyPaid, $accrualTotal);
                if ((int) $inv->amount_paise !== $syncedAmount) {
                    $inv->update(['amount_paise' => $syncedAmount]);
                    $reconciledAny = true;
                }
            } elseif (! $inv && $accrualTotal > 0) {
                MonthlyInvoice::syncOrgInvoiceFromCases((int) $co->id, $month, true);
                $reconciledAny = true;
            }
        }
        if ($reconciledAny) {
            $invoices = MonthlyInvoice::whereIn('client_organization_id', $companies->modelKeys())
                ->where('billing_month', '>=', $startDate)->where('billing_month', '<', $nextDate)
                ->withSum('payments as paid_paise', 'amount_paise')->get()->keyBy('client_organization_id');
        }

        $allChecks = $admin ? Check::where('active', true)->orderBy('id')->get() : collect();
        $monthlyCases = Cases::query()
            ->whereIn('client_organization_id', $companies->modelKeys())
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $nextDate)
            ->with('clientOrganization:id,name')
            ->latest()
            ->limit(50)
            ->get(['id', 'case_number', 'candidate_name', 'client_organization_id', 'status', 'package_price_paise', 'additional_price_paise', 'gst_paise', 'total_price_paise', 'created_at']);

        return view('billing.index', compact(
            'admin',
            'month',
            'start',
            'companies',
            'invoices',
            'receipts',
            'payments',
            'caseAccruals',
            'allChecks',
            'monthlyCases'
        ));
    }

    public function invoice(Request $request)
    {
        $this->ensureBillingTables();
        $data = $request->validate([
            'company' => 'required|integer|exists:client_organizations,id',
            'month' => 'required|date_format:Y-m',
            'amount' => self::AMOUNT_RULES,
        ]);

        try {
            MonthlyInvoice::create([
                'client_organization_id' => $data['company'],
                'billing_month' => $data['month'].'-01',
                'amount_paise' => $this->paise($data['amount']),
                'approval_status' => 'Approved',
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
                'is_manual' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['company' => 'This company already has an invoice for the selected month.']);
        }

        return redirect()->route('admin.billing.index', ['month' => $data['month']])->with('success', 'Monthly invoice created and approved.');
    }

    public function approve(Request $request, MonthlyInvoice $invoice)
    {
        $this->ensureBillingTables();
        $invoice->update([
            'approval_status' => 'Approved',
            'approved_at'     => now(),
            'approved_by'     => $request->user()->id,
        ]);

        return redirect()->route('admin.billing.index', ['month' => $invoice->billing_month->format('Y-m')])
            ->with('success', 'Monthly bill approved successfully.');
    }

    public function updateInvoice(Request $request, MonthlyInvoice $invoice)
    {
        $this->ensureBillingTables();
        $data = $request->validate([
            'amount' => self::AMOUNT_RULES,
        ]);

        $newAmount = $this->paise($data['amount']);
        $alreadyPaid = (int) $invoice->payments()->sum('amount_paise');
        if ($newAmount < $alreadyPaid) {
            throw ValidationException::withMessages(['amount' => 'Invoice amount cannot be less than the amount already paid.']);
        }

        $invoice->update(['amount_paise' => $newAmount, 'is_manual' => true]);

        return redirect()->route('admin.billing.index', ['month' => $invoice->billing_month->format('Y-m')])
            ->with('success', 'Monthly invoice updated.');
    }

    public function updatePackage(Request $request, ClientOrganization $organization)
    {
        $this->ensureBillingTables();
        $validSlugs = Check::where('active', true)->pluck('slug')->toArray();

        $data = $request->validate([
            'package_name'   => 'nullable|string|max:120',
            'package_price'  => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/', 'numeric', 'min:0'],
            'package_checks' => 'nullable|array',
            'package_checks.*' => ['string', 'in:'.implode(',', $validSlugs)],
        ]);

        $organization->update([
            'package_name'        => trim((string) ($data['package_name'] ?? '')) ?: 'Contracted Package',
            'package_price_paise' => $this->paise((string) $data['package_price']),
            'package_checks'      => array_values($data['package_checks'] ?? []),
        ]);

        return back()->with('success', "Contracted package updated for {$organization->name}.");
    }

    public function payment(Request $request, MonthlyInvoice $invoice)
    {
        $this->ensureBillingTables();
        $data = $request->validate([
            'amount' => self::AMOUNT_RULES,
            'received_on' => 'required|date_format:Y-m-d|before_or_equal:today',
            'request_id' => 'required|uuid',
        ]);
        $amount = $this->paise($data['amount']);

        DB::transaction(function () use ($request, $invoice, $data, $amount) {
            // Acquire a write lock before reading the balance on either MySQL or SQLite.
            DB::table('monthly_invoices')->where('id', $invoice->id)->update(['updated_at' => now()]);
            $payments = $invoice->payments();
            if ((clone $payments)->where('request_id', $data['request_id'])->exists()) {
                return;
            }
            $invoice->refresh();
            if ($amount > $invoice->amount_paise - $payments->sum('amount_paise')) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the outstanding balance.']);
            }

            $payments->create([
                'recorded_by' => $request->user()->id,
                'request_id' => $data['request_id'],
                'received_on' => $data['received_on'],
                'amount_paise' => $amount,
            ]);
        }, attempts: 5);

        return redirect()->route('admin.billing.index', ['month' => $invoice->billing_month->format('Y-m')])
            ->with('success', 'Payment recorded.');
    }

    private function paise(string $amount): int
    {
        [$rupees, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $rupees * 100 + (int) str_pad($fraction, 2, '0');
    }
}
