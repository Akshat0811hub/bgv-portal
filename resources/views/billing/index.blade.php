<x-layouts.app title="Monthly Billing">
    @php
        $rupees = fn ($paise) => '₹'.number_format(((int) $paise) / 100, 2);
        $billed = (int) $invoices->sum('amount_paise');
        $outstanding = $billed - (int) $invoices->sum('paid_paise');
    @endphp
    <section class="dashboard-hero">
        <div>
            <h1>Monthly billing</h1>
            <p>{{ $start->format('F Y') }} @unless($admin) · {{ $companies->first()?->name }} @endunless</p>
        </div>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <label for="billing-month" class="sr-only">Billing month</label>
            <input id="billing-month" name="month" type="month" class="form-input" value="{{ $month }}" required>
            <button class="btn-outline">View month</button>
        </form>
    </section>

    @if($errors->any())
        <div class="alert-error mb-4" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="dashboard-metrics dashboard-metrics-three">
        @foreach([
            ['Billed for '.$start->format('F'), $billed, 'slate'],
            [$admin ? 'Balance on these invoices' : 'Your balance due', $outstanding, 'amber'],
            [($admin ? 'Received in ' : 'Payments made in ').$start->format('F'), $receipts->sum(), 'teal'],
        ] as [$label, $amount, $tone])
            <div class="card dashboard-metric" data-tone="{{ $tone }}">
                <span>{{ $label }}</span>
                <strong>{{ $rupees($amount) }}</strong>
            </div>
        @endforeach
    </div>

    @if($admin)
        <details class="card p-5 mb-6" @if($errors->has('company')) open @endif>
            <summary class="font-semibold cursor-pointer text-[#0f2044]">Create monthly invoice</summary>
            <form method="POST" action="{{ route('admin.billing.invoice') }}" class="flex flex-wrap items-end gap-3 mt-4">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <label class="flex-1 min-w-40">Company
                    <select class="form-input" name="company" required>
                        <option value="">Select company</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @disabled($invoices->has($company->id)) @selected((string) old('company') === (string) $company->id)>{{ $company->name }}{{ $invoices->has($company->id) ? ' (invoiced)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Invoice amount (₹)<input class="form-input" name="amount" type="number" min="0.01" max="999999999.99" step="0.01" required></label>
                <button class="btn-primary">Create invoice</button>
            </form>
        </details>
    @endif

    <section class="card">
        <div class="card-header"><h2 class="font-semibold text-[#0f2044]">{{ $admin ? 'Company balances' : 'Your monthly invoice' }}</h2></div>
        <div class="table-wrap border-0 rounded-t-none billing-table">
            <table class="data-table">
                <thead><tr><th>Company</th><th>Invoice</th><th>Paid on invoice</th><th>Balance due</th><th>Received this month</th>@if($admin)<th>Record payment</th>@endif</tr></thead>
                <tbody>
                    @forelse($companies as $company)
                        @php
                            $invoice = $invoices->get($company->id);
                            $paid = $invoice ? (int) ($invoice->paid_paise ?? 0) : 0;
                            $balance = $invoice ? (int) $invoice->amount_paise - $paid : 0;
                        @endphp
                        <tr>
                            <td class="font-semibold">{{ $company->name }}</td>
                            <td data-label="Invoice">{{ $invoice ? $rupees($invoice->amount_paise) : 'No invoice yet' }}</td>
                            <td data-label="Paid on invoice">{{ $invoice ? $rupees($paid) : '—' }}</td>
                            <td data-label="Balance due" class="font-semibold">{{ $invoice ? $rupees($balance) : '—' }}</td>
                            <td data-label="Received this month">{{ $rupees($receipts->get($company->id, 0)) }}</td>
                            @if($admin)
                                <td>
                                    @if($balance > 0)
                                        <details>
                                            <summary class="cursor-pointer text-teal-700 font-semibold">Add payment</summary>
                                            <form method="POST" action="{{ route('admin.billing.payment', $invoice) }}" class="mt-2 grid gap-2 min-w-40">
                                                @csrf
                                                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                <label>Amount (₹)<input class="form-input" name="amount" type="number" min="0.01" max="{{ number_format($balance / 100, 2, '.', '') }}" step="0.01" required></label>
                                                <label>Received on<input class="form-input" name="received_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
                                                <button class="btn-primary btn-sm">Save payment</button>
                                            </form>
                                        </details>
                                    @else
                                        <span class="text-slate-500">{{ $invoice ? 'Paid in full' : '—' }}</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $admin ? 6 : 5 }}" class="text-center">No companies to display.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if($payments->isNotEmpty())
        <section class="card mt-5">
            <div class="card-header"><h2 class="font-semibold text-[#0f2044]">Payment history · {{ $start->format('F Y') }}</h2></div>
            <div class="table-wrap border-0 rounded-t-none billing-table">
                <table class="data-table">
                    <thead><tr><th>Company</th><th>Received on</th><th>Invoice month</th><th>Amount</th></tr></thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td class="font-semibold">{{ $payment->name }}</td>
                                <td data-label="Received on">{{ \Illuminate\Support\Carbon::parse($payment->received_on)->format('d M Y') }}</td>
                                <td data-label="Invoice month">{{ \Illuminate\Support\Carbon::parse($payment->billing_month)->format('M Y') }}</td>
                                <td data-label="Amount">{{ $rupees($payment->amount_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($payments->hasPages())
                <div class="p-4">{{ $payments->links() }}</div>
            @endif
        </section>
    @endif
</x-layouts.app>
