<?php

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DocController;
use App\Http\Controllers\DocFolderController;
use App\Http\Controllers\EntitySearchController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\Settings\InstanceController;
use App\Http\Controllers\Settings\IntegrationsController;
use App\Http\Controllers\Settings\MailboxController;
use App\Http\Controllers\Settings\MailboxRuleController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Setup\AccountController;
use App\Http\Controllers\Setup\RegistrationController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TrashController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('setup', [AccountController::class, 'create'])->name('setup.account');
    Route::post('setup', [AccountController::class, 'store'])->name('setup.account.store');

    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::get('setup/registration', [RegistrationController::class, 'create'])->name('setup.registration');
    Route::post('setup/registration', [RegistrationController::class, 'store'])->name('setup.registration.store');

    Route::get('/', HomeController::class)->name('home');
    Route::get('inbox', [InboxController::class, 'index'])->name('inbox');
    Route::get('entities/search', EntitySearchController::class)->name('entities.search');
    Route::post('links', [LinkController::class, 'store'])->name('links.store');
    Route::delete('links/{link}', [LinkController::class, 'destroy'])->name('links.destroy');

    Route::get('tasks/{view?}', [TaskController::class, 'index'])->whereIn('view', ['inbox', 'today', 'upcoming', 'all'])->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('tasks/bulk', [TaskController::class, 'bulkUpdate'])->name('tasks.bulk-update');
    Route::delete('tasks/bulk', [TaskController::class, 'bulkDestroy'])->name('tasks.bulk-destroy');
    Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('tasks/{trashedTask}/restore', [TaskController::class, 'restore'])->name('tasks.restore');
    Route::post('tasks/{task}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::get('docs', [DocController::class, 'index'])->name('docs.index');
    Route::get('docs/inbox', [DocController::class, 'inbox'])->name('docs.inbox');
    Route::get('docs/{doc}', [DocController::class, 'show'])->name('docs.show');
    Route::post('docs', [DocController::class, 'store'])->name('docs.store');
    Route::post('docs/{doc}/comments', [DocController::class, 'comment'])->name('docs.comments.store');
    Route::patch('docs/{doc}', [DocController::class, 'update'])->name('docs.update');
    Route::delete('docs/{doc}', [DocController::class, 'destroy'])->name('docs.destroy');
    Route::post('docs/{trashedDoc}/restore', [DocController::class, 'restore'])->name('docs.restore');
    Route::post('docs/{doc}/duplicate', [DocController::class, 'duplicate'])->name('docs.duplicate');
    Route::post('doc-folders', [DocFolderController::class, 'store'])->name('doc-folders.store');
    Route::patch('doc-folders/{folder}', [DocFolderController::class, 'update'])->name('doc-folders.update');
    Route::delete('doc-folders/{folder}', [DocFolderController::class, 'destroy'])->name('doc-folders.destroy');
    Route::post('doc-folders/{trashedFolder}/restore', [DocFolderController::class, 'restore'])->name('doc-folders.restore');

    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/tasks', [ProjectController::class, 'tasks'])->name('projects.tasks');
    Route::get('projects/{project}/mail', [ProjectController::class, 'mail'])->name('projects.mail');
    Route::get('projects/{project}/docs', [ProjectController::class, 'docs'])->name('projects.docs');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('projects/{project}/move', [ProjectController::class, 'move'])->name('projects.move');
    Route::patch('projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    Route::get('mail', [MailController::class, 'index'])->name('mail');
    Route::get('mail/inbox', [MailController::class, 'inbox'])->name('mail.inbox');
    Route::get('mail/mailboxes/{mailbox}', [MailController::class, 'mailbox'])->name('mail.mailbox');
    Route::get('mail/addresses', [MailController::class, 'addresses'])->name('mail.addresses');
    Route::post('mails/send', [MailController::class, 'send'])->name('mails.send');
    Route::delete('mails/{mail}/send', [MailController::class, 'cancelSend'])->name('mails.send.cancel');
    Route::post('mails/{mail}/retry', [MailController::class, 'retrySend'])->name('mails.send.retry');
    Route::post('mails/{mail}/task', [MailController::class, 'createTask'])->name('mails.task');
    Route::get('mails/{mail}/draft', [MailController::class, 'draft'])->name('mails.draft');
    Route::patch('mails', [MailController::class, 'bulkUpdate'])->name('mails.bulk');
    Route::patch('mails/{mail}', [MailController::class, 'update'])->name('mails.update');
    Route::delete('mails/{mail}', [MailController::class, 'destroy'])->name('mails.destroy');
    Route::post('mails/{trashedMail}/restore', [MailController::class, 'restore'])->name('mails.restore');
    Route::post('mails/{mail}/comments', [MailController::class, 'comment'])->name('mails.comments.store');
    Route::get('mails/{mail}/attachments/{attachment}', [MailController::class, 'attachment'])->scopeBindings()->name('mails.attachments.show');
    Route::post('mailboxes/{mailbox}/sync', [MailController::class, 'sync'])->name('mailboxes.sync');
    Route::get('trash', [TrashController::class, 'index'])->name('trash.index');
    Route::delete('trash', [TrashController::class, 'empty'])->name('trash.empty');
    Route::delete('trash/{type}/{id}', [TrashController::class, 'destroy'])->whereIn('type', ['task', 'doc', 'doc_folder', 'mail'])->name('trash.destroy');

    Route::get('tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('tags', [TagController::class, 'store'])->name('tags.store');
    Route::patch('tags/{tag}', [TagController::class, 'update'])->name('tags.update');
    Route::delete('tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

    Route::redirect('settings', 'settings/profile')->name('settings');
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('settings.profile');
    Route::put('settings/preferences', [PreferencesController::class, 'update'])->name('settings.preferences.update');
    Route::get('settings/mailboxes', [MailboxController::class, 'index'])->name('settings.mailboxes');
    Route::post('settings/mailboxes', [MailboxController::class, 'store'])->name('settings.mailboxes.store');
    Route::post('settings/mailboxes/test', [MailboxController::class, 'test'])->name('settings.mailboxes.test');
    Route::patch('settings/mailboxes/{mailbox}', [MailboxController::class, 'update'])->name('settings.mailboxes.update');
    Route::delete('settings/mailboxes/{mailbox}', [MailboxController::class, 'destroy'])->name('settings.mailboxes.destroy');
    Route::scopeBindings()->group(function () {
        Route::get('settings/mailboxes/{mailbox}/rules', [MailboxRuleController::class, 'index'])->name('settings.mailboxes.rules');
        Route::post('settings/mailboxes/{mailbox}/rules', [MailboxRuleController::class, 'store'])->name('settings.mailboxes.rules.store');
        Route::post('settings/mailboxes/{mailbox}/rules/apply', [MailboxRuleController::class, 'apply'])->name('settings.mailboxes.rules.apply');
        Route::patch('settings/mailboxes/{mailbox}/rules/{rule}', [MailboxRuleController::class, 'update'])->name('settings.mailboxes.rules.update');
        Route::delete('settings/mailboxes/{mailbox}/rules/{rule}', [MailboxRuleController::class, 'destroy'])->name('settings.mailboxes.rules.destroy');
        Route::post('settings/mailboxes/{mailbox}/rules/{rule}/move', [MailboxRuleController::class, 'move'])->name('settings.mailboxes.rules.move');
    });
    Route::get('settings/integrations', [IntegrationsController::class, 'index'])->name('settings.integrations');
    Route::delete('settings/integrations/{clientId}', [IntegrationsController::class, 'destroy'])->name('settings.integrations.destroy');
    Route::get('settings/instance', [InstanceController::class, 'edit'])->name('settings.instance');
    Route::put('settings/instance', [InstanceController::class, 'update'])->name('settings.instance.update');
});
