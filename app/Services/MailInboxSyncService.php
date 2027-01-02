<?php

namespace App\Services;

use App\Models\Cases;
use App\Models\EmailDraft;
use App\Models\MailAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MailInboxSyncService
{
    public function __construct(
        private readonly SimpleImapClient $imap,
        private readonly EmailCaseParser $parser,
    ) {}

    /**
     * Sync all active connected mail accounts (or a single account).
     *
     * @return array{synced_accounts: int, new_drafts: int, errors: array<string>}
     */
    public function syncAll(?MailAccount $onlyAccount = null, int $limitPerAccount = 15): array
    {
        Cases::ensureSchemaColumns();

        $accounts = $onlyAccount
            ? collect([$onlyAccount])
            : MailAccount::where('is_active', true)->get();

        $syncedAccounts = 0;
        $initializedAccounts = 0;
        $newDrafts = 0;
        $errors = [];

        foreach ($accounts as $account) {
            try {
                $password = $account->getPlainPassword();
                if ($password === '') {
                    throw new \RuntimeException('Missing saved password for this mail account.');
                }

                $this->imap->connect(
                    $account->imap_host ?: 'imap.gmail.com',
                    (int) ($account->imap_port ?: 993),
                    $account->username ?: $account->email,
                    $password,
                );

                $fetch = $this->imap->fetchNewMessagesSinceUid($account->last_uid, $limitPerAccount);
                $this->imap->disconnect();

                if ($fetch['initialized']) {
                    $account->update([
                        'last_uid'       => $fetch['max_uid'],
                        'last_synced_at' => now(),
                        'last_error'     => null,
                    ]);
                    $initializedAccounts++;
                    $syncedAccounts++;
                    continue;
                }

                foreach ($fetch['messages'] as $msg) {
                    $exists = EmailDraft::where('mail_account_id', $account->id)
                        ->where('message_id', $msg['message_id'])
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    $receivedAt = now();
                    if (! empty($msg['date'])) {
                        try {
                            $receivedAt = Carbon::parse($msg['date']);
                        } catch (\Throwable) {
                        }
                    }

                    $parsed = $this->parser->parse(
                        $msg['from_name'],
                        $msg['from_email'],
                        $msg['subject'],
                        $msg['body_text'],
                        $msg['attachments'],
                    );

                    $draft = EmailDraft::create([
                        'mail_account_id' => $account->id,
                        'message_id'      => Str::limit($msg['message_id'], 250, ''),
                        'from_name'       => Str::limit($msg['from_name'], 190, ''),
                        'from_email'      => Str::limit($msg['from_email'], 250, ''),
                        'subject'         => Str::limit($msg['subject'], 490, ''),
                        'body_text'       => $msg['body_text'],
                        'received_at'     => $receivedAt,
                        'status'          => 'pending',
                        'parsed_data'     => $parsed,
                        'attachments'     => [],
                    ]);

                    $storedAttachments = [];
                    foreach ($msg['attachments'] as $idx => $att) {
                        $safeName = preg_replace('/[^A-Za-z0-9._\-]/', '_', (string) $att['name']);
                        if ($safeName === '' || $safeName === '.') {
                            $safeName = 'attachment_' . ($idx + 1) . '.pdf';
                        }
                        $relPath = "email_drafts/{$draft->id}/" . ($idx + 1) . '_' . $safeName;
                        Storage::disk('local')->put($relPath, $att['content']);

                        $storedAttachments[] = [
                            'name'        => $att['name'],
                            'mime'        => $att['mime'],
                            'size'        => strlen($att['content']),
                            'stored_path' => $relPath,
                        ];
                    }

                    if (! empty($storedAttachments)) {
                        $draft->update(['attachments' => $storedAttachments]);
                    }

                    $newDrafts++;
                }

                $account->update([
                    'last_uid'       => $fetch['max_uid'],
                    'last_synced_at' => now(),
                    'last_error'     => null,
                ]);
                $syncedAccounts++;
            } catch (\Throwable $e) {
                $this->imap->disconnect();
                $account->update(['last_error' => Str::limit($e->getMessage(), 500, '')]);
                $errors[] = "{$account->label} ({$account->email}): {$e->getMessage()}";
            }
        }

        return [
            'synced_accounts'      => $syncedAccounts,
            'initialized_accounts' => $initializedAccounts,
            'new_drafts'           => $newDrafts,
            'errors'               => $errors,
        ];
    }
}
