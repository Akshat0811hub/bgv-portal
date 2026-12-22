<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientOrganization extends Model
{
    protected $hidden = ['hrms_token_hash'];

    protected $fillable = [
        'name', 'package_name', 'package_price_paise', 'package_checks',
        'gstin', 'contact_person', 'contact_email', 'contact_phone', 'address', 'is_active',
    ];

    protected $casts = [
        'is_active'           => 'boolean',
        'package_price_paise' => 'integer',
        'package_checks'      => 'array',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function cases()
    {
        return $this->hasMany(Cases::class);
    }

    public function caseChecks()
    {
        return $this->hasManyThrough(CaseCheck::class, Cases::class, 'client_organization_id', 'case_id');
    }
}
