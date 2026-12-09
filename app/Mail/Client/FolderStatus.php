<?php

namespace App\Mail\Client;

final readonly class FolderStatus
{
    public function __construct(
        public int $uidValidity,
        public int $uidNext,
    ) {}
}
