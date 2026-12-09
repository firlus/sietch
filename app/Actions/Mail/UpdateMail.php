<?php

namespace App\Actions\Mail;

use App\Actions\Docs\UpdateDoc;
use App\Actions\Projects\ProjectRules;
use App\Actions\Tags\SyncTags;
use App\Jobs\PushMailChangeJob;
use App\Models\Mail;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdateMail
{
    public function __construct(private readonly SyncTags $syncTags) {}

    /**
     * Change project (then the assignment counts as manual), labels, read or archived state of one
     * or more mails. Read and archive changes are written back to the IMAP server in a job.
     *
     * @param  Collection<int, Mail>|array<int, Mail>|Mail  $mails
     * @param  array{project_id?: string|null, tag_ids?: array<int, string>, is_read?: bool, is_archived?: bool}  $input
     * @return Collection<int, Mail>
     */
    public function handle(Actor $actor, Collection|array|Mail $mails, array $input): Collection
    {
        $mails = collect($mails instanceof Mail ? [$mails] : $mails);
        $data = Validator::make($input, [
            'project_id' => ['sometimes', 'nullable', 'string', ProjectRules::ownedProject($actor->user)],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['string', Rule::exists('tags', 'id')->where('user_id', $actor->user->id)],
            'is_read' => ['sometimes', 'boolean'],
            'is_archived' => ['sometimes', 'boolean'],
        ])->validate();

        $projectIds = [];
        $tagIds = [];
        $readChanged = [];
        $archiveChanged = [];

        DB::transaction(function () use ($actor, $mails, $data, &$projectIds, &$tagIds, &$readChanged, &$archiveChanged) {
            foreach ($mails as $mail) {
                $projectIds[] = $mail->project_id;
                $beforeTags = $mail->tags()->pluck('tags.id')->all();
                $changes = [];

                if (array_key_exists('project_id', $data)) {
                    if ($data['project_id'] !== $mail->project_id) {
                        $changes['project_id'] = ['from' => UpdateDoc::projectName($mail->project_id), 'to' => UpdateDoc::projectName($data['project_id'])];
                        $mail->project_id = $data['project_id'];
                    }
                    // Chosen by hand (also "inbox"): rules never move it again.
                    $mail->project_source = 'manual';
                }
                if (array_key_exists('is_read', $data) && (bool) $data['is_read'] !== $mail->is_read) {
                    $mail->is_read = (bool) $data['is_read'];
                    $readChanged[$mail->is_read ? 'seen' : 'unseen'][] = $mail->id;
                }
                if (array_key_exists('is_archived', $data) && (bool) $data['is_archived'] !== $mail->is_archived) {
                    $mail->is_archived = (bool) $data['is_archived'];
                    $archiveChanged[$mail->is_archived ? 'archive' : 'inbox'][] = $mail->id;
                    $changes['is_archived'] = ['from' => ! $mail->is_archived, 'to' => $mail->is_archived];
                }
                $mail->save();

                if ($mail->wasChanged('project_id')) {
                    $this->syncTags->dropUnusable($mail);
                }
                if (array_key_exists('tag_ids', $data)) {
                    $this->syncTags->handle($mail, $data['tag_ids']);
                }
                $afterTags = $mail->tags()->pluck('tags.id')->all();
                if (array_diff($beforeTags, $afterTags) !== [] || array_diff($afterTags, $beforeTags) !== []) {
                    $changes['tags'] = ['from' => UpdateDoc::tagNames($beforeTags), 'to' => UpdateDoc::tagNames($afterTags)];
                }
                array_push($tagIds, ...$beforeTags, ...$afterTags);
                $projectIds[] = $mail->project_id;

                if ($changes !== []) {
                    $mail->recordActivity($actor, 'updated', $changes);
                }
            }
        });

        foreach ($readChanged as $operation => $ids) {
            PushMailChangeJob::dispatch($ids, $operation === 'seen' ? PushMailChangeJob::SEEN : PushMailChangeJob::UNSEEN);
        }
        foreach ($archiveChanged as $target => $ids) {
            PushMailChangeJob::dispatch($ids, PushMailChangeJob::MOVE, $target);
        }

        foreach ($mails as $mail) {
            LiveUpdates::publish($actor->user->id, Mail::TYPE, $mail->id, 'updated', array_values(array_unique($projectIds)), array_values(array_unique($tagIds)));
        }

        return $mails;
    }
}
