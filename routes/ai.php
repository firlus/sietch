<?php

use App\Mcp\Servers\SietchServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::oauthRoutes();

Mcp::web('/mcp', SietchServer::class)->middleware(['auth:api', 'throttle:120,1']);
