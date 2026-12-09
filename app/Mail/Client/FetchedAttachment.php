<?php

namespace App\Mail\Client;

use Closure;

/**
 * An attachment of a fetched message; the content is loaded on demand.
 */
final readonly class FetchedAttachment
{
    /**
     * @param  Closure(): string  $contents
     */
    public function __construct(
        public string $filename,
        public string $mimeType,
        public int $size,
        public ?string $contentId,
        public bool $inline,
        private Closure $contents,
    ) {}

    public function contents(): string
    {
        return ($this->contents)();
    }
}
