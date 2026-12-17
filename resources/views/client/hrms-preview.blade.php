<x-layouts.app title="Review candidates">
    <section class="dashboard-hero">
        <div>
            <p class="dashboard-company">{{ $company->name }}</p>
            <h1>Review candidates</h1>
            <p>Choose up to 25 candidates. The same checks will apply to everyone you select.</p>
        </div>
        <a class="btn-outline" href="{{ route('client.hrms.settings') }}">Change file</a>
    </section>
    <form method="POST" action="{{ route('client.hrms.selected') }}" class="space-y-5" x-data="{ selected: [], checks: [] }">
        @csrf
        <input type="hidden" name="preview" value="{{ $preview }}">
        <section class="card">
            <div class="card-header">
                <h2 class="font-semibold">Candidates ({{ count($rows) }})</h2>
                <span class="text-sm text-slate-600" x-text="selected.length + ' selected'"></span>
            </div>
            <div class="table-wrap border-0 max-h-96">
                <table class="data-table">
                    <thead><tr><th>Candidate</th><th>Application ID</th><th>Designation</th><th>Email</th><th>Phone</th></tr></thead>
                    <tbody>
                        @foreach($rows as $index => $row)
                            <tr>
                                <td><label class="flex items-center gap-3 cursor-pointer">
                                    <input type="checkbox" name="selected[]" value="{{ $index }}" x-model="selected"
                                           :disabled="selected.length >= 25 && !$el.checked" class="accent-teal-700">
                                    {{ $row['name'] }}
                                </label></td>
                                <td>{{ $row['external_id'] }}</td>
                                <td>{{ $row['designation'] ?? '—' }}</td>
                                <td>{{ $row['email'] ?? '—' }}</td>
                                <td>{{ $row['phone'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <fieldset class="card p-5">
            <legend class="sr-only">Verification checks</legend>
            <h2 class="font-semibold">Verification checks</h2>
            <div class="grid gap-3 mt-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($checks as $check)
                    <label class="flex gap-2 items-center cursor-pointer text-sm text-slate-700">
                        <input type="checkbox" name="checks[]" value="{{ $check->slug }}" x-model="checks"
                               :disabled="checks.length >= 20 && !$el.checked" class="accent-teal-700">
                        {{ $check->name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="flex items-center flex-wrap justify-between gap-3">
            <p class="text-sm text-slate-600">Preview expires in 15 minutes. Each new case starts as pending.</p>
            <button type="submit" class="btn-primary disabled:opacity-50" :disabled="!selected.length || !checks.length">Import selected candidates</button>
        </div>
    </form>
</x-layouts.app>
