<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class MailAccount extends Model
{
    protected $fillable = [
        'label',
        'email',
        'imap_host',
        'imap_port',
        'username',
        'password_encrypted',
        'is_active',
        'last_uid',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = ['password_encrypted'];

    protected $casts = [
        'imap_port'      => 'integer',
        'is_active'      => 'boolean',
        'last_uid'       => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function drafts()
    {
        return $this->hasMany(EmailDraft::class, 'mail_account_id');
    }

    public function setPlainPassword(string $plain): void
    {
        $this->password_encrypted = Crypt::encryptString($plain);
    }

    public function getPlainPassword(): string
    {
        if (empty($this->password_encrypted)) {
            return '';
        }

        try {
            return Crypt::decryptString($this->password_encrypted);
        } catch (\Throwable) {
            return '';
        }
    }
}
