<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Check extends Model
{
    protected $fillable = ['name', 'slug', 'category', 'description', 'schema', 'active', 'standard_price_paise'];

    protected $casts = ['schema' => 'array', 'active' => 'boolean', 'standard_price_paise' => 'integer'];
}
