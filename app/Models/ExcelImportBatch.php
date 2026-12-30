<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExcelImportBatch extends Model
{
    protected $fillable = [
        'file_name',
        'sheet_name',
        'client_organization_id',
        'imported_by',
        'cases_count',
        'detected_checks',
    ];

    protected $casts = [
        'cases_count'     => 'integer',
        'detected_checks' => 'array',
    ];

    public function clientOrganization()
    {
        return $this->belongsTo(ClientOrganization::class);
    }

    public function importedBy()
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function cases()
    {
        return $this->hasMany(Cases::class, 'import_batch_id');
    }
}
