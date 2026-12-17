<?php

use App\Models\Check;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $schema = config('checks')['Credit History Check'] ?? [
            '_self' => [
                ['name' => 'mobile',        'label' => 'Mobile', 'placeholder' => 'Enter your mobile no.'],
                ['name' => 'pan',           'label' => 'PAN',    'placeholder' => 'Enter your pan number'],
                ['name' => 'candidateName', 'label' => 'Name',   'placeholder' => 'Enter your name'],
            ],
        ];

        Check::updateOrCreate(
            ['slug' => 'credit_history_check'],
            [
                'name'   => 'Credit History Check',
                'slug'   => 'credit_history_check',
                'schema' => $schema,
                'active' => true,
            ]
        );
    }

    public function down(): void
    {
        Check::where('slug', 'credit_history_check')->update([
            'schema' => [
                '_self' => [
                    ['name' => 'candidateName', 'label' => 'Candidate Name'],
                    ['name' => 'address',       'label' => 'Address'],
                    ['name' => 'dob',           'label' => 'Date of Birth', 'type' => 'date'],
                    ['name' => '_file',         'label' => 'Upload Credit Report', 'type' => 'file'],
                ],
            ],
        ]);
    }
};
