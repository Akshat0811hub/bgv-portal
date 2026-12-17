<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyInvoice extends Model
{
    protected $fillable = ['client_organization_id', 'billing_month', 'amount_paise'];

    protected $casts = ['billing_month' => 'date', 'amount_paise' => 'integer'];

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }
}
