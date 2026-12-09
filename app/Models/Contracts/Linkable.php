<?php

namespace App\Models\Contracts;

/**
 * An entity that can be searched, mentioned and linked. Register new types
 * in App\Support\Entities::TYPES.
 */
interface Linkable
{
    /** Morph alias, e.g. "task". */
    public function linkType(): string;

    public function linkTitle(): string;

    /** Task key, project path or similar context line. */
    public function linkSubtitle(): ?string;

    public function linkUrl(): string;

    /** Design-system icon name. */
    public function linkIcon(): string;

    public function linkIsClosed(): bool;
}
