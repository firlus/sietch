<?php

namespace App\Jobs;

use App\Actions\Mail\SyncMailbox;
use App\Models\Mailbox;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One sync run of one mailbox; never two at once for the same mailbox.
 */
class SyncMailboxJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public string $mailboxId) {}

    public function uniqueId(): string
    {
        return $this->mailboxId;
    }

    public function handle(SyncMailbox $syncMailbox): void
    {
        $mailbox = Mailbox::query()->find($this->mailboxId);
        if ($mailbox !== null && $mailbox->sync_enabled) {
            $syncMailbox->handle($mailbox);
        }
    }
}
