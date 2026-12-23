<?php

namespace App\Http\Controllers;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HrmsController extends Controller
{
    public function settings(Request $request)
    {
        $company = $this->managedCompany($request);
        $checks = Check::where('active', true)->orderBy('name')->get(['slug', 'name']);

        return response()->view('client.hrms', compact('company', 'checks'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request)
    {
        $company = $this->managedCompany($request);
        $request->validate(['csv' => 'required|file|max:1024|extensions:csv']);
        $handle = fopen($request->file('csv')->getRealPath(), 'rb');
        $columns = ['external_id', 'name', 'email', 'phone', 'designation'];
        $header = fgetcsv($handle, escape: '');
        if (! $header) {
            throw ValidationException::withMessages(['csv' => 'Choose a CSV with a header and at least one candidate.']);
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(fn ($field) => strtolower(trim((string) $field)), $header);
        if (array_diff(['external_id', 'name'], $header) || count(array_unique($header)) !== count($header)) {
            throw ValidationException::withMessages(['csv' => 'Use unique column names including external_id and name.']);
        }

        $rows = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            if (! mb_check_encoding($row, 'UTF-8')) {
                throw ValidationException::withMessages(['csv' => 'Save your file as CSV UTF-8 before uploading it.']);
            }
            if (count($row) !== count($header) || count($rows) >= 100) {
                throw ValidationException::withMessages(['csv' => 'Use up to 100 rows with the same columns as the header.']);
            }
            $values = array_intersect_key(array_combine($header, $row), array_flip($columns));
            $rows[] = array_map(fn ($field) => trim($field) === '' ? null : trim($field), $values);
        }
        fclose($handle);

        validator(['candidates' => $rows], [
            'candidates' => 'required|array|min:1|max:100',
            ...$this->candidateRules(),
        ])->validate();

        $preview = Crypt::encryptString(json_encode([
            'user' => $request->user()->id,
            'company' => $company->id,
            'expires' => now()->addMinutes(15)->timestamp,
            'rows' => $rows,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $checks = Check::where('active', true)->orderBy('name')->get(['slug', 'name']);

        return view('client.hrms-preview', compact('company', 'rows', 'checks', 'preview'));
    }

    public function selected(Request $request)
    {
        $company = $this->managedCompany($request);
        $validator = validator($request->all(), [
            'preview' => 'required|string|max:500000',
            'selected' => 'required|array|list|min:1|max:25',
            'selected.*' => 'required|integer|min:0|distinct',
            'checks' => 'required|array|list|min:1|max:20',
            'checks.*' => ['required', 'string', 'distinct', Rule::in(Check::where('active', true)->pluck('slug'))],
        ]);
        if ($validator->fails()) {
            return redirect()->route('client.hrms.settings')->withErrors($validator);
        }
        $data = $validator->validated();
        try {
            $preview = json_decode(Crypt::decryptString($data['preview']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(422, 'Invalid preview. Upload the CSV again.');
        }
        abort_unless(($preview['user'] ?? null) === $request->user()->id && ($preview['company'] ?? null) === $company->id, 403);
        if ($preview['expires'] < now()->timestamp) {
            return redirect()->route('client.hrms.settings')->with('warning', 'Preview expired. Upload the CSV again.');
        }
        $candidates = [];
        foreach ($data['selected'] as $row) {
            abort_unless(isset($preview['rows'][$row]), 422);
            $candidates[] = $preview['rows'][$row] + ['checks' => $data['checks']];
        }
        $results = $this->createCases($company, $candidates, creator: $request->user()->id);
        $created = collect($results)->where('status', 'created')->count();
        $skipped = count($results) - $created;

        $message = $created.' '.Str::plural('case', $created).' created.';
        if ($skipped) {
            $message .= ' Skipped '.$skipped.' previously imported '.Str::plural('application', $skipped).'.';
        }

        return redirect()->route('client.cases.index')->with('success', $message);
    }

    public function rotate(Request $request)
    {
        $company = $this->managedCompany($request);
        $token = Str::random(64);
        $company->forceFill(['hrms_token_hash' => hash('sha256', $token)])->save();

        return redirect()->route('client.hrms.settings')->with('hrms_token', $token);
    }

    public function revoke(Request $request)
    {
        $this->managedCompany($request)->forceFill(['hrms_token_hash' => null])->save();

        return redirect()->route('client.hrms.settings')->with('success', 'Connection key revoked.');
    }

    public function import(Request $request)
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[A-Za-z0-9]{64}\z/', $token), 401);
        $hash = hash('sha256', $token);
        $company = ClientOrganization::where('hrms_token_hash', $hash)->where('is_active', true)->first();
        abort_unless($company, 401);

        abort_unless($request->isJson(), 415);
        $data = validator($request->json()->all(), [
            'candidates' => 'required|array|list|min:1|max:25',
            ...$this->candidateRules(),
            'candidates.*.checks' => 'required|array|list|min:1|max:20',
            'candidates.*.checks.*' => ['required', 'string', Rule::in(Check::where('active', true)->pluck('slug'))],
        ])->validate();

        $results = $this->createCases($company, $data['candidates'], hash: $hash);

        return response()->json(['results' => $results])->header('Cache-Control', 'no-store');
    }

    private function candidateRules(): array
    {
        return [
            'candidates.*' => 'required|array:external_id,name,email,phone,designation,checks',
            'candidates.*.external_id' => 'required|string|max:150|distinct:strict',
            'candidates.*.name' => 'required|string|max:150',
            'candidates.*.email' => 'nullable|email|max:255',
            'candidates.*.phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\+\-\s\(\)]+$/'],
            'candidates.*.designation' => 'nullable|string|max:100',
        ];
    }

    private function createCases(ClientOrganization $company, array $candidates, ?int $creator = null, ?string $hash = null): array
    {
        return DB::transaction(function () use ($company, $hash, $candidates, $creator) {
            // Serialize imports and recheck the key if it was rotated during validation.
            DB::table('client_organizations')->where('id', $company->id)
                ->update(['updated_at' => now()]);
            $company->refresh();
            abort_unless($company->is_active, 403);
            if ($creator === null) {
                abort_unless($hash !== null && $hash === $company->hrms_token_hash, 401);
            }

            $results = [];
            foreach ($candidates as $candidate) {
                $externalKey = hash('sha256', $candidate['external_id']);
                $source = [
                    'client_organization_id' => $company->id,
                    'external_id' => $externalKey,
                ];
                $existing = DB::table('hrms_imports')->where($source)->first();
                if ($existing) {
                    $results[] = [
                        'external_id' => $candidate['external_id'],
                        'case_id' => $existing->case_id,
                        'status' => $existing->case_id ? 'already_imported' : 'case_removed',
                    ];
                    continue;
                }

                $case = Cases::create([
                    'case_number' => Cases::generateCaseNumber(),
                    'client_organization_id' => $company->id,
                    'created_by' => $creator,
                    'candidate_name' => $candidate['name'],
                    'candidate_email' => $candidate['email'] ?? null,
                    'candidate_phone' => $candidate['phone'] ?? null,
                    'candidate_designation' => $candidate['designation'] ?? null,
                    'status' => 'Pending',
                    'case_start_date' => today(),
                ]);
                foreach (array_unique($candidate['checks']) as $check) {
                    $case->checks()->create(['check_type' => $check, 'status' => 'Pending']);
                }
                $case->uploadToken()->create(['token' => Str::random(48), 'expires_at' => now()->addDays(7)]);
                DB::table('hrms_imports')->insert($source + ['case_id' => $case->id]);
                $results[] = ['external_id' => $candidate['external_id'], 'case_id' => $case->id, 'status' => 'created'];
            }

            return $results;
        }, attempts: 5);
    }

    private function managedCompany(Request $request): ClientOrganization
    {
        $user = $request->user();
        abort_unless($user->is_verified && $user->isClient() && $user->client_organization_id !== null, 403);

        return ClientOrganization::where('is_active', true)->findOrFail($user->client_organization_id);
    }
}
