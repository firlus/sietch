<?php

namespace App\Http\Resources;

use App\Models\Doc;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * @mixin Doc
 */
class DocResource extends JsonResource
{
    private bool $includeBody = false;

    public function withBody(): static
    {
        $this->includeBody = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'project_id' => $this->project_id,
            'folder_id' => $this->folder_id,
            'position' => $this->position,
            'tag_ids' => $this->whenLoaded('tags', fn () => $this->tags->pluck('id')->values()->all(), []),
            'excerpt' => self::excerpt($this->body),
            'body' => $this->when($this->includeBody, fn () => $this->body),
            'comment_count' => (int) ($this->comments_count ?? 0),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * Plain-text preview: markdown syntax and mention tokens stripped.
     */
    public static function excerpt(?string $body, int $length = 160): string
    {
        $text = (string) $body;
        $text = preg_replace('/\[\[[a-z_]+:[^\]|]+\|([^\]]+)\]\]/u', '$1', $text) ?? $text;
        $text = preg_replace('/\[\[[^\]]*\]\]/u', '', $text) ?? $text;
        $text = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;
        $text = preg_replace('/^\s{0,3}(#{1,6}\s+|>\s?|[-*+]\s+(\[[ xX]\]\s+)?|\d+\.\s+)/mu', '', $text) ?? $text;
        $text = preg_replace('/[*_~`]+/u', '', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return Str::limit($text, $length, '…');
    }
}
