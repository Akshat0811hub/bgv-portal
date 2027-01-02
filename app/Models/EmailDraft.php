<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDraft extends Model
{
    protected $fillable = [
        'mail_account_id',
        'message_id',
        'from_name',
        'from_email',
        'subject',
        'body_text',
        'received_at',
        'status',
        'parsed_data',
        'attachments',
        'converted_case_id',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'parsed_data' => 'array',
        'attachments' => 'array',
    ];

    public function mailAccount()
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    public function convertedCase()
    {
        return $this->belongsTo(Cases::class, 'converted_case_id');
    }
}
