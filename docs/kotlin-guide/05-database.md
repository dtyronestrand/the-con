# 5. Store tasks in SQLite

**Goal:** tasks survive a restart, and every change is queued for the server.

## Why SQLDelight

You write SQL in `.sq` files. SQLDelight checks it while compiling and generates a typed Kotlin function for each query. A misspelled column is a compile error.

It is the opposite of Eloquent: no models that save themselves, no lazy relations and no events. That matters here. Look at two places in the PHP:

- `ClearTodayDueDates` runs `->update(['due_date' => null])` on a query.
- `NoteController::destroy` runs `$note->tasks()->update(['note_id' => null])`.

Mass updates do not fire Eloquent model events, so `SyncObserver` never sees them and **those changes are never pushed to the server**. This chapter makes that impossible, by having one class do every write.

## Step 1: add the library

In `shared/build.gradle.kts`, add the plugin, its dependencies and this block. Chapter 9 shows the finished file, with a comment on each line that says which chapter it belongs to.

```kotlin
sqldelight {
    databases {
        create("TheConDb") {
            packageName.set("thecon.db")
            generateAsync.set(true)
        }
    }
}
```

`generateAsync` makes the queries suspend functions. The browser can only reach SQLite through a background worker, so waiting is unavoidable there. Turning it on now saves you changing every query in chapter 9.

Also add the serialization plugin now. You need it in step 3.

## Step 2: the tables

Each file holds a table and its named queries. They are your migrations, with the later fixes folded in.

**`shared/src/commonMain/sqldelight/thecon/db/Tasks.sq`**

```sql
import kotlin.Boolean;
import kotlin.collections.List;
import kotlin.time.Instant;
import kotlinx.datetime.LocalDate;
import thecon.core.SubTask;

CREATE TABLE tasks (
    id TEXT NOT NULL PRIMARY KEY,
    name TEXT NOT NULL,
    notes TEXT,
    done INTEGER AS Boolean NOT NULL DEFAULT 0,
    due_date TEXT AS LocalDate,
    sub_tasks TEXT AS List<SubTask> NOT NULL,
    note_id TEXT,
    calendar_id TEXT,
    created_at TEXT AS Instant NOT NULL
);

selectAll:
SELECT * FROM tasks ORDER BY created_at;

selectByNote:
SELECT * FROM tasks WHERE note_id = ? ORDER BY created_at;

upsert:
INSERT OR REPLACE INTO tasks VALUES ?;

deleteById:
DELETE FROM tasks WHERE id = ?;
```

`AS LocalDate` tells SQLDelight which Kotlin type you want. SQLite only stores text and numbers, so you supply the conversion in step 4. This is `$casts`.

**`shared/src/commonMain/sqldelight/thecon/db/Notes.sq`**

```sql
import kotlin.Boolean;
import kotlin.String;
import kotlin.collections.List;
import kotlin.time.Instant;
import thecon.core.DemotedTask;

CREATE TABLE notes (
    id TEXT NOT NULL PRIMARY KEY,
    title TEXT,
    content TEXT NOT NULL DEFAULT '',
    color TEXT NOT NULL,
    tags TEXT AS List<String> NOT NULL,
    pinned INTEGER AS Boolean NOT NULL DEFAULT 0,
    archived INTEGER AS Boolean NOT NULL DEFAULT 0,
    demoted_tasks TEXT AS List<DemotedTask> NOT NULL,
    created_at TEXT AS Instant NOT NULL
);

selectAll:
SELECT * FROM notes ORDER BY created_at DESC;

selectById:
SELECT * FROM notes WHERE id = ?;

upsert:
INSERT OR REPLACE INTO notes VALUES ?;

deleteById:
DELETE FROM notes WHERE id = ?;
```

**`shared/src/commonMain/sqldelight/thecon/db/Services.sq`**

```sql
CREATE TABLE categories (
    id TEXT NOT NULL PRIMARY KEY,
    name TEXT NOT NULL
);

CREATE TABLE services (
    id TEXT NOT NULL PRIMARY KEY,
    name TEXT NOT NULL,
    url TEXT,
    icon TEXT,
    category_id TEXT
);

selectCategories:
SELECT * FROM categories ORDER BY name;

selectCategoryByName:
SELECT * FROM categories WHERE name = ?;

upsertCategory:
INSERT OR REPLACE INTO categories VALUES ?;

deleteCategory:
DELETE FROM categories WHERE id = ?;

selectServices:
SELECT * FROM services ORDER BY name;

upsertService:
INSERT OR REPLACE INTO services VALUES ?;

deleteService:
DELETE FROM services WHERE id = ?;
```

**`shared/src/commonMain/sqldelight/thecon/db/Sync.sq`**

```sql
CREATE TABLE outbox (
    seq INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
    table_name TEXT NOT NULL,
    record_id TEXT NOT NULL,
    action TEXT NOT NULL,
    payload TEXT NOT NULL
);

CREATE TABLE settings (
    key TEXT NOT NULL PRIMARY KEY,
    value TEXT NOT NULL
);

enqueue:
INSERT INTO outbox (table_name, record_id, action, payload) VALUES (?, ?, ?, ?);

pending:
SELECT * FROM outbox ORDER BY seq;

pendingFor:
SELECT COUNT(*) FROM outbox WHERE table_name = ? AND record_id = ?;

markSent:
DELETE FROM outbox WHERE seq = ?;

getSetting:
SELECT value FROM settings WHERE key = ?;

putSetting:
INSERT OR REPLACE INTO settings VALUES (?, ?);

deleteSetting:
DELETE FROM settings WHERE key = ?;
```

The `outbox` is your `sync_queue`, and `settings` is `app_settings`. Sent rows are deleted instead of being marked, so the outbox only ever holds work that is left to do.

Not ported: `saved_locations`, which was a cache of weather addresses, and `tags` with `note_tag`, which nothing uses.

## Step 3: the wire format

The outbox stores what will be sent, so you need the JSON shape now. It goes in `core`, because the server in chapter 10 uses it too.

**`core/src/commonMain/kotlin/thecon/core/Wire.kt`**

```kotlin
package thecon.core

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject

val WireJson = Json {
    ignoreUnknownKeys = true
    encodeDefaults = true
    coerceInputValues = true
}

@Serializable
data class LoginRequest(val email: String, val password: String)

@Serializable
data class LoginResponse(@SerialName("access_token") val accessToken: String)

/** `changes` is a JsonElement because PHP encodes an empty map as `[]`, not `{}`. */
@Serializable
data class PullResponse(val changes: JsonElement = JsonObject(emptyMap()))

@Serializable
data class PushRequest(
    val table: String,
    @SerialName("model_uuid") val modelUuid: String,
    val payload: JsonObject,
    val action: String,
)
```

**`core/src/commonMain/kotlin/thecon/core/WireRows.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.LocalDate
import kotlinx.serialization.KSerializer
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.descriptors.PrimitiveKind
import kotlinx.serialization.descriptors.PrimitiveSerialDescriptor
import kotlinx.serialization.encoding.Decoder
import kotlinx.serialization.encoding.Encoder
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlin.time.Instant

/** Laravel sends a `date` column as `2026-09-04T04:00:00.000000Z`. Only the day matters. */
object LaravelDate : KSerializer<LocalDate> {
    override val descriptor = PrimitiveSerialDescriptor("LaravelDate", PrimitiveKind.STRING)
    override fun serialize(encoder: Encoder, value: LocalDate) = encoder.encodeString(value.toString())
    override fun deserialize(decoder: Decoder): LocalDate = LocalDate.parse(decoder.decodeString().take(10))
}

@Serializable
data class TaskRow(
    val id: String,
    val name: String,
    val notes: String? = null,
    val done: Boolean = false,
    @SerialName("due_date") @Serializable(LaravelDate::class) val dueDate: LocalDate? = null,
    @SerialName("sub_tasks") val subTasks: List<SubTask>? = null,
    @SerialName("note_id") val noteId: String? = null,
    @SerialName("calendar_id") val calendarId: String? = null,
    @SerialName("created_at") val createdAt: Instant? = null,
)

fun Task.toRow() = TaskRow(id, name, notes, done, dueDate, subTasks, noteId, calendarId, createdAt)

fun TaskRow.toTask(now: Instant) =
    Task(id, name, notes, done, dueDate, subTasks.orEmpty(), noteId, calendarId, createdAt ?: now)

@Serializable
data class NoteRow(
    val id: String,
    val title: String? = null,
    val content: String? = null,
    val color: String = "#0056c5",
    val tags: List<String>? = null,
    val pinned: Boolean = false,
    val archived: Boolean = false,
    @SerialName("demoted_tasks") val demotedTasks: List<DemotedTask>? = null,
    @SerialName("created_at") val createdAt: Instant? = null,
)

fun Note.toRow() = NoteRow(id, title, content, color, tags, pinned, archived, demotedTasks, createdAt)

fun NoteRow.toNote(now: Instant) = Note(
    id, title, content.orEmpty(), color, tags.orEmpty(), pinned, archived, demotedTasks.orEmpty(), createdAt ?: now,
)

@Serializable
data class CategoryRow(val id: String, val name: String)

@Serializable
data class ServiceRow(
    val id: String,
    val name: String,
    val url: String? = null,
    val icon: String? = null,
    @SerialName("category_id") val categoryId: String? = null,
)

fun Category.toRow() = CategoryRow(id, name)
fun CategoryRow.toCategory() = Category(id, name)
fun Service.toRow() = ServiceRow(id, name, url, icon, categoryId)
fun ServiceRow.toService() = Service(id, name, url, icon, categoryId)

private val PULL_TO_LOCAL = mapOf("uuid" to "id", "note_uuid" to "note_id", "category_uuid" to "category_id")

/** The server calls a record's key `uuid` when you pull it and `id` when you push it. */
fun JsonObject.toLocalKeys(): JsonObject = JsonObject(
    filterKeys { key -> key !in PULL_TO_LOCAL.values }
        .mapKeys { (key, _) -> PULL_TO_LOCAL[key] ?: key },
)

val JsonObject.isTombstone: Boolean
    get() = this["deleted_at"].let { it != null && it != JsonNull }

fun PullResponse.rows(table: String): List<JsonObject> =
    ((changes as? JsonObject)?.get(table) as? Iterable<*>)?.filterIsInstance<JsonObject>().orEmpty()

/** The opposite of [toLocalKeys]: how the server shapes a stored record for a pull. */
fun JsonObject.toPullKeys(): JsonObject {
    val localToPull = PULL_TO_LOCAL.entries.associate { (pull, local) -> local to pull }
    return JsonObject(mapKeys { (key, _) -> localToPull[key] ?: key })
}
```

**Why have both `Task` and `TaskRow`?** `TaskRow` mirrors what the server sends, with its snake_case names, missing fields and odd dates. `Task` is what your app wants to work with. If the server's format changes, you change one file.

`LaravelDate` is a custom serializer. Laravel turns the date `2026-09-04` into midnight in its own time zone and sends that moment in UTC. Only the first ten characters are of use.

## Step 4: open the database

**`shared/src/commonMain/kotlin/thecon/data/Database.kt`**

```kotlin
package thecon.data

import app.cash.sqldelight.ColumnAdapter
import app.cash.sqldelight.db.SqlDriver
import kotlinx.datetime.LocalDate
import kotlinx.serialization.KSerializer
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.builtins.serializer
import thecon.core.DemotedTask
import thecon.core.SubTask
import thecon.core.WireJson
import thecon.db.Notes
import thecon.db.Tasks
import thecon.db.TheConDb
import kotlin.time.Instant

/** Each platform opens SQLite differently, so each entry point passes in its own. */
fun interface DriverFactory {
    suspend fun create(): SqlDriver
}

private fun <T : Any> textAdapter(decode: (String) -> T, encode: (T) -> String) =
    object : ColumnAdapter<T, String> {
        override fun decode(databaseValue: String): T = decode(databaseValue)
        override fun encode(value: T): String = encode(value)
    }

private fun <T> jsonListAdapter(element: KSerializer<T>): ColumnAdapter<List<T>, String> {
    val serializer = ListSerializer(element)
    return textAdapter(
        decode = { WireJson.decodeFromString(serializer, it) },
        encode = { WireJson.encodeToString(serializer, it) },
    )
}

private val dateAdapter = textAdapter(LocalDate::parse, LocalDate::toString)
private val instantAdapter = textAdapter(Instant::parse, Instant::toString)

fun openDatabase(driver: SqlDriver) = TheConDb(
    driver = driver,
    tasksAdapter = Tasks.Adapter(
        due_dateAdapter = dateAdapter,
        sub_tasksAdapter = jsonListAdapter(SubTask.serializer()),
        created_atAdapter = instantAdapter,
    ),
    notesAdapter = Notes.Adapter(
        tagsAdapter = jsonListAdapter(String.serializer()),
        demoted_tasksAdapter = jsonListAdapter(DemotedTask.serializer()),
        created_atAdapter = instantAdapter,
    ),
)
```

`<T : Any>` is a **generic**, as in TypeScript, with the rule that `T` can't be nullable.

`DriverFactory` is how you handle a platform difference: an interface in shared code, one implementation per platform, and the entry point passes in the right one. Here are desktop and Android. The Android file is not compiled until you add that target in chapter 9, so you can also leave it until then:

**`shared/src/jvmMain/kotlin/thecon/Driver.jvm.kt`**

```kotlin
package thecon

import app.cash.sqldelight.async.coroutines.synchronous
import app.cash.sqldelight.db.SqlDriver
import app.cash.sqldelight.driver.jdbc.sqlite.JdbcSqliteDriver
import thecon.data.DriverFactory
import thecon.db.TheConDb
import java.io.File
import java.util.Properties

class JvmDriverFactory : DriverFactory {
    override suspend fun create(): SqlDriver {
        val folder = File(System.getProperty("user.home"), ".the-con").apply { mkdirs() }
        return JdbcSqliteDriver("jdbc:sqlite:$folder/thecon.db", Properties(), TheConDb.Schema.synchronous())
    }
}
```

**`shared/src/androidMain/kotlin/thecon/Driver.android.kt`**

```kotlin
package thecon

import android.content.Context
import app.cash.sqldelight.async.coroutines.synchronous
import app.cash.sqldelight.db.SqlDriver
import app.cash.sqldelight.driver.android.AndroidSqliteDriver
import thecon.data.DriverFactory
import thecon.db.TheConDb

class AndroidDriverFactory(private val context: Context) : DriverFactory {
    override suspend fun create(): SqlDriver =
        AndroidSqliteDriver(TheConDb.Schema.synchronous(), context, "thecon.db")
}
```

SQLDelight generated a class for each table. These functions convert between those and your models:

**`shared/src/commonMain/kotlin/thecon/data/Mappers.kt`**

```kotlin
package thecon.data

import thecon.core.Category
import thecon.core.Note
import thecon.core.Service
import thecon.core.Task
import thecon.db.Categories
import thecon.db.Notes
import thecon.db.Services
import thecon.db.Tasks

fun Tasks.toModel() = Task(id, name, notes, done, due_date, sub_tasks, note_id, calendar_id, created_at)
fun Task.toDb() = Tasks(id, name, notes, done, dueDate, subTasks, noteId, calendarId, createdAt)

fun Notes.toModel() = Note(id, title, content, color, tags, pinned, archived, demoted_tasks, created_at)
fun Note.toDb() = Notes(id, title, content, color, tags, pinned, archived, demotedTasks, createdAt)

fun Categories.toModel() = Category(id, name)
fun Category.toDb() = Categories(id, name)

fun Services.toModel() = Service(id, name, url, icon, category_id)
fun Service.toDb() = Services(id, name, url, icon, categoryId)
```

## Step 5: one class for every write

**`shared/src/commonMain/kotlin/thecon/data/ChangeRecorder.kt`**

```kotlin
package thecon.data

import app.cash.sqldelight.async.coroutines.awaitAsList
import app.cash.sqldelight.async.coroutines.awaitAsOneOrNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.encodeToJsonElement
import kotlinx.serialization.json.jsonObject
import thecon.core.Category
import thecon.core.Note
import thecon.core.Service
import thecon.core.Task
import thecon.core.WireJson
import thecon.core.toRow
import thecon.db.TheConDb

/**
 * The only code that writes user changes. Every write is paired with an outbox
 * entry, so nothing can change locally without being queued for the server.
 * Call it inside `db.transaction { }`.
 */
class ChangeRecorder(private val db: TheConDb) {

    suspend fun save(task: Task) {
        db.tasksQueries.upsert(task.toDb())
        enqueue("tasks", task.id, "updated", encode(task.toRow()))
    }

    suspend fun delete(task: Task) {
        db.tasksQueries.deleteById(task.id)
        enqueue("tasks", task.id, "deleted", encode(task.toRow()))
    }

    suspend fun save(note: Note) {
        db.notesQueries.upsert(note.toDb())
        enqueue("notes", note.id, "updated", encode(note.toRow()))
    }

    suspend fun delete(note: Note) {
        db.notesQueries.deleteById(note.id)
        enqueue("notes", note.id, "deleted", encode(note.toRow()))
    }

    suspend fun save(category: Category) {
        db.servicesQueries.upsertCategory(category.toDb())
        enqueue("categories", category.id, "updated", encode(category.toRow()))
    }

    suspend fun save(service: Service) {
        db.servicesQueries.upsertService(service.toDb())
        enqueue("services", service.id, "updated", encode(service.toRow()))
    }

    suspend fun delete(service: Service) {
        db.servicesQueries.deleteService(service.id)
        enqueue("services", service.id, "deleted", encode(service.toRow()))
    }

    suspend fun note(id: String?): Note? =
        id?.let { db.notesQueries.selectById(it).awaitAsOneOrNull()?.toModel() }

    suspend fun tasksOf(note: Note): List<Task> =
        db.tasksQueries.selectByNote(note.id).awaitAsList().map { it.toModel() }

    private suspend fun enqueue(table: String, id: String, action: String, payload: JsonObject) {
        db.syncQueries.enqueue(table, id, action, payload.toString())
    }

    private inline fun <reified T> encode(row: T): JsonObject =
        WireJson.encodeToJsonElement(row).jsonObject
}
```

- Every function writes the row **and** the outbox entry. Called inside a transaction, either both happen or neither does.
- It always says `updated`, never `created`. The client can't always know whether the server has seen a record, so the server should treat both as "make it look like this". Check that yours does in chapter 8.
- `save(task)` and `save(note)` share a name. Kotlin picks by type. This is **overloading**.
- `inline` with `reified T` lets the function know the real type of `T`, which normal generics forget at runtime.

Now the second implementation of `TaskRepository`:

**`shared/src/commonMain/kotlin/thecon/data/SqlTaskRepository.kt`**

```kotlin
package thecon.data

import app.cash.sqldelight.coroutines.asFlow
import app.cash.sqldelight.coroutines.mapToList
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.map
import thecon.core.Task
import thecon.core.demote
import thecon.db.TheConDb
import kotlin.time.Clock

class SqlTaskRepository(
    private val db: TheConDb,
    private val recorder: ChangeRecorder = ChangeRecorder(db),
    private val clock: Clock = Clock.System,
    dispatcher: CoroutineDispatcher = Dispatchers.Default,
) : TaskRepository {

    override val tasks: Flow<List<Task>> =
        db.tasksQueries.selectAll().asFlow().mapToList(dispatcher)
            .map { rows -> rows.map { it.toModel() } }

    override suspend fun save(task: Task) = db.transaction { recorder.save(task) }

    override suspend fun delete(task: Task) = db.transaction {
        recorder.note(task.noteId)?.let { recorder.save(it.demote(task, clock.now())) }
        recorder.delete(task)
    }
}
```

`asFlow()` runs the query again whenever its table changes. That is the live stream that `PlannerViewModel` already expects.

## Step 6: wire it up

**`shared/src/commonMain/kotlin/thecon/AppContainer.kt`**

```kotlin
package thecon

import thecon.data.DriverFactory
import thecon.data.SqlTaskRepository
import thecon.data.TaskRepository
import thecon.data.openDatabase
import thecon.db.TheConDb

/** Every long-lived object in the app, built once and wired together by hand. */
class AppContainer(private val db: TheConDb) {
    val tasks: TaskRepository = SqlTaskRepository(db)

    companion object {
        suspend fun create(drivers: DriverFactory) = AppContainer(openDatabase(drivers.create()))
    }
}
```

Replace `App.kt`, so that the database opens once and the app waits for it:

**`shared/src/commonMain/kotlin/thecon/ui/App.kt`**

```kotlin
package thecon.ui

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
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

enum class Section(val code: String, val title: String) {
    Todo("01", "To do")
}

/** Opens the database once and keeps it through an Android rotation. */
class AppViewModel(drivers: DriverFactory) : ViewModel() {
    private val _container = MutableStateFlow<AppContainer?>(null)
    val container: StateFlow<AppContainer?> = _container.asStateFlow()

    init {
        viewModelScope.launch {
            val container = AppContainer.create(drivers)
            _container.value = container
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

    ConsoleFrame(
        title = section.title,
        code = section.code,
        rail = {
            Section.entries.forEach {
                RailItem(it.title, onClick = { section = it }, code = it.code, current = it == section)
            }
        },
    ) {
        when (section) {
            Section.Todo -> PlannerScreen(viewModel { PlannerViewModel(container.tasks) })
        }
    }
}
```

And pass the driver in from `desktopApp`. This is the final version of that file:

**`desktopApp/src/main/kotlin/thecon/desktop/Main.kt`**

```kotlin
package thecon.desktop

import androidx.compose.ui.window.Window
import androidx.compose.ui.window.application
import thecon.JvmDriverFactory
import thecon.ui.AppRoot

fun main() = application {
    Window(onCloseRequest = ::exitApplication, title = "The Con") {
        AppRoot(JvmDriverFactory())
    }
}
```

`PlannerViewModel` and `PlannerScreen` did not change at all. That is what the interface bought you.

## Step 7: test against a real database

SQLite can run in memory, so the test uses the real thing. It goes in `jvmTest` because it uses the JVM driver.

**`shared/src/jvmTest/kotlin/thecon/TestDatabase.kt`**

```kotlin
package thecon

import app.cash.sqldelight.async.coroutines.synchronous
import app.cash.sqldelight.driver.jdbc.sqlite.JdbcSqliteDriver
import thecon.data.openDatabase
import thecon.db.TheConDb
import java.util.Properties
import kotlin.time.Clock
import kotlin.time.Instant

fun testDatabase(): TheConDb =
    openDatabase(JdbcSqliteDriver(JdbcSqliteDriver.IN_MEMORY, Properties(), TheConDb.Schema.synchronous()))

object FixedClock : Clock {
    override fun now(): Instant = Instant.parse("2026-09-02T12:00:00Z")
}
```

**`shared/src/jvmTest/kotlin/thecon/SqlTaskRepositoryTest.kt`**

```kotlin
package thecon

import app.cash.sqldelight.async.coroutines.awaitAsList
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.test.runTest
import kotlinx.datetime.LocalDate
import thecon.core.SubTask
import thecon.core.Task
import thecon.data.SqlTaskRepository
import kotlin.test.Test
import kotlin.test.assertEquals

class SqlTaskRepositoryTest {
    private val db = testDatabase()
    private val tasks = SqlTaskRepository(db, clock = FixedClock)

    @Test
    fun aTaskComesBackAsItWasSaved() = runTest {
        val task = Task(
            name = "Learn SQLDelight",
            dueDate = LocalDate(2026, 9, 4),
            subTasks = listOf(SubTask(name = "Write a query")),
            createdAt = FixedClock.now(),
        )

        tasks.save(task)

        assertEquals(listOf(task), tasks.tasks.first())
    }

    @Test
    fun everyChangeIsQueued() = runTest {
        val task = Task(name = "Queue me", createdAt = FixedClock.now())

        tasks.save(task)
        tasks.delete(task)

        val queued = db.syncQueries.pending().awaitAsList()
        assertEquals(listOf("updated", "deleted"), queued.map { it.action })
    }
}
```

## Checkpoint

```bash
./gradlew :shared:jvmTest :desktopApp:run
```

Add a task, close the app and open it again. Then look inside:

```bash
sqlite3 ~/.the-con/thecon.db "select table_name, action, payload from outbox"
```

## Exercises

1. Add a `countOpen` query that uses `COUNT(*)`, and expose it as a `Flow<Long>`.
2. Editing one task ten times queues ten entries. Only the last matters. Change `enqueue` to drop earlier entries for the same record first, and test it. Think about what happens if a sync is running at that moment.
3. Read about SQLDelight migrations (`.sqm` files) and add a `priority` column without deleting your database.

Next: [notes, services and nightly jobs](06-notes-and-services.md).
