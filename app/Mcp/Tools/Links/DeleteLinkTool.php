<?php

namespace App\Mcp\Tools\Links;

use App\Actions\Links\UnlinkEntities;
use App\Enums\LinkKind;
use App\Mcp\Tools\SietchTool;
use App\Models\Link;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('links_delete')]
#[Description('Remove a manual link between two entities. Links created by a mention disappear only when the mention is removed from the text.')]
#[IsDestructive]
class DeleteLinkTool extends SietchTool
{
    public function handle(Request $request, UnlinkEntities $unlinkEntities): Response
    {
        $user = $this->user($request);
        $from = $this->findEntity($user, $request->get('from'));
        $to = $this->findEntity($user, $request->get('to'));

        $links = Link::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query
                ->where(fn ($inner) => $inner->where('source_type', $from->getMorphClass())->where('source_id', $from->getKey())->where('target_type', $to->getMorphClass())->where('target_id', $to->getKey()))
                ->orWhere(fn ($inner) => $inner->where('source_type', $to->getMorphClass())->where('source_id', $to->getKey())->where('target_type', $from->getMorphClass())->where('target_id', $from->getKey())))
            ->get();

        $related = $links->where('kind', '!=', LinkKind::Mention);
        if ($related->isEmpty()) {
            throw ValidationException::withMessages(['link' => $links->isEmpty()
                ? 'Diese beiden Entitäten sind nicht verknüpft.'
                : 'Diese Verknüpfung entsteht durch eine Erwähnung im Text. Entferne die Erwähnung, um sie zu lösen.']);
        }

        $related->each(fn (Link $link) => $unlinkEntities->handle($this->actor($request), $link));

        return $this->json(['unlinked' => true, 'remaining_mentions' => $links->count() - $related->count()]);
    }

    public function schema(JsonSchema $schema): array
    {
        $format = 'task:ULID, doc:ULID, mail:ULID, project:ULID, or an exact doc title, project name or task title.';

        return [
            'from' => $schema->string()->description($format)->required(),
            'to' => $schema->string()->description($format)->required(),
        ];
    }
}
