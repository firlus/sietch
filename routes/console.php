<?php

use Illuminate\Support\Facades\Schedule;

// Remove expired and revoked OAuth tokens and auth codes of MCP clients.
Schedule::command('passport:purge')->daily();
