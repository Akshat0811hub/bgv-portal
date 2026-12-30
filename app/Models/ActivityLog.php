<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'title',
        'details',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, string $title, ?string $details = null, ?int $userId = null): void
    {
        try {
            Cases::ensureSchemaColumns();
            if (! Schema::hasTable('activity_logs')) {
                return;
            }
            self::create([
                'user_id' => $userId ?? auth()->id(),
                'action'  => Str::limit($action, 50, ''),
                'title'   => Str::limit($title, 250, ''),
                'details' => $details,
            ]);
        } catch (\Throwable) {
            // Logging must never block primary operations
        }
    }
}
