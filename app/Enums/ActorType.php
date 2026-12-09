<?php

namespace App\Enums;

enum ActorType: string
{
    case User = 'user';
    case Agent = 'agent';

    /** Sietch itself, e.g. the mail sync on behalf of a mailbox. */
    case System = 'system';
}
