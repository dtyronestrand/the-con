# 6. Notes, services and nightly jobs

**Goal:** the notes log with quick capture, and the nightly cleanup. You write the services panel yourself.

## Step 1: the repository

**`shared/src/commonMain/kotlin/thecon/data/NoteRepository.kt`**

```kotlin
package thecon.data

import app.cash.sqldelight.coroutines.asFlow
import app.cash.sqldelight.coroutines.mapToList
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.combine
import kotlinx.coroutines.flow.map
import kotlinx.datetime.LocalDate
import thecon.core.Note
import thecon.core.NoteWithTasks
import thecon.core.Task
import thecon.core.parseCapture
import thecon.core.promote
import thecon.db.TheConDb
import kotlin.time.Clock

class NoteRepository(
    private val db: TheConDb,
    taskRepository: TaskRepository,
    private val recorder: ChangeRecorder = ChangeRecorder(db),
    private val clock: Clock = Clock.System,
    dispatcher: CoroutineDispatcher = Dispatchers.Default,
) {
    private val plainNotes: Flow<List<Note>> =
        db.notesQueries.selectAll().asFlow().mapToList(dispatcher)
            .map { rows -> rows.map { it.toModel() } }

    val notes: Flow<List<NoteWithTasks>> =
        combine(plainNotes, taskRepository.tasks) { notes, tasks ->
            val tasksByNote = tasks.groupBy { it.noteId }
            notes.map { NoteWithTasks(it, tasksByNote[it.id].orEmpty()) }
        }

    suspend fun save(note: Note) = db.transaction { recorder.save(note) }

    suspend fun capture(text: String, today: LocalDate) {
        val capture = parseCapture(text, today) ?: return
        val now = clock.now()
        val note = Note(title = capture.title, content = capture.body, tags = capture.tags, createdAt = now)
        db.transaction {
            recorder.save(note)
            capture.task?.let {
                recorder.save(Task(name = it.name, dueDate = it.dueDate, noteId = note.id, createdAt = now))
            }
        }
    }

    suspend fun promote(note: Note, index: Int) {
        val (updated, task) = note.promote(index, clock.now()) ?: return
        db.transaction {
            recorder.save(updated)
            recorder.save(task)
        }
    }

    suspend fun delete(note: Note, keepTasks: Boolean) = db.transaction {
        recorder.tasksOf(note).forEach { task ->
            if (keepTasks) recorder.save(task.copy(noteId = null)) else recorder.delete(task)
        }
        recorder.delete(note)
    }
}
```

Compare it with `NoteController`:

- **The parsing is not here.** It calls `parseCapture` from chapter 2. What is left is deciding what to save together.
- `combine` joins notes with tasks. When either table changes, the result updates. This is `with('tasks')`, but live.
- `promote` changes two tables in one transaction. In the PHP, a crash between `$note->save()` and `tasks()->create()` would lose the task.
- **Deleting a note.** The dialog in `NoteLogRow.vue` asks "Delete this note and its 2 tasks?", but `NoteController::destroy` never deletes the tasks. They stay behind, pointing to a note that is gone. This version does what the dialog says. If you prefer how it works today, change it here.

## Step 2: the nightly jobs

**`shared/src/commonMain/kotlin/thecon/data/Maintenance.kt`**

```kotlin
package thecon.data

import app.cash.sqldelight.async.coroutines.awaitAsList
import kotlinx.datetime.LocalDate
import thecon.core.rollover
import thecon.db.TheConDb

/** Replaces tasks:clear-today-due-dates and tasks:clear-done. Run it on start and after midnight. */
suspend fun runRollover(db: TheConDb, today: LocalDate) {
    val recorder = ChangeRecorder(db)
    db.transaction {
        val tasks = db.tasksQueries.selectAll().awaitAsList().map { it.toModel() }
        val (toUpdate, toDelete) = rollover(tasks, today)
        toUpdate.forEach { recorder.save(it) }
        toDelete.forEach { recorder.delete(it) }
    }
}
```

Every change goes through `ChangeRecorder`, so the cleared dates now reach the server. Before you turn it on, know what it does: like the command it replaces, it moves unfinished tasks from past days to Someday, and it also catches days when the app was closed. Overdue tasks will rarely stay visible as overdue.

## Step 3: test both

**`shared/src/jvmTest/kotlin/thecon/NoteRepositoryTest.kt`**

```kotlin
package thecon

import app.cash.sqldelight.async.coroutines.awaitAsList
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.test.runTest
import kotlinx.datetime.LocalDate
import thecon.core.Task
import thecon.data.NoteRepository
import thecon.data.SqlTaskRepository
import thecon.data.runRollover
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertNull
import kotlin.test.assertTrue

class NoteRepositoryTest {
    private val db = testDatabase()
    private val tasks = SqlTaskRepository(db, clock = FixedClock)
    private val notes = NoteRepository(db, tasks, clock = FixedClock)
    private val wednesday = LocalDate(2026, 9, 2)

    @Test
    fun aDeletedTaskCanBeRestoredFromItsNote() = runTest {
        notes.capture("call the roofer [ ] friday #roof", wednesday)
        val task = notes.notes.first().single().tasks.single()
        assertEquals(LocalDate(2026, 9, 4), task.dueDate)

        tasks.delete(task)
        val (note, remaining) = notes.notes.first().single()
        assertTrue(remaining.isEmpty())
        assertEquals("call the roofer", note.demotedTasks.single().text)

        notes.promote(note, 0)
        assertEquals("call the roofer", notes.notes.first().single().tasks.single().name)
    }

    @Test
    fun deletingANoteDeletesOrKeepsItsTasks() = runTest {
        notes.capture("keep [ ] friday", wednesday)
        notes.delete(notes.notes.first().single().note, keepTasks = true)
        assertNull(tasks.tasks.first().single().noteId)

        notes.capture("drop [ ] friday", wednesday)
        notes.delete(notes.notes.first().single().note, keepTasks = false)
        assertEquals(listOf("keep"), tasks.tasks.first().map { it.name })
    }

    @Test
    fun rolloverIsQueuedForTheServer() = runTest {
        tasks.save(Task(name = "late", dueDate = LocalDate(2026, 9, 1), createdAt = FixedClock.now()))

        runRollover(db, wednesday)

        assertNull(tasks.tasks.first().single().dueDate)
        assertEquals(2, db.syncQueries.pending().awaitAsList().size)
    }
}
```

## Step 4: the screen

**`shared/src/commonMain/kotlin/thecon/ui/NotesViewModel.kt`**

```kotlin
package thecon.ui

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.SharingStarted
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.combine
import kotlinx.coroutines.flow.stateIn
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.datetime.TimeZoneContext
import kotlinx.datetime.todayIn
import thecon.core.Note
import thecon.core.NoteFilter
import thecon.core.NoteWithTasks
import thecon.core.filterNotes
import thecon.data.NoteRepository
import kotlin.time.Clock

data class NoteQuery(val filter: NoteFilter = NoteFilter.All, val tag: String? = null, val search: String = "")

data class NotesUiState(val query: NoteQuery = NoteQuery(), val notes: List<NoteWithTasks> = emptyList())

class NotesViewModel(private val repository: NoteRepository) : ViewModel() {
    private val query = MutableStateFlow(NoteQuery())

    val state: StateFlow<NotesUiState> =
        combine(repository.notes, query) { notes, query ->
            NotesUiState(query, filterNotes(notes, query.filter, query.tag, query.search))
        }.stateIn(viewModelScope, SharingStarted.WhileSubscribed(5_000), NotesUiState())

    fun setFilter(filter: NoteFilter) = query.update { it.copy(filter = filter) }

    fun capture(text: String) = launch {
        repository.capture(text, Clock.System.todayIn(TimeZoneContext.System.currentTimeZone()))
    }
    fun togglePin(note: Note) = launch { repository.save(note.copy(pinned = !note.pinned)) }
    fun toggleArchive(note: Note) = launch { repository.save(note.copy(archived = !note.archived)) }
    fun promote(note: Note, index: Int) = launch { repository.promote(note, index) }
    fun delete(note: Note, keepTasks: Boolean) = launch { repository.delete(note, keepTasks) }

    private fun launch(block: suspend () -> Unit) {
        viewModelScope.launch { block() }
    }
}
```

The query lives in a `StateFlow` next to the data. Typing in a filter and a change in the database both lead to a new state by the same path.

**`shared/src/commonMain/kotlin/thecon/ui/NotesScreen.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import thecon.core.NoteFilter
import thecon.core.NoteWithTasks

@Composable
fun NotesScreen(viewModel: NotesViewModel) {
    val state by viewModel.state.collectAsStateWithLifecycle()
    var capture by rememberSaveable { mutableStateOf("") }

    LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        item {
            OutlinedTextField(
                value = capture,
                onValueChange = { capture = it },
                label = { Text("New note") },
                placeholder = { Text("call the roofer back [ ] friday #roof") },
                singleLine = true,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Done),
                keyboardActions = KeyboardActions(onDone = {
                    viewModel.capture(capture)
                    capture = ""
                }),
                modifier = Modifier.fillMaxWidth(),
            )
        }
        item {
            ButtonRow {
                NoteFilter.entries.forEach { filter ->
                    BlockButton(
                        label = filter.label,
                        onClick = { viewModel.setFilter(filter) },
                        color = if (filter == state.query.filter) Lcars.Action else Lcars.NavA,
                    )
                }
            }
        }
        items(state.notes, key = { it.note.id }) { NoteRowView(it, viewModel) }
        if (state.notes.isEmpty()) {
            item { Text("No notes match. Clear the filter or log a new one.", color = Lcars.InkMuted) }
        }
    }
}

@Composable
private fun NoteRowView(item: NoteWithTasks, viewModel: NotesViewModel) {
    val (note, tasks) = item
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().background(Lcars.Surface).padding(12.dp),
    ) {
        Text(note.title ?: "Untitled")
        val summary = buildList {
            addAll(note.tags.map { "#$it" })
            if (tasks.isNotEmpty()) add("Tasks: ${tasks.size}, ${item.openTasks.size} open")
        }
        if (summary.isNotEmpty()) Text(summary.joinToString(" · "), color = Lcars.InkMuted)
        ButtonRow {
            BlockButton(if (note.pinned) "Unpin" else "Pin", onClick = { viewModel.togglePin(note) })
            BlockButton(if (note.archived) "Restore" else "Archive", onClick = { viewModel.toggleArchive(note) })
            note.demotedTasks.forEachIndexed { index, demoted ->
                BlockButton("Restore task: ${demoted.text}", onClick = { viewModel.promote(note, index) })
            }
        }
    }
}

@Composable
private fun ButtonRow(content: @Composable () -> Unit) {
    FlowRow(
        horizontalArrangement = Arrangement.spacedBy(4.dp),
        verticalArrangement = Arrangement.spacedBy(4.dp),
    ) { content() }
}
```

`LazyColumn` only draws the rows that are visible. Give it a `key`, for the same reason as in `v-for`.

## Step 5: add it to the app

In `AppContainer`, share one recorder and add the notes:

```kotlin
class AppContainer(private val db: TheConDb) {
    private val recorder = ChangeRecorder(db)
    val tasks: TaskRepository = SqlTaskRepository(db, recorder)
    val notes = NoteRepository(db, tasks, recorder)

    suspend fun runBackgroundWork() =
        runRollover(db, Clock.System.todayIn(TimeZoneContext.System.currentTimeZone()))
```

In `App.kt`, add `Notes("02", "Notes")` to `Section`, and a branch to the `when`:

```kotlin
Section.Notes -> NotesScreen(viewModel { NotesViewModel(container.notes) })
```

Add the enum entry first and compile. The error shows you every `when` that has to change.

In `AppViewModel`, call `container.runBackgroundWork()` after setting `_container.value`.

## Notes contain HTML

`NoteLogRow.vue` edits notes with Quill, which saves HTML such as `<p>Call <strong>Bob</strong></p>`. The task modal does the same for a task's `notes`. Compose has no HTML editor.

**Don't edit that content in a plain text field.** You would save back text without its formatting, or with visible tags, and sync it to your other devices. The sample screen leaves content out for this reason. You have two options:

- Keep HTML and add a rich text library. [compose-rich-editor](https://github.com/MohamedRejeb/compose-rich-editor) reads and writes HTML and supports Compose Multiplatform. This guide has not tested it.
- Move to Markdown and convert the old notes once. It is simpler to edit, but the Vue app will show raw Markdown, so only do it after you stop using the old app.

## Checkpoint

```bash
./gradlew :shared:jvmTest :desktopApp:run
```

Log `call the roofer back [ ] friday #roof`. The note appears, and the task is in Friday's column on the planner. Delete the task, and the note offers to restore it.

## Exercises

1. **Services. Do this one.** It is the whole pattern on your own. The tables, queries, mappers and recorder functions exist. Write:
   - `ServiceRepository` with categories and their services as one `Flow`. `add` takes an optional category id or a new category name, and falls back to a category called Default. See `ServiceController::store`.
   - `ServicesViewModel` and `ServicesScreen`. Open a link with `LocalUriHandler.current.openUri(url)`.
   - Tests for the three category cases.
2. Add the search field and tag buttons to the notes screen. `NoteQuery` already has both fields, so you need two functions in the ViewModel.
3. Add deletion with the choice to keep the tasks.
4. Edit a note's title with autosave. `NoteLogRow.vue` uses `debounce` from lodash. With flows it is `.debounce(500)`.

Next: [weather](07-weather.md).
