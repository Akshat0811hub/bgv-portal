<?php

use App\Models\Cases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $demoCases = Cases::query()
            ->whereIn('case_number', [
                'OV-2026-00001',
                'OV-2026-00002',
                'OV-2026-00012',
                'OV-2026-99999',
                'OV-2026-1BF8C',
            ])
            ->where(function ($q) {
                $q->whereIn('candidate_email', [
                    'aarav.mehta@example.com',
                    'priya.nair@example.com',
                    'shivani@orbitverify.com',
                    'test@orbitverify.com',
                    'candidate@orbitverify.com',
                ])->orWhereIn('candidate_name', [
                    'Aarav Mehta',
                    'Priya Nair',
                    'Test Candidate Vercel',
                    'Candidate',
                ]);
            })
            ->with('documents')
            ->get();

        foreach ($demoCases as $case) {
            foreach ($case->documents as $doc) {
                if ($doc->stored_path) {
                    Storage::disk('local')->delete($doc->stored_path);
                }
            }

            DB::transaction(function () use ($case) {
                $case->uploadToken()->delete();
                $case->documents()->delete();
                $case->checks()->delete();
                $case->delete();
            });
        }
    }

    public function down(): void
    {
        // Demo/dummy cases are intentionally not restored.
    }
};
