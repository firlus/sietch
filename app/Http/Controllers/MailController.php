<?php

namespace App\Http\Controllers;

use App\Actions\Comments\AddComment;
use App\Actions\Mail\RestoreMail;
use App\Actions\Mail\TrashMail;
use App\Actions\Mail\UpdateMail;
use App\Jobs\SyncMailboxJob;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\MailListPage;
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
