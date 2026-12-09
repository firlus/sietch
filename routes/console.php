<?php

use Illuminate\Support\Facades\Schedule;

// Remove expired and revoked OAuth tokens and auth codes of MCP clients.
Schedule::command('passport:purge')->daily();

// Delete what has been in the trash for more than 30 days.
Schedule::command('sietch:purge-trash')->daily();

// Pull new mail and flag changes from every connected mailbox.
Schedule::command('sietch:sync-mail')->everyMinute()->withoutOverlapping();
