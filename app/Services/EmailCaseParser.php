<?php

namespace App\Services;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 100% Free & Private built-in Smart Email Parser.
 * Extracts candidate info, client organization, required verification checks,
 * and flags Excel attachments or duplicate candidates without sending data to any external API.
 */
class EmailCaseParser
{
    /**
     * @param  array<int, array{name: string, mime?: string}>  $attachments
     */
    public function parse(string $fromName, string $fromEmail, string $subject, string $body, array $attachments = []): array
    {
        $combined = trim($subject . "\n" . $body);
        $activeSlugs = Check::where('active', true)->pluck('slug')->toArray();

        $candidateName = $this->extractLabeled($body, ['candidate name', 'employee name', 'emp name', 'applicant name', 'full name', 'name']);
        if ($candidateName === '') {
            $candidateName = $this->extractNameFromSubject($subject);
        }

        $candidateEmail = $this->extractCandidateEmail($body, $fromEmail);
        $candidatePhone = $this->extractPhone($body);
        $fatherName = $this->extractLabeled($body, ["father's name", 'father name', 'fathers name', 's/o', 'd/o']);
        $dobRaw = $this->extractLabeled($body, ['dob', 'date of birth', 'd.o.b', 'birth date']);
        $dob = $this->parseDateSafe($dobRaw);
        $address = $this->extractLabeled($body, ['current address', 'residential address', 'present address', 'address']);

        $pan = '';
        if (preg_match('/\b([A-Z]{5}\d{4}[A-Z])\b/', strtoupper($combined), $m)) {
            $pan = $m[1];
        }

        $aadhaar = '';
        if (preg_match('/(?:aadhaar|aadhar|adhar|uidai)[^0-9]{0,15}(\d{4}[\s\-]?\d{4}[\s\-]?\d{4})\b/i', $combined, $m)) {
            $aadhaar = preg_replace('/\D/', '', $m[1]);
        }

        $detectedChecks = $this->detectChecks($combined, $activeSlugs, $pan !== '', $aadhaar !== '');

        [$orgId, $suggestedOrgName] = $this->matchOrganization($fromEmail, $fromName, $combined);

        $hasExcelAttachment = false;
        foreach ($attachments as $att) {
            $ext = strtolower(pathinfo((string) ($att['name'] ?? ''), PATHINFO_EXTENSION));
            if (in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                $hasExcelAttachment = true;
                break;
            }
        }

        // Check for possible duplicate existing case
        $duplicateCaseNumber = null;
        if ($candidateEmail !== '' || $candidatePhone !== '' || $candidateName !== '') {
            $dup = Cases::query()
                ->where(function ($q) use ($candidateEmail, $candidatePhone, $candidateName) {
                    if ($candidateEmail !== '') {
                        $q->orWhere('candidate_email', $candidateEmail);
                    }
                    if ($candidatePhone !== '') {
                        $q->orWhere('candidate_phone', $candidatePhone);
                    }
                    if ($candidateName !== '' && strlen($candidateName) >= 4) {
                        $q->orWhere('candidate_name', $candidateName);
                    }
                })
                ->latest()
                ->first();
            $duplicateCaseNumber = $dup?->case_number;
        }

        return [
            'candidate_name'         => Str::limit($candidateName, 150, ''),
            'candidate_email'        => $candidateEmail !== '' ? $candidateEmail : null,
            'candidate_phone'        => $candidatePhone !== '' ? Str::limit($candidatePhone, 20, '') : null,
            'candidate_father_name'  => $fatherName !== '' ? Str::limit($fatherName, 150, '') : null,
            'dob'                    => $dob,
            'address'                => $address !== '' ? Str::limit($address, 500, '') : null,
            'pan'                    => $pan !== '' ? $pan : null,
            'aadhaar'                => $aadhaar !== '' ? $aadhaar : null,
            'checks'                 => $detectedChecks,
            'client_organization_id' => $orgId,
            'suggested_org_name'     => $suggestedOrgName,
            'has_excel_attachment'   => $hasExcelAttachment,
            'duplicate_case_number'  => $duplicateCaseNumber,
        ];
    }

    private function extractLabeled(string $text, array $labels): string
    {
        foreach ($labels as $label) {
            $pattern = '/(?:^|\n)\s*' . preg_quote($label, '/') . '\s*[:\-–=]\s*([^\r\n]{2,200})/i';
            if (preg_match($pattern, $text, $m)) {
                $val = trim(preg_replace('/\s+/', ' ', $m[1]));
                if ($val !== '' && ! in_array(strtolower($val), ['na', 'n/a', '-', 'none'], true)) {
                    return $val;
                }
            }
        }
        return '';
    }

    private function extractNameFromSubject(string $subject): string
    {
        $clean = preg_replace('/^(re|fwd|fw)\s*:\s*/i', '', trim($subject));
        // e.g. "BGV Request - Amit Sharma" or "Verification for Priya Nair"
        if (preg_match('/(?:bgv|verification|check|case|candidate)\s*(?:request|for|of)?\s*[:\-–|]\s*([A-Za-z][A-Za-z\s\.]{2,60})/i', $clean, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\bfor\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})\b/', $clean, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    private function extractCandidateEmail(string $body, string $senderEmail): string
    {
        // First look for explicitly labeled candidate email
        $labeled = $this->extractLabeled($body, ['candidate email', 'email id', 'email address', 'email']);
        if ($labeled !== '' && preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $labeled, $m)) {
            return strtolower($m[0]);
        }

        // Otherwise pick first email in body that isn't the sender's own address
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $body, $matches)) {
            foreach ($matches[0] as $found) {
                $lower = strtolower($found);
                if ($lower !== strtolower($senderEmail) && ! str_contains($lower, 'orbitverify')) {
                    return $lower;
                }
            }
        }

        return '';
    }

    private function extractPhone(string $body): string
    {
        $labeled = $this->extractLabeled($body, ['contact no', 'contact number', 'mobile no', 'mobile number', 'phone no', 'phone number', 'contact', 'mobile', 'phone']);
        if ($labeled !== '' && preg_match('/(?:\+?91[\s\-]?)?([6-9]\d{9})/', preg_replace('/[\s\-]+/', '', $labeled), $m)) {
            return $m[1];
        }
        if (preg_match('/(?:\+?91[\s\-]?)?([6-9]\d{9})\b/', $body, $m)) {
            return $m[1];
        }
        return '';
    }

    private function detectChecks(string $text, array $activeSlugs, bool $hasPan, bool $hasAadhaar): array
    {
        $lower = strtolower($text);
        $has = fn (string $slug): bool => in_array($slug, $activeSlugs, true);
        $found = [];

        if (($hasAadhaar || preg_match('/\b(aadhaar|aadhar|adhar|uidai)\b/', $lower)) && $has('aadhaar_card')) {
            $found[] = 'aadhaar_card';
        }
        if (($hasPan || preg_match('/\bpan(?:\s*(?:card|verif|check|no|number))?/', $lower)) && $has('pan_card')) {
            $found[] = 'pan_card';
        }
        if (preg_match('/\b(address\s*(?:verif|check)|physical\s*addr|digital\s*addr|pv\s*check|av\s*check)/', $lower) && $has('address_verification')) {
            $found[] = 'address_verification';
        }
        if (preg_match('/\b(court|crc|criminal|litigation)\b/', $lower) && $has('court_record_check')) {
            $found[] = 'court_record_check';
        }
        if (preg_match('/\b(police|pcc|pvc)\b/', $lower) && $has('police_verification')) {
            $found[] = 'police_verification';
        }
        if (preg_match('/\b(employment|past\s*emp|previous\s*emp|emp\s*verif|hr\s*verif)/', $lower)) {
            if ($has('employment_verification_1')) {
                $found[] = 'employment_verification_1';
            }
            if (preg_match('/\b(2\s*emp|two\s*emp|emp\s*2|employment\s*2|last\s*2|past\s*2)/', $lower) && $has('employment_verification_2')) {
                $found[] = 'employment_verification_2';
            }
        }
        if (preg_match('/\b(education|highest\s*edu|degree\s*verif|edu\s*verif|university\s*verif)/', $lower) && $has('education_verification_1')) {
            $found[] = 'education_verification_1';
        }
        if (preg_match('/\b(reference|refrence|ref\s*check)/', $lower) && $has('reference_1')) {
            $found[] = 'reference_1';
        }
        if (preg_match('/\b(credit|cibil)\b/', $lower) && $has('credit_history_check')) {
            $found[] = 'credit_history_check';
        }
        if (preg_match('/\b(uan|epfo|pf\s*verif|pf\s*check)/', $lower) && $has('uan')) {
            $found[] = 'uan';
        }
        if (preg_match('/\b(global\s*data|global\s*db|gdb|sanction|watchlist)/', $lower) && $has('global_database')) {
            $found[] = 'global_database';
        }
        if (preg_match('/\b(gap\s*analysis|career\s*gap|study\s*gap)/', $lower) && $has('gap_analysis')) {
            $found[] = 'gap_analysis';
        }
        if (preg_match('/\b(directorship|din\s*check|mca\s*check)/', $lower) && $has('directorship_check')) {
            $found[] = 'directorship_check';
        }
        if (preg_match('/\b(social\s*media)/', $lower) && $has('social_media_screening')) {
            $found[] = 'social_media_screening';
        }
        if (preg_match('/\b(drug\s*test|drug\s*panel|panel\s*test)/', $lower) && $has('drug_panel_tests')) {
            $found[] = 'drug_panel_tests';
        }
        if (preg_match('/\b(vendor\s*(?:verif|check|bgv|audit)|supplier\s*verif)/', $lower) && $has('vendor_verification')) {
            $found[] = 'vendor_verification';
        }
        if (preg_match('/\b(bank\s*(?:verif|check|account)|penny\s*drop)/', $lower) && $has('bank_verification')) {
            $found[] = 'bank_verification';
        }

        return array_values(array_unique($found));
    }

    /**
     * Match sender domain or email text against existing ClientOrganizations.
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function matchOrganization(string $fromEmail, string $fromName, string $combined): array
    {
        $orgs = ClientOrganization::orderBy('name')->get(['id', 'name', 'contact_email']);
        $domain = '';
        if (str_contains($fromEmail, '@')) {
            $domain = strtolower(explode('@', $fromEmail, 2)[1]);
        }

        $genericDomains = ['gmail.com', 'yahoo.com', 'yahoo.in', 'outlook.com', 'hotmail.com', 'rediffmail.com', 'icloud.com'];

        // 1. Exact domain match against contact_email or org name
        if ($domain !== '' && ! in_array($domain, $genericDomains, true)) {
            $domainRoot = explode('.', $domain)[0];
            foreach ($orgs as $org) {
                if ($org->contact_email && str_ends_with(strtolower($org->contact_email), '@' . $domain)) {
                    return [$org->id, $org->name];
                }
                if (strlen($domainRoot) >= 3 && str_contains(strtolower(preg_replace('/\s+/', '', $org->name)), $domainRoot)) {
                    return [$org->id, $org->name];
                }
            }
        }

        // 2. Match org name mentioned inside subject/body
        $lowerCombined = strtolower($combined);
        foreach ($orgs as $org) {
            if (strlen($org->name) >= 4 && str_contains($lowerCombined, strtolower($org->name))) {
                return [$org->id, $org->name];
            }
        }

        // 3. Suggest a clean org name from corporate domain if unknown
        if ($domain !== '' && ! in_array($domain, $genericDomains, true)) {
            $root = explode('.', $domain)[0];
            return [null, ucfirst($root)];
        }

        return [null, null];
    }

    private function parseDateSafe(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        try {
            return Carbon::parse(str_replace('.', '-', $raw))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
