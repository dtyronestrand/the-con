# 8. Sync with the Laravel server

**Goal:** sign in, push local changes and pull remote ones, and keep working when the server is away.

## Look at the real server first

The server's code is not in this repository. Everything here comes from how the PHP client talks to it, so check that before you trust it. Replace the address and account with your own:

```bash
curl -s https://your-server.example/api/login -H 'Accept: application/json' -d email=you@example.com -d password=secret
```

```bash
curl -s https://your-server.example/api/services/pull -H 'Accept: application/json' -H 'Authorization: Bearer YOUR_TOKEN'
```

Check these points:

| Question | This guide assumes |
| --- | --- |
| How do booleans arrive? | `true` and `false`, not `1` and `0` |
| Are rows keyed by `uuid`, with `note_uuid` and `category_uuid`? | Yes, as in `SyncChangeApplierTest` |
| Does pushing `updated` create a missing record? | Yes. If not, `ChangeRecorder` must send `created` |
| Does a push need `user_id` in the payload? | No. The PHP client sends it, the new one does not |
| Does a date push work as `2026-09-04`? | Yes |
| What time zone is `since` in? | `America/New_York`, the client's setting in `config/app.php` |

Use a **test account** until you trust your code. A bug here can change real data on all your devices.

## Step 1: the three calls

**`shared/src/commonMain/kotlin/thecon/sync/SyncApi.kt`**

```kotlin
package thecon.sync

import io.ktor.client.HttpClient
import io.ktor.client.call.body
import io.ktor.client.request.accept
import io.ktor.client.request.bearerAuth
import io.ktor.client.request.get
import io.ktor.client.request.parameter
import io.ktor.client.request.post
import io.ktor.client.request.setBody
import io.ktor.client.statement.HttpResponse
import io.ktor.http.ContentType
import io.ktor.http.HttpStatusCode
import io.ktor.http.contentType
import io.ktor.http.isSuccess
import thecon.core.LoginRequest
import thecon.core.LoginResponse
import thecon.core.PullResponse
import thecon.core.PushRequest

sealed interface ApiResult<out T> {
    data class Ok<T>(val value: T) : ApiResult<T>
    data object Unauthorized : ApiResult<Nothing>
    data class Failed(val status: Int) : ApiResult<Nothing>
}

class SyncApi(private val client: HttpClient, private val baseUrl: String) {

    suspend fun login(email: String, password: String): ApiResult<LoginResponse> =
        client.post("$baseUrl/api/login") {
            accept(ContentType.Application.Json)
            contentType(ContentType.Application.Json)
            setBody(LoginRequest(email, password))
        }.toResult { body() }

    suspend fun pull(token: String, since: String?): ApiResult<PullResponse> =
        client.get("$baseUrl/api/services/pull") {
            accept(ContentType.Application.Json)
            bearerAuth(token)
            parameter("since", since)
        }.toResult { body() }

    suspend fun push(token: String, change: PushRequest): ApiResult<Unit> =
        client.post("$baseUrl/api/services/push") {
            accept(ContentType.Application.Json)
            bearerAuth(token)
            contentType(ContentType.Application.Json)
            setBody(change)
        }.toResult { }

    private suspend fun <T> HttpResponse.toResult(read: suspend HttpResponse.() -> T): ApiResult<T> = when {
        status.isSuccess() -> ApiResult.Ok(read())
        status == HttpStatusCode.Unauthorized -> ApiResult.Unauthorized
        else -> ApiResult.Failed(status.value)
    }
}
```

`ApiResult<out T>` covers each outcome that the caller treats differently. `Nothing` is the type with no values, so `Unauthorized` fits an `ApiResult` of anything.

## Step 2: the engine

**`shared/src/commonMain/kotlin/thecon/sync/SyncEngine.kt`**

```kotlin
package thecon.sync

import app.cash.sqldelight.async.coroutines.awaitAsList
import app.cash.sqldelight.async.coroutines.awaitAsOne
import app.cash.sqldelight.async.coroutines.awaitAsOneOrNull
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.datetime.LocalDateTime
import kotlinx.datetime.TimeZone
import kotlinx.datetime.format.char
import kotlinx.datetime.toLocalDateTime
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.decodeFromJsonElement
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import thecon.core.CategoryRow
import thecon.core.NoteRow
import thecon.core.PullResponse
import thecon.core.PushRequest
import thecon.core.ServiceRow
import thecon.core.TaskRow
import thecon.core.WireJson
import thecon.core.isTombstone
import thecon.core.rows
import thecon.core.toCategory
import thecon.core.toLocalKeys
import thecon.core.toNote
import thecon.core.toService
import thecon.core.toTask
import thecon.data.toDb
import thecon.db.TheConDb
import thecon.net.reachServer
import kotlin.time.Clock
import kotlin.time.Duration.Companion.minutes
import kotlin.time.Instant

enum class SyncStatus { Idle, Syncing, SignedOut, Offline, Failed }

private const val TOKEN = "api_token"
private const val LAST_PULL = "last_pull"

class SyncEngine(
    private val db: TheConDb,
    private val api: SyncApi,
    private val serverZone: TimeZone,
    private val clock: Clock = Clock.System,
) {
    private val mutex = Mutex()
    private val _status = MutableStateFlow(SyncStatus.Idle)
    val status: StateFlow<SyncStatus> = _status.asStateFlow()

    suspend fun signIn(email: String, password: String): Boolean {
        val result = reachServer { api.login(email, password) }
        if (result !is ApiResult.Ok) return false
        db.syncQueries.putSetting(TOKEN, result.value.accessToken)
        sync()
        return true
    }

    /** Push first, then pull. The lock stops a timer and a button from syncing at once. */
    suspend fun sync(): SyncStatus = mutex.withLock {
        var outcome = SyncStatus.Idle
        _status.value = SyncStatus.Syncing
        try {
            val token = setting(TOKEN)
            outcome = if (token == null) SyncStatus.SignedOut else push(token) ?: pull(token) ?: SyncStatus.Idle
            if (outcome == SyncStatus.SignedOut) db.syncQueries.deleteSetting(TOKEN)
        } finally {
            _status.value = outcome // Also runs if the coroutine is cancelled halfway.
        }
        outcome
    }

    /** Returns null when it is fine to carry on, or the status that stopped it. */
    private suspend fun push(token: String): SyncStatus? {
        for (entry in db.syncQueries.pending().awaitAsList()) {
            val change = PushRequest(
                table = entry.table_name,
                modelUuid = entry.record_id,
                payload = WireJson.parseToJsonElement(entry.payload).jsonObject,
                action = entry.action,
            )
            when (reachServer { api.push(token, change) }) {
                is ApiResult.Ok -> db.syncQueries.markSent(entry.seq)
                is ApiResult.Unauthorized -> return SyncStatus.SignedOut
                is ApiResult.Failed -> continue // Stays queued. One bad row must not block the rest.
                null -> return SyncStatus.Offline
            }
        }
        return null
    }

    private suspend fun pull(token: String): SyncStatus? {
        // Taken before the request, minus a margin: re-applying a row is harmless, missing one is not.
        val startedAt = clock.now() - 1.minutes
        return when (val result = reachServer { api.pull(token, setting(LAST_PULL)) }) {
            is ApiResult.Ok -> try {
                apply(result.value)
                db.syncQueries.putSetting(LAST_PULL, startedAt.toLaravelTimestamp(serverZone))
                null
            } catch (e: IllegalArgumentException) {
                // A row we could not read. The transaction rolled back, so the next pull retries it.
                println("Could not read the server's changes: $e")
                SyncStatus.Failed
            }
            is ApiResult.Unauthorized -> SyncStatus.SignedOut
            is ApiResult.Failed -> SyncStatus.Failed
            null -> SyncStatus.Offline
        }
    }

    /** Writes straight to the tables, not through ChangeRecorder, so nothing echoes back. */
    private suspend fun apply(response: PullResponse) = db.transaction {
        val now = clock.now()
        response.applyTable("categories", { db.servicesQueries.deleteCategory(it) }) {
            db.servicesQueries.upsertCategory(WireJson.decodeFromJsonElement<CategoryRow>(it).toCategory().toDb())
        }
        response.applyTable("services", { db.servicesQueries.deleteService(it) }) {
            db.servicesQueries.upsertService(WireJson.decodeFromJsonElement<ServiceRow>(it).toService().toDb())
        }
        response.applyTable("notes", { db.notesQueries.deleteById(it) }) {
            db.notesQueries.upsert(WireJson.decodeFromJsonElement<NoteRow>(it).toNote(now).toDb())
        }
        response.applyTable("tasks", { db.tasksQueries.deleteById(it) }) {
            db.tasksQueries.upsert(WireJson.decodeFromJsonElement<TaskRow>(it).toTask(now).toDb())
        }
    }

    private suspend fun PullResponse.applyTable(
        table: String,
        delete: suspend (id: String) -> Unit,
        upsert: suspend (row: JsonObject) -> Unit,
    ) {
        for (pulled in rows(table)) {
            val row = pulled.toLocalKeys()
            val id = row["id"]?.jsonPrimitive?.content ?: continue
            // An unsent local edit is newer than what the server has. Leave it alone.
            if (db.syncQueries.pendingFor(table, id).awaitAsOne() > 0) continue
            if (row.isTombstone) delete(id) else upsert(row)
        }
    }

    private suspend fun setting(key: String): String? = db.syncQueries.getSetting(key).awaitAsOneOrNull()
}

private val LARAVEL_TIMESTAMP = LocalDateTime.Format {
    year(); char('-'); monthNumber(); char('-'); day()
    char(' ')
    hour(); char(':'); minute(); char(':'); second()
}

internal fun Instant.toLaravelTimestamp(zone: TimeZone): String =
    LARAVEL_TIMESTAMP.format(toLocalDateTime(zone))
```

It does the work of `SyncService`, `PushToRemote` and `SyncChangeApplier`, with some changes:

- **Push before pull.** `SyncService` pulls first, so an edit you have not sent can be overwritten by older server data until the next sync.
- **Unsent edits win.** If a push failed, the pull leaves that record alone.
- **The `since` time is taken before the request, with a minute to spare.** The PHP stores the time after applying the changes. Anything saved on the server while that happens is never pulled.
- **`changes` may be `[]`.** PHP can't tell an empty list from an empty map, so "no changes" may arrive as an array. `PullResponse.rows` handles that.
- **Nothing echoes.** Pulled rows are written directly and not through `ChangeRecorder`. This is `saveQuietly()`.
- **The lock.** `Mutex` makes a second sync wait for the first, so nothing is pushed twice at the same time.

If two devices edit the same record while offline, the last one to sync wins. That is also how it works today.

## Step 3: a value that differs by platform

Use `expect` and `actual` when shared code needs something small from each platform. The compiler checks that every target provides it.

**`shared/src/commonMain/kotlin/thecon/Platform.kt`**

```kotlin
package thecon

/** Where the sync server lives during development, as seen from this platform. */
expect val defaultServerUrl: String
```

Create one file per platform, in `jvmMain`, `iosMain` and `wasmJsMain`, all like this one:

**`shared/src/jvmMain/kotlin/thecon/Platform.jvm.kt`**

```kotlin
package thecon

actual val defaultServerUrl: String = "http://localhost:8080"
```

Android is different. You can leave this file until chapter 9:

**`shared/src/androidMain/kotlin/thecon/Platform.android.kt`**

```kotlin
package thecon

/** Inside the emulator, `localhost` is the phone. 10.0.2.2 is the computer running it. */
actual val defaultServerUrl: String = "http://10.0.2.2:8080"
```

Name the others `Platform.ios.kt` and `Platform.wasmJs.kt`. These addresses fit the Ktor server from chapter 10. To use the Laravel server now, put its address in all four. Use `https` for anything that is not on your own machine.

## Step 4: signing in

**`shared/src/commonMain/kotlin/thecon/ui/SignInPanel.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.text.input.rememberTextFieldState
import androidx.compose.material3.OutlinedSecureTextField
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewModelScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import thecon.sync.SyncEngine

enum class SignInState { Ready, Busy, Failed }

class SignInViewModel(private val sync: SyncEngine) : ViewModel() {
    private val _state = MutableStateFlow(SignInState.Ready)
    val state: StateFlow<SignInState> = _state.asStateFlow()

    fun signIn(email: String, password: String) {
        viewModelScope.launch {
            _state.value = SignInState.Busy
            _state.value = if (sync.signIn(email, password)) SignInState.Ready else SignInState.Failed
        }
    }
}

@Composable
fun SignInPanel(viewModel: SignInViewModel) {
    val state by viewModel.state.collectAsStateWithLifecycle()
    var email by remember { mutableStateOf("") }
    val password = rememberTextFieldState()

    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Text("Signed out of the sync server. Changes are only saved on this device.", color = Lcars.Warn)
        OutlinedTextField(email, { email = it }, label = { Text("Email") }, singleLine = true)
        OutlinedSecureTextField(password, label = { Text("Password") })
        if (state == SignInState.Failed) {
            Text("Could not sign in. Check your details and connection.", color = Lcars.Warn)
        }
        BlockButton(
            label = "Sign in",
            enabled = state != SignInState.Busy,
            color = Lcars.Action,
            onClick = { viewModel.signIn(email, password.text.toString()) },
        )
    }
}
```

**Why a ViewModel for such a small form?** A composable can start coroutines itself with `rememberCoroutineScope()`, and the first version of this sample did. It signed in, the status changed to `Syncing`, the panel left the screen, and its scope was cancelled along with the sync it had just started. The app then showed no tasks and no error. Work that must outlive a piece of UI belongs in a ViewModel.

The password field uses a `TextFieldState`, a newer style in which the field owns its text. The older way of hiding a password is deprecated.

The token is stored as plain text in SQLite, as it is today. That is fine while learning. Before others use the app, move it to the Android Keystore and the iOS Keychain.

## Step 5: the finished container and app

**`shared/src/commonMain/kotlin/thecon/AppContainer.kt`**

```kotlin
package thecon

import kotlinx.coroutines.delay
import kotlinx.datetime.TimeZoneContext
import kotlinx.datetime.todayIn
import thecon.data.ChangeRecorder
import thecon.data.DriverFactory
import thecon.data.NoteRepository
import thecon.data.SqlTaskRepository
import thecon.data.TaskRepository
import thecon.data.openDatabase
import thecon.data.runRollover
import thecon.db.TheConDb
import thecon.net.createHttpClient
import thecon.sync.SyncApi
import thecon.sync.SyncEngine
import thecon.weather.WeatherApi
import kotlin.time.Clock
import kotlin.time.Duration.Companion.minutes

/** Every long-lived object in the app, built once and wired together by hand. */
class AppContainer(private val db: TheConDb) {
    private val recorder = ChangeRecorder(db)
    private val http = createHttpClient()

    val tasks: TaskRepository = SqlTaskRepository(db, recorder)
    val notes = NoteRepository(db, tasks, recorder)
    val weather = WeatherApi(http, userAgent = "TheCon/1.0 (your-contact@example.com)")
    val sync = SyncEngine(
        db = db,
        api = SyncApi(http, defaultServerUrl),
        serverZone = TimeZoneContext.System.get("America/New_York"),
    )

    /** Runs until the caller's scope is cancelled. Replaces the Laravel scheduler. */
    suspend fun runBackgroundWork() {
        while (true) {
            runRollover(db, Clock.System.todayIn(TimeZoneContext.System.currentTimeZone()))
            sync.sync()
            delay(5.minutes)
        }
    }

    companion object {
        suspend fun create(drivers: DriverFactory) = AppContainer(openDatabase(drivers.create()))
    }
}
```

`runBackgroundWork` replaces `routes/console.php`. It looks like an endless loop, but `delay` is where it waits, and also where it stops when the scope is cancelled.

**`shared/src/commonMain/kotlin/thecon/ui/App.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import thecon.AppContainer
import thecon.data.DriverFactory
import thecon.sync.SyncStatus

enum class Section(val code: String, val title: String) {
    Todo("01", "To do"), Notes("02", "Notes"), Weather("03", "Weather")
}

/** Opens the database once and keeps it through an Android rotation. */
class AppViewModel(drivers: DriverFactory) : ViewModel() {
    private val _container = MutableStateFlow<AppContainer?>(null)
    val container: StateFlow<AppContainer?> = _container.asStateFlow()

    init {
        viewModelScope.launch {
            val container = AppContainer.create(drivers)
            _container.value = container
            container.runBackgroundWork()
        }
    }
}

/** What every platform's entry point calls. */
@Composable
fun AppRoot(drivers: DriverFactory) {
    val appViewModel = viewModel { AppViewModel(drivers) }
    val container by appViewModel.container.collectAsStateWithLifecycle()
    TheConTheme {
        container?.let { App(it) }
    }
}

@Composable
fun App(container: AppContainer) {
    var section by rememberSaveable { mutableStateOf(Section.Todo) }
    val syncStatus by container.sync.status.collectAsStateWithLifecycle()

    ConsoleFrame(
        title = section.title,
        code = section.code,
        rail = {
            Section.entries.forEach {
                RailItem(it.title, onClick = { section = it }, code = it.code, current = it == section)
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            when (syncStatus) {
                SyncStatus.SignedOut -> SignInPanel(viewModel { SignInViewModel(container.sync) })
                SyncStatus.Offline -> Text("Sync server offline", color = Lcars.Warn)
                SyncStatus.Failed -> Text("Sync failed", color = Lcars.Warn)
                SyncStatus.Idle, SyncStatus.Syncing -> Unit
            }
            when (section) {
                Section.Todo -> PlannerScreen(viewModel { PlannerViewModel(container.tasks) })
                Section.Notes -> NotesScreen(viewModel { NotesViewModel(container.notes) })
                Section.Weather -> WeatherScreen(viewModel { WeatherViewModel(container.weather) })
            }
        }
    }
}
```

If you did the services exercise, add your section back here.

## Step 6: tests

These are `SyncChangeApplierTest` and `PushToRemoteTest` in Kotlin.

**`shared/src/jvmTest/kotlin/thecon/SyncEngineTest.kt`**

```kotlin
package thecon

import app.cash.sqldelight.async.coroutines.awaitAsList
import app.cash.sqldelight.async.coroutines.awaitAsOneOrNull
import io.ktor.client.HttpClient
import io.ktor.client.engine.mock.MockEngine
import io.ktor.client.engine.mock.MockRequestHandleScope
import io.ktor.client.engine.mock.respond
import io.ktor.client.request.HttpResponseData
import io.ktor.http.HttpHeaders
import io.ktor.http.HttpStatusCode
import io.ktor.http.headersOf
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.test.runTest
import kotlinx.datetime.LocalDate
import kotlinx.datetime.TimeZoneContext
import thecon.core.Task
import thecon.data.SqlTaskRepository
import thecon.net.createHttpClient
import thecon.sync.SyncApi
import thecon.sync.SyncEngine
import thecon.sync.SyncStatus
import java.io.IOException
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertNull
import kotlin.test.assertTrue

class SyncEngineTest {
    private val db = testDatabase()
    private val tasks = SqlTaskRepository(db, clock = FixedClock)
    private val task = Task(id = "t1", name = "local", createdAt = FixedClock.now())

    /** What the fake server does. Each test changes these. */
    private var changes = "[]"
    private var pushStatus = HttpStatusCode.OK
    private var pullStatus = HttpStatusCode.OK
    private var online = true
    private var lastSince: String? = null

    private val client = HttpClient(
        MockEngine { request ->
            if (!online) throw IOException("No network")
            when (request.url.encodedPath) {
                "/api/login" -> json("""{"access_token":"secret"}""")
                "/api/services/push" -> json("{}", pushStatus)
                else -> {
                    lastSince = request.url.parameters["since"]
                    json("""{"changes":$changes}""", pullStatus)
                }
            }
        },
    )
    private val engine = SyncEngine(
        db = db,
        api = SyncApi(createHttpClient(client), "http://server.test"),
        serverZone = TimeZoneContext.System.get("America/New_York"),
        clock = FixedClock,
    )

    private fun MockRequestHandleScope.json(
        body: String,
        status: HttpStatusCode = HttpStatusCode.OK,
    ): HttpResponseData = respond(body, status, headersOf(HttpHeaders.ContentType, "application/json"))

    private suspend fun pendingCount() = db.syncQueries.pending().awaitAsList().size

    @Test
    fun signingInSendsWhatWasQueued() = runTest {
        tasks.save(task)
        assertEquals(SyncStatus.SignedOut, engine.sync())

        assertTrue(engine.signIn("me@example.com", "password"))

        assertEquals(SyncStatus.Idle, engine.status.value)
        assertEquals(0, pendingCount())
    }

    @Test
    fun aPulledTaskIsSavedButNotSentBack() = runTest {
        changes = """{"tasks":[{"uuid":"t2","name":"remote","note_uuid":"n1","done":false,
            "due_date":"2026-09-04T04:00:00.000000Z","sub_tasks":[],"deleted_at":null}]}"""

        engine.signIn("me@example.com", "password")

        val pulled = tasks.tasks.first().single()
        assertEquals("n1", pulled.noteId)
        assertEquals(LocalDate(2026, 9, 4), pulled.dueDate)
        assertEquals(0, pendingCount())
    }

    @Test
    fun theSecondPullOnlyAsksForNewChanges() = runTest {
        engine.signIn("me@example.com", "password")
        assertNull(lastSince)

        engine.sync()
        assertEquals("2026-09-02 07:59:00", lastSince)
    }

    @Test
    fun anUnsentEditIsNotOverwritten() = runTest {
        engine.signIn("me@example.com", "password")
        tasks.save(task)
        pushStatus = HttpStatusCode.UnprocessableEntity
        changes = """{"tasks":[{"uuid":"t1","name":"remote"}]}"""

        engine.sync()

        assertEquals("local", tasks.tasks.first().single().name)
        assertEquals(1, pendingCount())
    }

    @Test
    fun aRowThatCannotBeReadRollsBackTheWholePull() = runTest {
        changes = """{"categories":[{"uuid":"c1","name":"Fine"}],"tasks":[{"uuid":"no-name"}]}"""

        engine.signIn("me@example.com", "password")

        assertEquals(SyncStatus.Failed, engine.status.value)
        assertTrue(db.servicesQueries.selectCategories().awaitAsList().isEmpty())
    }

    @Test
    fun beingOfflineKeepsTheTokenAndBeingRejectedDropsIt() = runTest {
        engine.signIn("me@example.com", "password")

        online = false
        assertEquals(SyncStatus.Offline, engine.sync())
        assertEquals("secret", db.syncQueries.getSetting("api_token").awaitAsOneOrNull())

        online = true
        pullStatus = HttpStatusCode.Unauthorized
        assertEquals(SyncStatus.SignedOut, engine.sync())
        assertNull(db.syncQueries.getSetting("api_token").awaitAsOneOrNull())
    }
}
```

## Checkpoint

```bash
./gradlew :shared:jvmTest :desktopApp:run
```

Sign in with the test account. Check both directions with the old app, then turn off your network, make a change, turn it back on and wait for the next sync.

## Exercises

1. Syncing every five minutes is slow. Trigger a sync shortly after the outbox grows: turn `pending` into a flow, `debounce` it, and call `sync()`. Make sure a failing push does not cause an endless loop.
2. Add sign out and factory reset. Decide what happens to unsent changes, and tell the user.
3. Let the user type the server address, and keep it in `settings`.
4. Write a test that a tombstone deletes a local record.

Next: [Android, iOS and the web](09-platforms.md).
