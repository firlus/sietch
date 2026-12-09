<?php

namespace App\Providers;

use App\Models\Comment;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Link;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        JsonResource::withoutWrapping();

        Route::bind('task', fn (string $value) => Task::query()->ownedBy((int) Auth::id())->whereReference($value)->firstOrFail());
        Route::bind('trashedTask', fn (string $value) => Task::onlyTrashed()->ownedBy((int) Auth::id())->whereReference($value)->firstOrFail());
        Route::bind('project', fn (string $value) => Project::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('tag', fn (string $value) => Tag::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('doc', fn (string $value) => Doc::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('trashedDoc', fn (string $value) => Doc::onlyTrashed()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('folder', fn (string $value) => DocFolder::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('trashedFolder', fn (string $value) => DocFolder::onlyTrashed()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('link', fn (string $value) => Link::query()->where('user_id', (int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('mailbox', fn (string $value) => Mailbox::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('mail', fn (string $value) => Mail::query()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('trashedMail', fn (string $value) => Mail::onlyTrashed()->ownedBy((int) Auth::id())->whereKey($value)->firstOrFail());
        Route::bind('comment', fn (string $value) => Comment::query()->where('user_id', Auth::id())->whereKey($value)->firstOrFail());

        Passport::tokensExpireIn(CarbonInterval::days(7));
        Passport::refreshTokensExpireIn(CarbonInterval::days(180));
        Passport::authorizationView(fn (array $parameters) => Inertia::render('oauth/authorize', [
            'client' => ['id' => $parameters['client']->getKey(), 'name' => $parameters['client']->name],
            'scopes' => collect($parameters['scopes'])->map(fn ($scope) => ['id' => $scope->id, 'description' => $scope->description])->values()->all(),
            'state' => $parameters['request']->state,
            'authToken' => $parameters['authToken'],
            'csrfToken' => csrf_token(),
        ])->toResponse($parameters['request']));

        Relation::enforceMorphMap([
            'user' => User::class,
            'project' => Project::class,
            'tag' => Tag::class,
            'task' => Task::class,
            'comment' => Comment::class,
            'doc' => Doc::class,
            'doc_folder' => DocFolder::class,
            'link' => Link::class,
            'mail' => Mail::class,
        ]);
    }
}
