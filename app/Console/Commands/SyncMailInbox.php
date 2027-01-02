<?php

namespace App\Console\Commands;

use App\Services\MailInboxSyncService;
use Illuminate\Console\Command;

class SyncMailInbox extends Command
{
    protected $signature = 'mail:sync-inbox {--limit=15 : Max recent messages to check per mailbox}';

    protected $description = 'Sync connected Gmail / IMAP mailboxes into BGV Mail Inbox drafts';

    public function handle(MailInboxSyncService $sync): int
    {
        $result = $sync->syncAll(null, (int) $this->option('limit'));

        $this->info("Synced {$result['synced_accounts']} mailbox(es), imported {$result['new_drafts']} new email draft(s).");
        foreach ($result['errors'] as $err) {
            $this->error($err);
        }

        return empty($result['errors']) ? self::SUCCESS : self::FAILURE;
    }
}
