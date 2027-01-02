<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Cases extends Model
{
    public const COMPLETED_CHECK_STATUSES = ['Clear', 'Completed', 'Failed', 'Discrepancy Found', 'Amber'];

    protected $table = 'cases';

    protected $fillable = [
        'case_number', 'client_organization_id', 'created_by', 'import_batch_id', 'status',
        'package_price_paise', 'additional_price_paise', 'gst_paise', 'total_price_paise',
        'candidate_name', 'candidate_email', 'candidate_phone',
        'candidate_father_name', 'candidate_designation',
        'case_start_date', 'joining_date', 'priority', 'tat_days', 'tracking_token',
        'report_closed_date', 'admin_notes',
    ];

    protected $casts = [
        'case_start_date'        => 'date',
        'joining_date'           => 'date',
        'report_closed_date'     => 'date',
        'tat_days'               => 'integer',
        'package_price_paise'    => 'integer',
        'additional_price_paise' => 'integer',
        'gst_paise'              => 'integer',
        'total_price_paise'      => 'integer',
    ];

    protected static bool $schemaChecked = false;

    /**
     * Auto-ensure recent columns exist on cases & case_checks so Git deploys
     * never 500 even if `php artisan migrate --force` wasn't run manually via SSH.
     */
    public static function ensureSchemaColumns(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('cases')) {
                if (! \Illuminate\Support\Facades\Schema::hasColumn('cases', 'joining_date')) {
                    \Illuminate\Support\Facades\Schema::table('cases', function (\Illuminate\Database\Schema\Blueprint $table) {
                        $table->date('joining_date')->nullable();
                        $table->string('priority', 20)->default('Normal')->index();
                        $table->unsignedSmallInteger('tat_days')->default(7);
                        $table->string('tracking_token', 64)->nullable()->unique();
                    });
                }
                if (! \Illuminate\Support\Facades\Schema::hasColumn('cases', 'package_price_paise')) {
                    \Illuminate\Support\Facades\Schema::table('cases', function (\Illuminate\Database\Schema\Blueprint $table) {
                        $table->unsignedBigInteger('package_price_paise')->default(0);
                        $table->unsignedBigInteger('additional_price_paise')->default(0);
                        $table->unsignedBigInteger('gst_paise')->default(0);
                        $table->unsignedBigInteger('total_price_paise')->default(0);
                    });
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('case_checks') && ! \Illuminate\Support\Facades\Schema::hasColumn('case_checks', 'is_additional')) {
                \Illuminate\Support\Facades\Schema::table('case_checks', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->boolean('is_additional')->default(false);
                    $table->unsignedBigInteger('price_paise')->default(0);
                });
            }
            if (! \Illuminate\Support\Facades\Schema::hasTable('excel_import_batches')) {
                \Illuminate\Support\Facades\Schema::create('excel_import_batches', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->string('file_name', 255);
                    $table->string('sheet_name', 120)->nullable();
                    $table->unsignedBigInteger('client_organization_id')->nullable()->index();
                    $table->unsignedBigInteger('imported_by')->nullable()->index();
                    $table->unsignedInteger('cases_count')->default(0);
                    $table->json('detected_checks')->nullable();
                    $table->timestamps();
                });
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('cases') && ! \Illuminate\Support\Facades\Schema::hasColumn('cases', 'import_batch_id')) {
                \Illuminate\Support\Facades\Schema::table('cases', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->unsignedBigInteger('import_batch_id')->nullable()->index();
                });
            }
            if (! \Illuminate\Support\Facades\Schema::hasTable('activity_logs')) {
                \Illuminate\Support\Facades\Schema::create('activity_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->nullable()->index();
                    $table->string('action', 50)->index();
                    $table->string('title', 255);
                    $table->text('details')->nullable();
                    $table->timestamps();
                });
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('checks')) {
                foreach ([
                    'vendor_verification' => ['name' => 'Vendor Verification', 'price' => 50000],
                    'bank_verification'   => ['name' => 'Bank Verification', 'price' => 15000],
                ] as $slug => $meta) {
                    if (! Check::where('slug', $slug)->exists()) {
                        $attrs = [
                            'name'   => $meta['name'],
                            'slug'   => $slug,
                            'schema' => config('checks.' . $meta['name'], []),
                            'active' => true,
                        ];
                        if (\Illuminate\Support\Facades\Schema::hasColumn('checks', 'standard_price_paise')) {
                            $attrs['standard_price_paise'] = $meta['price'];
                        }
                        Check::create($attrs);
                    }
                }
            }
            if (! \Illuminate\Support\Facades\Schema::hasTable('mail_accounts')) {
                \Illuminate\Support\Facades\Schema::create('mail_accounts', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->string('label', 120);
                    $table->string('email', 255);
                    $table->string('imap_host', 255)->default('imap.gmail.com');
                    $table->unsignedSmallInteger('imap_port')->default(993);
                    $table->string('username', 255);
                    $table->text('password_encrypted');
                    $table->boolean('is_active')->default(true);
                    $table->unsignedBigInteger('last_uid')->nullable();
                    $table->timestamp('last_synced_at')->nullable();
                    $table->text('last_error')->nullable();
                    $table->timestamps();
                });
            } elseif (! \Illuminate\Support\Facades\Schema::hasColumn('mail_accounts', 'last_uid')) {
                \Illuminate\Support\Facades\Schema::table('mail_accounts', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->unsignedBigInteger('last_uid')->nullable();
                });
            }
            if (! \Illuminate\Support\Facades\Schema::hasTable('email_drafts')) {
                \Illuminate\Support\Facades\Schema::create('email_drafts', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('mail_account_id')->nullable()->index();
                    $table->string('message_id', 255)->index();
                    $table->string('from_name', 200)->nullable();
                    $table->string('from_email', 255)->nullable();
                    $table->string('subject', 500)->nullable();
                    $table->longText('body_text')->nullable();
                    $table->timestamp('received_at')->nullable();
                    $table->string('status', 30)->default('pending')->index();
                    $table->json('parsed_data')->nullable();
                    $table->json('attachments')->nullable();
                    $table->unsignedBigInteger('converted_case_id')->nullable()->index();
                    $table->timestamps();
                });
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Cases::ensureSchemaColumns skipped: ' . $e->getMessage());
        }
    }

    protected static function booted(): void
    {
        static::creating(function (self $case) {
            if (empty($case->tracking_token)) {
                $case->tracking_token = \Illuminate\Support\Str::random(32);
            }
            if (empty($case->priority)) {
                $case->priority = 'Normal';
            }
            if (empty($case->tat_days)) {
                $case->tat_days = 7;
            }
        });
    }

    public function tatInfo(): array
    {
        $start = ($this->case_start_date ?? $this->created_at ?? now())->copy()->startOfDay();
        $target = max(1, (int) ($this->tat_days ?: 7));
        $isCompleted = $this->isCompletedStatus();
        $end = $isCompleted
            ? ($this->report_closed_date ?? $this->updated_at ?? now())->copy()->startOfDay()
            : now()->startOfDay();

        $elapsed = max(0, (int) $start->diffInDays($end));

        if ($isCompleted) {
            $within = $elapsed <= $target;

            return [
                'elapsed'     => $elapsed,
                'target'      => $target,
                'remaining'   => max(0, $target - $elapsed),
                'is_overdue'  => false,
                'is_completed'=> true,
                'label'       => 'Done in ' . $elapsed . 'd',
                'tone'        => $within ? 'green' : 'slate',
            ];
        }

        $remaining = $target - $elapsed;
        if ($remaining < 0) {
            return [
                'elapsed'     => $elapsed,
                'target'      => $target,
                'remaining'   => $remaining,
                'is_overdue'  => true,
                'is_completed'=> false,
                'label'       => 'Overdue +' . abs($remaining) . 'd',
                'tone'        => 'red',
            ];
        }

        if ($remaining <= 1) {
            return [
                'elapsed'     => $elapsed,
                'target'      => $target,
                'remaining'   => $remaining,
                'is_overdue'  => false,
                'is_completed'=> false,
                'label'       => $remaining === 0 ? 'Due Today' : 'Due Tomorrow',
                'tone'        => 'amber',
            ];
        }

        return [
            'elapsed'     => $elapsed,
            'target'      => $target,
            'remaining'   => $remaining,
            'is_overdue'  => false,
            'is_completed'=> false,
            'label'       => 'Day ' . max(1, $elapsed) . ' / ' . $target,
            'tone'        => 'green',
        ];
    }

    public function clientNotificationEmails(): \Illuminate\Support\Collection
    {
        $this->loadMissing('createdBy');
        $recipients = collect();

        if ($this->client_organization_id) {
            $orgEmails = User::where('client_organization_id', $this->client_organization_id)
                ->where('role', 'organization')
                ->where('is_verified', true)
                ->pluck('email');
            $recipients = $recipients->merge($orgEmails);
        }

        if ($this->createdBy && ! $this->createdBy->isAdmin() && $this->createdBy->email) {
            $recipients->push($this->createdBy->email);
        }

        if ($recipients->isEmpty() && $this->client_organization_id) {
            $fallbackOrg = User::where('client_organization_id', $this->client_organization_id)
                ->where('role', '!=', 'admin')
                ->where('is_verified', true)
                ->pluck('email');
            $recipients = $recipients->merge($fallbackOrg);
        }

        if ($recipients->isEmpty() && $this->createdBy?->email) {
            $recipients->push($this->createdBy->email);
        }

        return $recipients->filter()->unique()->values();
    }

    public function clientOrganization()
    {
        return $this->belongsTo(ClientOrganization::class);
    }

    public function importBatch()
    {
        return $this->belongsTo(ExcelImportBatch::class, 'import_batch_id');
    }

    public function scopeForClient(Builder $query, User $user): Builder
    {
        if ($user->role === 'organization' && $user->client_organization_id !== null) {
            return $query->where('client_organization_id', $user->client_organization_id);
        }

        return $query->where('created_by', $user->id)
            ->where('client_organization_id', $user->client_organization_id);
    }

    public function scopeWithCheckProgress(Builder $query): Builder
    {
        return $query->withCount([
            'checks',
            'checks as completed_checks_count' => fn ($checks) => $checks->whereIn('status', self::COMPLETED_CHECK_STATUSES),
        ]);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checks()
    {
        return $this->hasMany(CaseCheck::class, 'case_id');
    }

    public function documents()
    {
        return $this->hasMany(Document::class, 'case_id');
    }

    public function uploadToken()
    {
        return $this->hasOne(UploadToken::class, 'case_id');
    }

    public function isCompletedStatus(?string $status = null): bool
    {
        $s = $status ?? $this->status;
        return str_starts_with((string) $s, 'Completed');
    }

    public function recalculateStatus(): string
    {
        $statuses = $this->checks()->pluck('status')->toArray();

        if (empty($statuses)) {
            return 'Pending';
        }
        if (in_array('On Hold', $statuses))           return 'On Hold';
        if (in_array('Insufficiency', $statuses))     return 'Insufficiency';
        if (in_array('Pending', $statuses))           return 'Pending';
        if (in_array('In Progress', $statuses))       return 'In Progress';
        if (in_array('Amber', $statuses))             return 'Amber';
        if (in_array('Discrepancy Found', $statuses) || in_array('Failed', $statuses)) {
            return 'Completed - Discrepancy Found';
        }

        return 'Completed - Green (Clear)';
    }

    public function syncStatusAndCloseDate(?string $explicitStatus = null): void
    {
        $wasCompleted = $this->isCompletedStatus($this->status);
        $newStatus    = $explicitStatus ?? $this->recalculateStatus();
        $nowCompleted = $this->isCompletedStatus($newStatus);

        $updates = ['status' => $newStatus];

        if ($nowCompleted) {
            if (! $this->report_closed_date) {
                $updates['report_closed_date'] = today();
            }
        } else {
            $updates['report_closed_date'] = null;
        }

        $this->update($updates);

        // Notify the client users when a case transitions to Completed
        if (! $wasCompleted && $nowCompleted) {
            $this->loadMissing('createdBy');

            $recipients = collect();
            if ($this->client_organization_id) {
                $orgEmails = User::where('client_organization_id', $this->client_organization_id)
                    ->where('role', 'organization')
                    ->where('is_verified', true)
                    ->pluck('email');
                $recipients = $recipients->merge($orgEmails);
            }

            if ($this->createdBy?->isClient() && $this->createdBy->canAccessCase($this)) {
                $recipients->push($this->createdBy->email);
            }

            if ($recipients->isEmpty() && $this->createdBy?->isAdmin() && $this->createdBy->is_verified) {
                $recipients->push($this->createdBy->email);
            }

            $recipients = $recipients->filter()->unique()->values();

            if ($recipients->isNotEmpty()) {
                try {
                    Setting::applyMailConfig();
                    foreach ($recipients as $recipient) {
                        \Illuminate\Support\Facades\Mail::to($recipient)->send(new \App\Mail\CaseCompletedMail($this));
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to send case completion email: ' . $e->getMessage());
                }
            }
        }
    }

    public static function generateCaseNumber(): string
    {
        return DB::transaction(function () {
            $prefix = 'OV-' . date('Y') . '-';
            $existing = self::where('case_number', 'like', $prefix . '%')
                ->lockForUpdate()
                ->pluck('case_number');

            $max = 0;
            foreach ($existing as $num) {
                $suffix = substr((string) $num, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $val = (int) $suffix;
                    if ($val > $max) {
                        $max = $val;
                    }
                }
            }

            $next = $max + 1;
            do {
                $candidate = $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
                $next++;
            } while (self::where('case_number', $candidate)->exists());

            return $candidate;
        });
    }
}
