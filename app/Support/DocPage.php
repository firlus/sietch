<?php

namespace App\Support;

use App\Events\EntityChanged;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Http\Resources\DocFolderResource;
use App\Http\Resources\DocResource;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Inertia\Inertia;

/**
 * Props of the docs area (/docs) and the doc page (/docs/{doc}).
 */
final class DocPage
{
    /**
     * @return array<string, mixed>
     */
    public static function index(User $user): array
    {
        $channel = new PrivateChannel('users.'.$user->id);

        return [
            'inbox' => Inertia::live(fn () => self::tree($user, null), on: EntityChanged::NAME, channel: $channel, throttle: 250),
            'recent' => Inertia::live(fn () => self::recent($user), on: EntityChanged::NAME, channel: $channel, throttle: 250),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function show(User $user, Doc $doc): array
    {
        return [
            'doc' => Inertia::live(fn () => self::doc($user, $doc->id), on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 500),
        ];
    }

    /**
     * The docs tab of a project: its tree and the doc opened next to it.
     *
     * @return array<string, mixed>
     */
    public static function project(User $user, Project $project, mixed $openDocId): array
    {
        $openDocId = is_string($openDocId) && $openDocId !== '' ? $openDocId : null;

        return [
            'tree' => Inertia::live(fn () => DocTreeBuilder::for($user, $project), on: EntityChanged::NAME, channel: new PrivateChannel('projects.'.$project->id), throttle: 250),
            'openDoc' => Inertia::live(fn () => $openDocId ? self::doc($user, $openDocId) : null, on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 500),
        ];
    }

    /**
     * Folders and docs of one project root (or the inbox), flat, for a tree.
     *
     * @return array{folders: array<int, mixed>, docs: array<int, mixed>}
     */
    public static function tree(User $user, ?string $projectId): array
    {
        $folders = DocFolder::query()->ownedBy($user)->where('project_id', $projectId)->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->where('project_id', $projectId)->with('tags:id')->orderBy('position')->get();

        return [
            'folders' => DocFolderResource::collection($folders)->resolve(),
            'docs' => DocResource::collection($docs)->resolve(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(User $user, int $limit = 30): array
    {
        return Doc::query()->ownedBy($user)->with('tags:id')->latest('updated_at')->limit($limit)->get()
            ->map(fn (Doc $doc) => [...DocResource::make($doc)->resolve(), 'project_path' => ProjectPaths::path($user->id, $doc->project_id)])
            ->all();
    }

    /**
     * Everything the doc page shows, or null when the doc is gone (trash).
     *
     * @return array<string, mixed>|null
     */
    public static function doc(User $user, string $docId): ?array
    {
        $doc = Doc::query()->ownedBy($user)->whereKey($docId)->with(['tags:id', 'comments', 'activities', 'folder'])->withCount('comments')->first();
        if ($doc === null) {
            return null;
        }

        $project = $doc->project_id ? Project::query()->find($doc->project_id) : null;

        return [
            'doc' => DocResource::make($doc)->withBody()->resolve(),
            'breadcrumbs' => [
                'projects' => $project ? collect([...$project->ancestors()->all(), $project])->map(fn (Project $item) => ['id' => $item->id, 'name' => $item->name, 'emoji' => $item->emoji, 'color' => $item->color])->all() : [],
                'folders' => $doc->folder ? self::folderChain($doc->folder) : [],
            ],
            'folders' => DocFolderResource::collection(DocFolder::query()->ownedBy($user)->where('project_id', $doc->project_id)->orderBy('position')->get())->resolve(),
            'links' => $doc->linkedEntities($user),
            'mentions' => MentionMap::for($user, $doc->body, ...$doc->comments->pluck('body')->all()),
            'comments' => CommentResource::collection($doc->comments)->resolve(),
            'activities' => ActivityResource::collection($doc->activities)->resolve(),
        ];
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    private static function folderChain(DocFolder $folder): array
    {
        $chain = [];
        $cursor = $folder;
        $guard = 0;
        while ($cursor !== null && $guard++ < 64) {
            array_unshift($chain, ['id' => $cursor->id, 'name' => $cursor->name]);
            $cursor = $cursor->parent_id ? DocFolder::query()->find($cursor->parent_id) : null;
        }

        return $chain;
    }
}
