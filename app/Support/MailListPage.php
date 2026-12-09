<?php

namespace App\Support;

use App\Enums\LinkKind;
use App\Events\EntityChanged;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Models\Link;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\LiveProp;

/**
 * Builds the props of every mail view: a list of conversations (newest first) and the open one.
 */
final class MailListPage
{
    public const FOLDERS = ['inbox', 'archive', 'sent'];

    public const PAGE = 50;

    /**
     * @param  array{mailbox?: Mailbox, inbox?: bool, unread?: bool, project?: Project}  $scope
     * @return array<string, mixed>
     */
    public static function props(Request $request, string $view, array $scope = []): array
    {
        $user = $request->user();
        $folder = in_array($request->query('folder'), self::FOLDERS, true) ? $request->query('folder') : 'inbox';
        $limit = min(max((int) $request->query('limit', self::PAGE), self::PAGE), 500);
        $channel = isset($scope['project']) ? new PrivateChannel('projects.'.$scope['project']->id) : new PrivateChannel('users.'.$user->id);

        return [
            'view' => $view,
            'folder' => $folder,
            'limit' => $limit,
            'threads' => Inertia::live(fn () => self::threads($user, $scope, $folder, $limit), on: EntityChanged::NAME, channel: $channel, throttle: 250),
            'openThread' => self::openThreadProp($request),
        ];
    }

    public static function openThreadProp(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(fn () => self::openThread($user, $request->query('open')), on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 250);
    }

    /**
     * @param  array{mailbox?: Mailbox, inbox?: bool, unread?: bool, project?: Project}  $scope
     * @return Builder<Mail>
     */
    public static function query(User $user, array $scope, string $folder): Builder
    {
        $query = Mail::query()->ownedBy($user);
        match ($folder) {
            'archive' => $query->where('direction', 'in')->where('is_archived', true),
            'sent' => $query->where('direction', 'out'),
            default => $query->inInbox(),
        };
        if (isset($scope['mailbox'])) {
            $query->where('mailbox_id', $scope['mailbox']->id);
        }
        if ($scope['unread'] ?? false) {
            $query->where('is_read', false);
        }
        if ($scope['inbox'] ?? false) {
            $query->whereNull('project_id');
        }
        if (isset($scope['project'])) {
            $query->inProject($scope['project']);
        }

        return $query;
    }

    /**
     * One row per conversation: its newest mail in the view plus count, unread state and participants.
     *
     * @param  array{mailbox?: Mailbox, inbox?: bool, unread?: bool, project?: Project}  $scope
     * @return array{data: array<int, array<string, mixed>>, has_more: bool}
     */
    public static function threads(User $user, array $scope, string $folder, int $limit = self::PAGE): array
    {
        $groups = self::query($user, $scope, $folder)
            ->select('thread_key', DB::raw('max(date) as last_date'), DB::raw('count(*) as mail_count'), DB::raw('sum(case when is_read then 0 else 1 end) as unread_count'))
            ->groupBy('thread_key')
            ->orderByDesc('last_date')
            ->limit($limit + 1)
            ->get();
        $hasMore = $groups->count() > $limit;
        $groups = $groups->take($limit);

        $mails = self::query($user, $scope, $folder)
            ->whereIn('thread_key', $groups->pluck('thread_key'))
            ->with('tags:id')
            ->orderByDesc('date')
            ->get(['id', 'mailbox_id', 'thread_key', 'subject', 'snippet', 'from_name', 'from_email', 'to', 'date', 'is_read', 'is_archived', 'direction', 'project_id', 'has_attachments'])
            ->groupBy('thread_key');

        $rows = [];
        foreach ($groups as $group) {
            $thread = $mails->get($group->thread_key);
            if ($thread === null) {
                continue;
            }
            /** @var Mail $latest */
            $latest = $thread->first();
            $rows[] = [
                'id' => $latest->id,
                'thread_key' => $group->thread_key,
                'ids' => $thread->pluck('id')->all(),
                'subject' => $latest->linkTitle(),
                'snippet' => $latest->snippet,
                'participants' => $thread->reverse()->map(fn (Mail $mail) => $mail->direction === 'out' ? 'Ich' : ($mail->from_name ?: $mail->from_email))->unique()->values()->all(),
                'to' => $latest->direction === 'out' ? (($latest->to[0]['name'] ?? '') ?: ($latest->to[0]['email'] ?? '')) : null,
                'date' => $latest->date?->toIso8601String(),
                'count' => (int) $group->mail_count,
                'unread' => (int) $group->unread_count > 0,
                'is_archived' => $latest->is_archived,
                'direction' => $latest->direction,
                'mailbox_id' => $latest->mailbox_id,
                'project_id' => $latest->project_id,
                'tag_ids' => $thread->flatMap(fn (Mail $mail) => $mail->tags->pluck('id'))->unique()->values()->all(),
                'has_attachments' => $thread->contains('has_attachments', true),
            ];
        }

        return ['data' => $rows, 'has_more' => $hasMore];
    }

    /**
     * The opened mail with its whole conversation.
     *
     * @return array<string, mixed>|null
     */
    public static function openThread(User $user, mixed $reference): ?array
    {
        if (! is_string($reference) || $reference === '') {
            return null;
        }
        $mail = Mail::query()->ownedBy($user)->whereKey($reference)->with(['comments', 'activities', 'tags:id', 'mailbox:id,name,email'])->first();
        if ($mail === null) {
            return null;
        }

        $thread = Mail::query()->ownedBy($user)->where('thread_key', $mail->thread_key)->with(['attachments', 'mailbox:id,name,email'])->orderBy('date')->get();

        return [
            'mail' => [
                'id' => $mail->id,
                'subject' => $mail->linkTitle(),
                'project_id' => $mail->project_id,
                'project_source' => $mail->project_source,
                'tag_ids' => $mail->tags->pluck('id')->all(),
                'is_read' => $mail->is_read,
                'is_archived' => $mail->is_archived,
                'direction' => $mail->direction,
                'thread_key' => $mail->thread_key,
            ],
            'messages' => $thread->map(fn (Mail $message) => self::message($message))->all(),
            'comments' => CommentResource::collection($mail->comments)->resolve(),
            'activities' => ActivityResource::collection($mail->activities)->resolve(),
            'links' => $mail->linkedEntities($user),
            'tasks' => Task::query()->ownedBy($user)
                ->whereIn('id', Link::query()->where('kind', LinkKind::CreatedFrom)->where('target_type', Mail::TYPE)->whereIn('target_id', $thread->pluck('id'))->select('source_id'))
                ->get(['id', 'title', 'status'])
                ->map(fn (Task $task) => ['id' => $task->id, 'title' => $task->title, 'status' => $task->status->value])
                ->all(),
            'mentions' => MentionMap::for($user, ...$mail->comments->pluck('body')->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function message(Mail $mail): array
    {
        $html = $mail->html_body !== null ? self::prepareHtml($mail) : null;

        return [
            'id' => $mail->id,
            'from' => ['name' => $mail->from_name, 'email' => $mail->from_email],
            'to' => $mail->to ?? [],
            'cc' => $mail->cc ?? [],
            'reply_to' => $mail->reply_to ?? [],
            'date' => $mail->date?->toIso8601String(),
            'mailbox' => $mail->mailbox ? ['id' => $mail->mailbox->id, 'name' => $mail->mailbox->name, 'email' => $mail->mailbox->email] : null,
            'direction' => $mail->direction,
            'send_status' => $mail->send_status,
            'send_error' => $mail->send_error,
            'is_read' => $mail->is_read,
            'message_id' => $mail->message_id,
            'snippet' => $mail->snippet,
            'text' => $mail->text_body,
            'html' => $html,
            'has_remote_images' => $html !== null && preg_match('/(<img\b[^>]*\bsrc\s*=\s*["\']?|url\(\s*["\']?)https?:/i', $html) === 1,
            'attachments' => $mail->attachments->reject(fn (MailAttachment $attachment) => $attachment->inline)->map(fn (MailAttachment $attachment) => [
                'id' => $attachment->id,
                'filename' => $attachment->filename,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'url' => $attachment->path ? "/mails/{$mail->id}/attachments/{$attachment->id}" : null,
            ])->values()->all(),
        ];
    }

    /**
     * Strip active content (the iframe sandbox blocks it anyway) and point cid: images at the stored attachments.
     */
    private static function prepareHtml(Mail $mail): string
    {
        $html = (string) $mail->html_body;
        $html = (string) preg_replace('/<(script|object|embed|applet|iframe|frame|frameset|base|form)\b[^>]*>.*?<\/\1\s*>/is', '', $html);
        $html = (string) preg_replace('/<(script|object|embed|applet|iframe|frame|base|meta|link)\b[^>]*\/?>/i', '', $html);
        $html = (string) preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = (string) preg_replace('/(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'\s>]*/i', '$1=$2#', $html);

        foreach ($mail->attachments as $attachment) {
            if ($attachment->content_id && $attachment->path) {
                $cid = trim($attachment->content_id, '<>');
                $html = str_ireplace("cid:{$cid}", url("/mails/{$mail->id}/attachments/{$attachment->id}"), $html);
            }
        }

        return $html;
    }
}
