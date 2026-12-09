<?php

namespace App\Http\Controllers;

use App\Actions\Comments\AddComment;
use App\Actions\Mail\CancelSendMail;
use App\Actions\Mail\CreateTaskFromMail;
use App\Actions\Mail\RestoreMail;
use App\Actions\Mail\SendMail;
use App\Actions\Mail\TrashMail;
use App\Actions\Mail\UpdateMail;
use App\Jobs\SendMailJob;
use App\Jobs\SyncMailboxJob;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\MailDraft;
use App\Support\MailListPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MailController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('mail/index', MailListPage::props($request, 'all'));
    }

    public function inbox(Request $request): Response
    {
        return Inertia::render('mail/index', MailListPage::props($request, 'inbox', ['inbox' => true]));
    }

    public function mailbox(Request $request, Mailbox $mailbox): Response
    {
        return Inertia::render('mail/index', [
            ...MailListPage::props($request, 'mailbox', ['mailbox' => $mailbox]),
            'mailbox' => ['id' => $mailbox->id, 'name' => $mailbox->name, 'email' => $mailbox->email, 'last_error' => $mailbox->last_error, 'synced_at' => $mailbox->last_synced_at?->toIso8601String()],
        ]);
    }

    public function send(Request $request, SendMail $sendMail): RedirectResponse
    {
        $mail = $sendMail->handle(Actor::user($request->user()), $request->only('mailbox_id', 'to', 'cc', 'bcc', 'subject', 'body', 'reply_to_id', 'forward_id', 'project_id'), $request->file('files', []));
        Inertia::flash('created', $mail->id);

        return back();
    }

    public function cancelSend(Request $request, Mail $mail, CancelSendMail $cancelSend): RedirectResponse
    {
        Inertia::flash('draft', $cancelSend->handle(Actor::user($request->user()), $mail));

        return back();
    }

    public function retrySend(Mail $mail): RedirectResponse
    {
        abort_unless($mail->send_status === 'failed', 422, 'Die Mail ist nicht fehlgeschlagen.');
        $mail->forceFill(['send_status' => 'queued', 'send_error' => null])->save();
        SendMailJob::dispatch($mail->id);

        return back();
    }

    /**
     * Pre-filled reply, reply-all or forward for the compose dialog.
     */
    public function draft(Request $request, Mail $mail): JsonResponse
    {
        $mode = in_array($request->query('mode'), MailDraft::MODES, true) ? $request->query('mode') : 'reply';

        return response()->json(MailDraft::for($request->user(), $mail, $mode));
    }

    /**
     * Known addresses for recipient suggestions.
     */
    public function addresses(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q'));
        $addresses = Mail::query()->ownedBy($request->user())->where('direction', 'in')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->whereLike('from_email', "%{$search}%")->orWhereLike('from_name', "%{$search}%")))
            ->selectRaw('from_email as email, max(from_name) as name, max(date) as last')
            ->groupBy('from_email')
            ->orderByDesc('last')
            ->limit(8)
            ->get(['email', 'name']);

        return response()->json(['addresses' => $addresses->map(fn ($row) => ['email' => $row->email, 'name' => $row->name ?: null])->all()]);
    }

    public function createTask(Request $request, Mail $mail, CreateTaskFromMail $createTask): RedirectResponse
    {
        $task = $createTask->handle(Actor::user($request->user()), $mail, $request->only('title', 'project_id', 'due_date', 'priority'));
        Inertia::flash('created', $task->id);

        return back();
    }

    public function update(Request $request, Mail $mail, UpdateMail $updateMail): RedirectResponse
    {
        $updateMail->handle(Actor::user($request->user()), $mail, $request->only('project_id', 'tag_ids', 'is_read', 'is_archived'));

        return back();
    }

    /**
     * The same change for several mails (list selection, whole conversations).
     */
    public function bulkUpdate(Request $request, UpdateMail $updateMail): RedirectResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string']]);
        $mails = Mail::query()->ownedBy($request->user())->whereIn('id', $request->input('ids'))->get();
        abort_if($mails->isEmpty(), 404);

        $updateMail->handle(Actor::user($request->user()), $mails, $request->only('project_id', 'tag_ids', 'is_read', 'is_archived'));

        return back();
    }

    public function destroy(Request $request, Mail $mail, TrashMail $trashMail): RedirectResponse
    {
        $trashMail->handle(Actor::user($request->user()), $mail);

        return back();
    }

    public function restore(Request $request, Mail $trashedMail, RestoreMail $restoreMail): RedirectResponse
    {
        $restoreMail->handle(Actor::user($request->user()), $trashedMail);

        return back();
    }

    public function comment(Request $request, Mail $mail, AddComment $addComment): RedirectResponse
    {
        $addComment->handle(Actor::user($request->user()), $mail, $request->only('body'));

        return back();
    }

    public function attachment(Mail $mail, MailAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->mail_id === $mail->id && $attachment->path !== null, 404);

        return Storage::disk('local')->download($attachment->path, $attachment->filename, ['Content-Type' => $attachment->mime_type]);
    }

    public function sync(Mailbox $mailbox): RedirectResponse
    {
        SyncMailboxJob::dispatch($mailbox->id);

        return back();
    }
}
