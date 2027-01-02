# Rewriting The Con in Kotlin Multiplatform

This guide takes you from no Kotlin to a working rewrite of this app on Android, iOS, desktop and web, with a Kotlin sync server at the end. You write the code. Each chapter explains what to build and why, gives you code to start from, and ends with a checkpoint you can run.

## What you are rewriting

The Con looks like a web app, but it is really an offline-first client: it keeps its own SQLite database and syncs with a separate Laravel server that is not in this repository. NativePHP ships a whole PHP runtime inside the mobile app to make that work.

In Kotlin the same code runs natively on each device. There is no local web server, no HTTP between your screens and your own database, and no PHP on the phone.

| Today | In Kotlin | Chapter |
| --- | --- | --- |
| Eloquent models, `resources/js/types` | Data classes in `core` | 2 |
| `Planner.vue` computed columns, `quickCapture()`, note filters | Plain functions in `core` | 2 |
| Vue components, `lcars.css` | Composables | 3 |
| `ref`, `computed`, Inertia props | `StateFlow` in a ViewModel | 4 |
| Migrations, Eloquent queries | SQLDelight `.sq` files | 5 |
| `SyncObserver`, `sync_queue` | `ChangeRecorder`, `outbox` table | 5 |
| `NoteController`, `TaskController` | Repositories | 5, 6 |
| `WeatherController`, `Http::get()` | Ktor client | 7 |
| `SyncService`, `PushToRemote`, `SyncChangeApplier` | `SyncEngine` | 8 |
| `routes/console.php` schedule | A coroutine loop | 6, 8 |
| NativePHP | Four small app modules | 9 |
| The separate Laravel server | Ktor server | 10 |

Nothing replaces the controllers, routes, Inertia or Wayfinder. They exist to carry data between a browser and PHP, and that gap is gone.

## The shape of the new project

```text
kmp/
  core/         Models, rules and the sync wire format. Pure Kotlin.
  shared/       Database, network, ViewModels and the whole UI.
  desktopApp/   Opens a window.
  androidApp/   Opens an Activity.
  iosApp/       An Xcode project that shows the shared UI.
  webApp/       Draws into a browser page.
  server/       The Ktor sync server. Uses core, not shared.
```

`core` is separate from `shared` so that the server can use your models without pulling in a UI toolkit.

## Decisions this guide makes

- **Compose Multiplatform for the UI on all four platforms.** You learn one UI toolkit. The LCARS design does not try to look native anyway.
- **SQLDelight for the database.** You write SQL and it generates Kotlin, which suits someone who already has the tables. It also has a driver for all four targets.
- **No dependency injection framework.** You wire objects together by hand in one class, so you can see what such a framework would do for you.
- **Desktop is your daily target.** It starts quickly and needs no emulator. The other targets compile along the way, which catches mistakes, and you run them in chapter 9.
- **One account, on the server.** Today there is a local account plus a server token. The new app only signs in to the server, so the local registration, password reset and two-factor pages are not ported.

## Chapters

1. [Set up the project](01-setup.md)
2. [Kotlin through your own models](02-kotlin-and-core.md)
3. [Draw the planner with Compose](03-compose-ui.md)
4. [ViewModels, coroutines and flows](04-viewmodels-and-flows.md)
5. [Store tasks in SQLite](05-database.md)
6. [Notes, services and nightly jobs](06-notes-and-services.md)
7. [Weather: calling an HTTP API](07-weather.md)
8. [Sync with the Laravel server](08-sync.md)
9. [Run it on Android, iOS and the web](09-platforms.md)
10. [Replace the server with Ktor](10-server.md)

Do them in order. Each one builds on the files from the one before.

## How to use it

- Put the new project in a `kmp/` folder next to `app/`, so the PHP is there to compare with.
- Paste the build files, but type the Kotlin yourself, at least up to chapter 6. The compiler errors you cause are a large part of the lesson.
- Let IntelliJ add imports for you (Alt+Enter). They are in the samples so you can check which one is right when two have the same name.
- Commit at each checkpoint. Ask Claude to review the commit, and say which chapter it is for.
- Try the exercises before the next chapter. Some later screens assume you did them, and say so.

## What has been tested

The code blocks were extracted from these pages into a real project, which was then built with the versions in chapter 1. The project was also built as it stands at the end of chapters 3, 4 and 5.

| Part | Result |
| --- | --- |
| `core`, `shared`, `server` | Compiled, all tests pass |
| Desktop | Packaged and started on Linux |
| Web | Run in Chromium against the Ktor server. A task and a note made in one browser arrived in another |
| iOS | The Kotlin code compiles. The Xcode steps and the Swift code were **not** run, because that needs a Mac |
| Android | **Not compiled.** `androidApp`, `Driver.android.kt`, `Platform.android.kt` and the `android` block may need small fixes |
| Your Laravel server | **Not contacted.** Chapter 8 lists what to check |
| The live weather services | **Not called.** The test uses made-up responses |
