<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoicePayment extends Model
{
    protected $fillable = ['recorded_by', 'request_id', 'amount_paise', 'received_on'];

    protected $casts = ['amount_paise' => 'integer', 'received_on' => 'date'];
}
