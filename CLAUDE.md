<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `vendor/bin/sail artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>

# Project guidelines (outside the Boost block, survives `boost:update`)

## Commits (mandatory)

- Commit on your own, in small logical steps, as soon as a coherent piece of work is done (a migration with its model, an action with its tests, one UI component). Do not collect a whole feature in one commit, and do not wait to be asked.
- Use gitmoji: one emoji, then a short imperative English summary, e.g. `✨ Add task board view`, `🐛 Fix closure table on project move`, `✅ Add MCP tool tests`, `♻️ Extract project picker`, `💄 Style detail panel`, `🔧 Expose Reverb port in Sail`, `➕ Add laravel/mcp`, `🗃️ Add tasks table`, `📝 Update design system notes`.
- Run Pint and the relevant tests before each commit. Never commit `.env` or other secrets. Push only when asked.
- Version tags follow semantic versioning as `vX.Y.Z` (e.g. `v0.1.0`, `v1.2.3`), always with the leading `v` and all three numbers. Pushing such a tag triggers `.github/workflows/release.yml` (multi-arch image to GHCR + GitHub release); tag only commits on `main` that passed CI.
- After pushing a tag, do not watch or wait for the CI/release runs: report the push and continue with the next piece of work. Only look at a run when the user asks or a failure is reported.

## Design system and UX guide (mandatory)

- The UI/UX source of truth is the Claude artifact **"Sietch" Design System**: https://claude.ai/artifact/YZrQRg5D9mDEoepDcf4e4U (slug `ffa18b9a-82b6-4f5d-aaa6-cb36bd721835`).
- Before building or changing UI, read its `project/README.md` and the relevant `project/guide/*.md` chapters (Prinzipien, Interaktionsmodell, Tastatur, Kontextmenüs, Omni-Search, Layout, Entitäten, Implementierung) and the component cards under `project/components/`. Use `list_files` / `read_file` of the claude-artifacts MCP server.
- In code: tokens are generated into `resources/css/tokens.css` from `project/tokens.json`; the reference component CSS lives unchanged in `resources/css/sietch.css`; app additions go to `resources/css/app-components.css`; React ports of the components live in `resources/js/ui/`. Use only token classes or `var(--…)`, never raw colors.
- Every action is defined once (`resources/js/lib/task-actions.tsx`, `projects.tsx`) and reused by context menu, "…" menu, shortcuts and the command palette; every shortcut goes through `resources/js/lib/shortcuts.ts`.
- When the implementation deliberately deviates from the design system, update the artifact in the same session so it stays the truth (edit the affected `project/` file, then bump `lastChange` in `project/design-system.json`). Current deliberate deviations, already recorded there: projects may have an emoji and a custom hex color; one project per entity (inherited by all ancestors); stage 1 sync model (Inertia pages, optimistic visits, Inertia live props over Reverb) instead of local-first; recurring tasks move to their next date when completed.

## Architecture notes

- All writes go through action classes in `app/Actions/<Domain>`, called by both web controllers and MCP tools (`app/Mcp/Tools`). Actions validate, check ownership, record activity (`HasActivity`, with an `App\Support\Actor` for user vs. agent) and publish `App\Events\EntityChanged` via `App\Support\LiveUpdates`.
- Every new entity type: belongs to at most one project (`BelongsToProject` trait, closure table `project_paths`), gets tags/comments/activity traits, live updates, a section in the project overview, and full MCP tools registered in `App\Mcp\Servers\SietchServer`.

## Sietch tasks (mandatory)

Sietch development is planned and tracked in Sietch itself, on https://sietch.firl.us via the Sietch MCP connector (`mcp__claude_ai_Sietch__*`).

- **Project:** every Sietch development task goes into **Persönliches › Hobbyprojekte › Sietch** (ID `01m9bqmpdfdh8rya6zydtym7a4`).
- **Labels:** exactly one type label, global `feature` or `bugfix`, plus the milestone label of the target version: the project label `vX.Y.0` in the Sietch project (create it there when it does not exist yet, color blue). Backlog ideas get the type label only and status `backlog`.
- **Priority:** `high` for blockers and bugs in production, `medium` by default, `low` for chores.
- **Order:** create tasks in implementation order; each task's "Kontext" names the titles of the tasks it depends on (tasks have no numbers; reference them by title or ULID).
- **Content:** a task must be implementable by an agent that has only the repository and the task. Write the description in German with exactly these sections:

```
## Ziel
One or two sentences: what exists afterwards, and why.

## Kontext
- Where it fits in the milestone; dependencies (task titles) that must be done first.
- Existing code to reuse, with paths (patterns to copy, helpers, components).
- Relevant design-system chapters (artifact `ffa18b9a-82b6-4f5d-aaa6-cb36bd721835`, `project/guide/…`).

## Umsetzung
Concrete steps with file paths, class/method names, table columns with types, routes,
prop shapes, MCP tool names and parameters, edge cases and decisions already made (with reasons).

## Akzeptanzkriterien
- [ ] Checkable statements of behaviour (user and agent view).

## Tests
Test files and cases to write, including failure cases.

## Abschluss
Pint, narrowed tests, `npm run build` when frontend is touched, small gitmoji commits,
then complete the task via `tasks_complete`.
```

- **Working on tasks:** take them in order, set the task to `progress` when starting, add a comment for noteworthy decisions or deviations, and complete it when done.
