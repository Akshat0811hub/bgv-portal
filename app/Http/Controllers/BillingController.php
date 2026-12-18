<?php

namespace App\Http\Controllers;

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
        if (! Schema::hasTable('monthly_invoices') || ! Schema::hasTable('invoice_payments')) {
            Artisan::call('migrate', ['--force' => true]);
        }
    }

    public function index(Request $request)
    {
        // Temporarily disabled per user request — remove abort(500) to re-enable Monthly Billing
        abort(500);

        $admin = $request->user()->isAdmin();
        abort_unless($admin || $request->user()->managesCompany(), 403);
        $this->ensureBillingTables();
        $data = $request->validate(['month' => 'sometimes|required|date_format:Y-m']);
        $month = $data['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('!Y-m', $month);
        $startDate = $start->toDateString();
        $nextDate = $start->copy()->addMonth()->toDateString();

        $companies = ClientOrganization::query()
            ->when(! $admin, fn ($query) => $query->whereKey($request->user()->client_organization_id))
            ->orderBy('name')->get(['id', 'name']);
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

        return view('billing.index', compact('admin', 'month', 'start', 'companies', 'invoices', 'receipts', 'payments'));
    }

    public function invoice(Request $request)
    {
        abort(500);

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
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['company' => 'This company already has an invoice for the selected month.']);
        }

        return redirect()->route('admin.billing.index', ['month' => $data['month']])->with('success', 'Monthly invoice created.');
    }

    public function payment(Request $request, MonthlyInvoice $invoice)
    {
        abort(500);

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
