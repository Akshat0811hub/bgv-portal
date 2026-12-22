<x-layouts.app title="Monthly Billing">
    @php
        $rupees = fn ($paise) => '₹'.number_format(((int) $paise) / 100, 2);
        $billed = (int) $invoices->sum('amount_paise');
        $outstanding = $billed - (int) $invoices->sum('paid_paise');
    @endphp
    <section class="dashboard-hero">
        <div>
            <h1>Monthly billing</h1>
            <p>{{ $start->format('F Y') }} @unless($admin) · {{ $companies->first()?->name }} · Consolidated GST Billing (Net 15 Days) @endunless</p>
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
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
            {{-- Create Monthly Invoice --}}
            <details class="card p-5" @if($errors->has('company') || $errors->has('amount')) open @endif>
                <summary class="font-semibold cursor-pointer text-[#0f2044]">Create monthly invoice</summary>
                <form method="POST" action="{{ route('admin.billing.invoice') }}" class="flex flex-wrap items-end gap-3 mt-4">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <label class="flex-1 min-w-40 text-xs font-semibold text-slate-600">Company
                        <select class="form-input mt-1" name="company" required>
                            <option value="">Select company</option>
                            @foreach($companies as $company)
                                <option value="{{ $company->id }}" @disabled($invoices->has($company->id)) @selected((string) old('company') === (string) $company->id)>{{ $company->name }}{{ $invoices->has($company->id) ? ' (invoiced)' : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-slate-600">Invoice amount (₹ incl. GST)
                        <input class="form-input mt-1" name="amount" type="number" min="0.01" max="999999999.99" step="0.01" required>
                    </label>
                    <button class="btn-primary">Create invoice</button>
                </form>
            </details>

            {{-- Configure Company Contracted Package --}}
            <details class="card p-5">
                <summary class="font-semibold cursor-pointer text-[#0f2044]">Configure company contracted package (Pack vs Additional Checks)</summary>
                <div class="mt-4 space-y-4">
                    @foreach($companies as $company)
                        <form method="POST" action="{{ route('admin.billing.package.update', $company) }}" class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3">
                            @csrf @method('PUT')
                            <div class="font-bold text-sm text-[#0f2044]">{{ $company->name }}</div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <label class="text-xs font-semibold text-slate-600">Package Name
                                    <input type="text" name="package_name" value="{{ $company->package_name ?: 'Contracted Package' }}" class="form-input mt-1 !text-xs">
                                </label>
                                <label class="text-xs font-semibold text-slate-600">Package Base Price (₹ excl. 18% GST)
                                    <input type="number" name="package_price" step="0.01" min="0" value="{{ number_format(((int) $company->package_price_paise) / 100, 2, '.', '') }}" class="form-input mt-1 !text-xs" required>
                                </label>
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-slate-600 mb-1.5">Included Checks in Contracted Package (any other check selected by client will show as Additional):</div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 max-h-36 overflow-y-auto p-2 bg-white rounded-lg border border-slate-200">
                                    @php $pkgSlugs = is_array($company->package_checks) ? $company->package_checks : []; @endphp
                                    @foreach($allChecks as $chk)
                                        <label class="flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="package_checks[]" value="{{ $chk->slug }}" @checked(in_array($chk->slug, $pkgSlugs, true)) class="rounded text-[#0d9488]">
                                            <span class="truncate">{{ $chk->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <button type="submit" class="btn-teal btn-sm">Save Package for {{ $company->name }}</button>
                        </form>
                    @endforeach
                </div>
            </details>
        </div>
    @endif

    <section class="card">
        <div class="card-header">
            <h2 class="font-semibold text-[#0f2044]">{{ $admin ? 'Company balances & package accruals' : 'Your monthly invoice' }}</h2>
            @unless($admin)
                <span class="text-xs text-slate-500">Managed by Orbit Verify Billing Team · GSTIN: 07AACCO9381R1ZJ</span>
            @endunless
        </div>
        <div class="table-wrap border-0 rounded-t-none billing-table">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Company</th>
                        @if($admin)<th>Cases Accrual (Pack + Add-on + 18% GST)</th>@endif
                        <th>Invoice</th>
                        <th>Paid on invoice</th>
                        <th>Balance due</th>
                        <th>Received this month</th>
                        @if($admin)<th>Manage / Record payment</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($companies as $company)
                        @php
                            $invoice = $invoices->get($company->id);
                            $paid = $invoice ? (int) ($invoice->paid_paise ?? 0) : 0;
                            $balance = $invoice ? (int) $invoice->amount_paise - $paid : 0;
                            $accrual = $caseAccruals->get($company->id);
                        @endphp
                        <tr>
                            <td>
                                <div class="font-semibold text-[#0f2044]">{{ $company->name }}</div>
                                @if((int) $company->package_price_paise > 0)
                                    <div class="text-[11px] text-emerald-700 font-medium">{{ $company->package_name ?: 'Contracted Pack' }}: ₹{{ number_format($company->package_price_paise / 100, 0) }} + GST</div>
                                @endif
                            </td>
                            @if($admin)
                                <td class="text-xs">
                                    @if($accrual && (int) $accrual->total_paise > 0)
                                        <div class="font-semibold text-[#0f2044]">{{ $accrual->case_count }} {{ Str::plural('case', $accrual->case_count) }} · {{ $rupees($accrual->total_paise) }}</div>
                                        <div class="text-[11px] text-slate-500">
                                            Pack: {{ $rupees($accrual->pack_paise) }} · Add-on: {{ $rupees($accrual->addon_paise) }} · GST: {{ $rupees($accrual->gst_paise) }}
                                        </div>
                                    @else
                                        <span class="text-slate-400">No billable cases this month</span>
                                    @endif
                                </td>
                            @endif
                            <td data-label="Invoice">
                                @if($invoice)
                                    <div class="font-semibold">{{ $rupees($invoice->amount_paise) }}</div>
                                    @if($invoice->isPendingApproval())
                                        <span style="display:inline-block; margin-top:3px; padding:2px 8px; border-radius:9999px; background:#fef3c7; color:#92400e; border:1px solid #fcd34d; font-size:10px; font-weight:700;">Pending Admin Approval</span>
                                    @else
                                        <span style="display:inline-block; margin-top:3px; padding:2px 8px; border-radius:9999px; background:#dcfce7; color:#166534; border:1px solid #86efac; font-size:10px; font-weight:700;">Approved ✓</span>
                                    @endif
                                @else
                                    No invoice yet
                                @endif
                            </td>
                            <td data-label="Paid on invoice">{{ $invoice ? $rupees($paid) : '—' }}</td>
                            <td data-label="Balance due" class="font-semibold">{{ $invoice ? $rupees($balance) : '—' }}</td>
                            <td data-label="Received this month">{{ $rupees($receipts->get($company->id, 0)) }}</td>
                            @if($admin)
                                <td class="space-y-2">
                                    @if($invoice)
                                        @if($invoice->isPendingApproval())
                                            <form method="POST" action="{{ route('admin.billing.approve', $invoice) }}">
                                                @csrf
                                                <button type="submit" style="background:#0d9488; color:#ffffff; border:none; border-radius:8px; padding:5px 10px; font-size:11px; font-weight:700; cursor:pointer;">
                                                    Approve Bill ✓
                                                </button>
                                            </form>
                                        @endif
                                        @if($balance > 0)
                                            <details>
                                                <summary class="cursor-pointer text-teal-700 font-semibold text-xs">Add payment</summary>
                                                <form method="POST" action="{{ route('admin.billing.payment', $invoice) }}" class="mt-2 grid gap-2 min-w-40">
                                                    @csrf
                                                    <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                    <label class="text-xs">Amount (₹)<input class="form-input" name="amount" type="number" min="0.01" max="{{ number_format($balance / 100, 2, '.', '') }}" step="0.01" required></label>
                                                    <label class="text-xs">Received on<input class="form-input" name="received_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
                                                    <button class="btn-primary btn-sm">Save payment</button>
                                                </form>
                                            </details>
                                        @else
                                            <span class="text-emerald-700 font-semibold text-xs">Paid in full</span>
                                        @endif
                                        <details>
                                            <summary class="cursor-pointer text-slate-500 hover:text-[#0f2044] text-[11px]">Edit invoice amount</summary>
                                            <form method="POST" action="{{ route('admin.billing.invoice.update', $invoice) }}" class="mt-1.5 flex items-center gap-1.5">
                                                @csrf @method('PUT')
                                                <input class="form-input !py-1 !text-xs w-28" name="amount" type="number" step="0.01" min="{{ number_format(max(1, $paid) / 100, 2, '.', '') }}" value="{{ number_format($invoice->amount_paise / 100, 2, '.', '') }}" required>
                                                <button class="btn-outline btn-sm">Update</button>
                                            </form>
                                        </details>
                                    @else
                                        <span class="text-slate-400 text-xs">—</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $admin ? 7 : 5 }}" class="text-center">No companies to display.</td></tr>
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

    @if(isset($monthlyCases) && $monthlyCases->isNotEmpty())
        <section class="card mt-5">
            <div class="card-header">
                <h2 class="font-semibold text-[#0f2044]">Cases billed in {{ $start->format('F Y') }}</h2>
                <span class="text-xs text-slate-500">{{ $monthlyCases->count() }} {{ Str::plural('case', $monthlyCases->count()) }}</span>
            </div>
            <div class="table-wrap border-0 rounded-t-none billing-table">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Case No.</th>
                            <th>Candidate</th>
                            @if($admin)<th>Company</th>@endif
                            <th>Date</th>
                            <th>Package</th>
                            <th>Additional</th>
                            <th>GST (18%)</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($monthlyCases as $mc)
                            <tr>
                                <td class="font-mono text-xs font-bold text-[#0f2044]">{{ $mc->case_number }}</td>
                                <td class="font-semibold text-sm">{{ $mc->candidate_name }}</td>
                                @if($admin)<td class="text-xs text-slate-600">{{ $mc->clientOrganization->name ?? '—' }}</td>@endif
                                <td class="text-xs text-slate-500 whitespace-nowrap">{{ $mc->created_at->format('d M Y') }}</td>
                                <td class="text-xs">{{ $rupees($mc->package_price_paise) }}</td>
                                <td class="text-xs">{{ $rupees($mc->additional_price_paise) }}</td>
                                <td class="text-xs">{{ $rupees($mc->gst_paise) }}</td>
                                <td class="font-bold text-xs text-[#0f2044]">{{ $rupees($mc->total_price_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
