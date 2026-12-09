<?php

namespace App\Console\Commands;

use App\Jobs\SyncMailboxJob;
use App\Models\Mailbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sietch:sync-mail')]
#[Description('Queue a sync run for every mailbox with sync enabled')]
class SyncMail extends Command
{
    public function handle(): int
    {
        Mailbox::query()->where('sync_enabled', true)->pluck('id')->each(fn (string $id) => SyncMailboxJob::dispatch($id));

        return self::SUCCESS;
    }
}
