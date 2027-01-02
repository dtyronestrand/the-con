# 2. Kotlin through your own models

**Goal:** the app's data and rules as plain, tested Kotlin, with no UI, database or network.

**Why start here:** these rules are the part of the app that is truly yours. Today they are spread over Vue components and PHP controllers. As plain functions they are easy to test, and you learn the language without also fighting a framework.

## Kotlin for someone who knows PHP and TypeScript

| TypeScript or PHP | Kotlin |
| --- | --- |
| `const x = 1` | `val x = 1` |
| `let x = 1` | `var x = 1` |
| `string \| null` | `String?` |
| `a?.b`, `a ?? b` | `a?.b`, `a ?: b` |
| `{ ...task, done: true }` | `task.copy(done = true)` |
| `(t) => t.done` | `{ t -> t.done }` or `{ it.done }` |
| `switch`, `match` | `when` |
| Union of object types | `sealed interface` |
| `foo(name: 'x')` in PHP 8 | `foo(name = "x")` |

Two differences matter most:

- **Null is checked at compile time and there is no way around it by accident.** A `String` can never be null. To use a `String?` you must deal with the null first. TypeScript types vanish at runtime; Kotlin's do not.
- **Prefer `val`.** Data does not change in place. You make a changed copy. This is what lets the UI know that something changed.

## Step 1: the models

Compare these with `app/Models/Task.php`, `app/Models/Note.php` and `resources/js/types/index.d.ts`.

**`core/src/commonMain/kotlin/thecon/core/Models.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.LocalDate
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlin.time.Instant
import kotlin.uuid.Uuid

fun newId(): String = Uuid.random().toString()

data class Task(
    val id: String = newId(),
    val name: String,
    val notes: String? = null,
    val done: Boolean = false,
    val dueDate: LocalDate? = null,
    val subTasks: List<SubTask> = emptyList(),
    val noteId: String? = null,
    val calendarId: String? = null,
    val createdAt: Instant,
)

@Serializable
data class SubTask(
    val id: String = newId(),
    val name: String = "",
    val done: Boolean = false,
    @SerialName("due_date") val dueDate: LocalDate? = null,
)

data class Note(
    val id: String = newId(),
    val title: String? = null,
    val content: String = "",
    val color: String = "#0056c5",
    val tags: List<String> = emptyList(),
    val pinned: Boolean = false,
    val archived: Boolean = false,
    val demotedTasks: List<DemotedTask> = emptyList(),
    val createdAt: Instant,
)

@Serializable
data class DemotedTask(
    val text: String,
    @SerialName("due_date") val dueDate: LocalDate? = null,
    @SerialName("demoted_at") val demotedAt: Instant,
)

data class Category(val id: String = newId(), val name: String)

data class Service(
    val id: String = newId(),
    val name: String,
    val url: String? = null,
    val icon: String? = null,
    val categoryId: String? = null,
)
```

- A **data class** gets `equals`, `toString` and `copy` for free. Two tasks with the same values are equal, unlike two objects in PHP or JavaScript.
- **Default values** replace the merging in `TaskController::store`. Only `name` and `createdAt` are required, and the compiler enforces it.
- `dueDate` is a `LocalDate`: a day with no time and no time zone. In PHP it is a Carbon date with a time, which is why the code keeps calling `toDateString()`. Picking the exact type removes that whole class of bug.
- `user_id` is gone. The device has one user, and the server knows who it is from the token.
- `@Serializable` generates JSON code at compile time. Only the two types stored as JSON inside a column have it so far.

## Step 2: the planner columns

This is the `columns` computed value from `Planner.vue`.

**`core/src/commonMain/kotlin/thecon/core/Planner.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.DateTimeUnit
import kotlinx.datetime.LocalDate
import kotlinx.datetime.plus

sealed interface PlannerColumn {
    val tasks: List<Task>

    data class Day(val date: LocalDate, override val tasks: List<Task>) : PlannerColumn
    data class Someday(override val tasks: List<Task>) : PlannerColumn
}

val PlannerColumn.title: String
    get() = when (this) {
        is PlannerColumn.Day -> date.dayOfWeek.name.lowercase().replaceFirstChar { it.uppercase() }
        is PlannerColumn.Someday -> "Someday"
    }

val PlannerColumn.dueDate: LocalDate?
    get() = (this as? PlannerColumn.Day)?.date

fun plannerColumns(tasks: List<Task>, start: LocalDate, days: Int = 3): List<PlannerColumn> {
    val byDate = tasks.groupBy { it.dueDate }
    val dayColumns = (0 until days).map { offset ->
        val date = start.plus(offset, DateTimeUnit.DAY)
        PlannerColumn.Day(date, byDate[date].orEmpty())
    }
    return dayColumns + PlannerColumn.Someday(byDate[null].orEmpty())
}
```

- In Vue, a column is an object whose `day` and `dueDate` may be null, and you have to remember what null means. A **sealed interface** lists the only two kinds there are. `when` must then cover both, or the code does not compile.
- `PlannerColumn.title` is an **extension property**. It adds a property to a type from outside, so the model stays free of display text.
- `groupBy` walks the tasks once. The Vue version filters the whole list again for each column.
- `byDate[date].orEmpty()` turns "no entry" into an empty list.

## Step 3: quick capture

This is `NoteController::quickCapture` and `parseDuePhrase`. The text `call the roofer back [ ] friday #roof` becomes a note, a task, a due date and a tag.

**`core/src/commonMain/kotlin/thecon/core/QuickCapture.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.DateTimeUnit
import kotlinx.datetime.DayOfWeek
import kotlinx.datetime.LocalDate
import kotlinx.datetime.plus

data class Capture(
    val title: String,
    val body: String,
    val tags: List<String>,
    val task: CapturedTask?,
)

data class CapturedTask(val name: String, val dueDate: LocalDate?)

private val TAG = Regex("#([a-zA-Z0-9_-]+)")
private const val TASK_MARKER = "[ ]"

fun parseCapture(input: String, today: LocalDate): Capture? {
    val text = input.trim()
    if (text.isEmpty()) return null

    val tags = TAG.findAll(text).map { it.groupValues[1] }.distinct().toList()
    val stripped = text.replace(TAG, "").trim()

    if (TASK_MARKER !in stripped) {
        return Capture(stripped.toTitle(), stripped, tags, task = null)
    }

    val before = stripped.substringBefore(TASK_MARKER).trim()
    val after = stripped.substringAfter(TASK_MARKER).trim()
    val name = before.ifEmpty { after }
    val task = name.takeIf { it.isNotEmpty() }
        ?.let { CapturedTask(it, parseDuePhrase(after, today)) }

    return Capture(name.toTitle(), before, tags, task)
}

private fun String.toTitle(): String = ifEmpty { "Untitled" }.take(120)

fun parseDuePhrase(phrase: String, today: LocalDate): LocalDate? {
    val word = phrase.trim().substringBefore(' ').lowercase()
    return when (word) {
        "" -> null
        "today" -> today
        "tomorrow" -> today.plus(1, DateTimeUnit.DAY)
        else -> parseWeekday(word, today) ?: LocalDate.parseOrNull(word)
    }
}

private fun parseWeekday(word: String, today: LocalDate): LocalDate? {
    if (word.length < 3) return null
    val target = DayOfWeek.entries.firstOrNull { it.name.lowercase().startsWith(word) } ?: return null
    val daysAhead = (target.ordinal - today.dayOfWeek.ordinal + 7) % 7
    return today.plus(daysAhead, DateTimeUnit.DAY)
}

private fun LocalDate.Companion.parseOrNull(text: String): LocalDate? =
    runCatching { parse(text) }.getOrNull()
```

- **The date is a parameter.** The PHP calls the clock inside, so a test of "friday" depends on the day you run it. Passing `today` in makes the function predictable.
- It **returns what it understood** and saves nothing. Saving is the repository's job.
- `?.let { }` means "if this is not null, do this with it".
- Carbon understands far more phrases than this does. This version covers today, tomorrow, weekday names and ISO dates.

## Step 4: rules about notes

When you delete a task that belongs to a note, the app leaves a trace on the note so you can restore it. This file holds that rule, the filters from `NotesLog.vue`, and the two nightly jobs.

**`core/src/commonMain/kotlin/thecon/core/NoteRules.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.LocalDate
import kotlin.time.Instant

/** A deleted task leaves a trace on the note it came from, so it can be restored. */
fun Note.demote(task: Task, now: Instant): Note =
    copy(demotedTasks = demotedTasks + DemotedTask(task.name, task.dueDate, now))

/** The reverse: take entry [index] off the note and turn it back into a task. */
fun Note.promote(index: Int, now: Instant): Pair<Note, Task>? {
    val entry = demotedTasks.getOrNull(index) ?: return null
    val note = copy(demotedTasks = demotedTasks.filterIndexed { i, _ -> i != index })
    val task = Task(name = entry.text, dueDate = entry.dueDate, noteId = id, createdAt = now)
    return note to task
}

enum class NoteFilter(val label: String) {
    All("All"), Open("Open items"), Pins("Pins"), Archive("Archive")
}

data class NoteWithTasks(val note: Note, val tasks: List<Task>) {
    val openTasks: List<Task> get() = tasks.filterNot { it.done }
}

fun filterNotes(
    notes: List<NoteWithTasks>,
    filter: NoteFilter = NoteFilter.All,
    tag: String? = null,
    search: String = "",
): List<NoteWithTasks> {
    val query = search.trim()
    return notes
        .filter { (note, _) -> note.archived == (filter == NoteFilter.Archive) }
        .filter {
            when (filter) {
                NoteFilter.Open -> it.openTasks.isNotEmpty()
                NoteFilter.Pins -> it.note.pinned
                NoteFilter.All, NoteFilter.Archive -> true
            }
        }
        .filter { tag == null || tag in it.note.tags }
        .filter { query.isEmpty() || it.matches(query) }
}

private fun NoteWithTasks.matches(query: String): Boolean =
    note.title.orEmpty().contains(query, ignoreCase = true) ||
        note.content.contains(query, ignoreCase = true) ||
        tasks.any { it.name.contains(query, ignoreCase = true) }

data class Rollover(val toUpdate: List<Task>, val toDelete: List<Task>)

/** What the two nightly artisan commands did, worked out from the date instead of a clock. */
fun rollover(tasks: List<Task>, today: LocalDate): Rollover = Rollover(
    toUpdate = tasks
        .filter { task -> !task.done && task.dueDate?.let { it < today } == true }
        .map { it.copy(dueDate = null) },
    toDelete = tasks.filter { it.done && it.dueDate == null },
)
```

- `val (note, task) = ...` **destructures** a data class or a `Pair`, like JavaScript.
- `demote` returns a new note. The old one is unchanged.
- The **nightly jobs** run at 23:59 and 00:00 today, so they do nothing if the app is closed then. `rollover` asks a different question: "given today's date, what is out of date?" You can run it at any time, and running it twice does no harm.

## Step 5: tests

**`core/src/commonTest/kotlin/thecon/core/CoreTest.kt`**

```kotlin
package thecon.core

import kotlinx.datetime.LocalDate
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertNotNull
import kotlin.test.assertNull
import kotlin.time.Instant

class CoreTest {
    private val now = Instant.parse("2026-09-02T12:00:00Z")
    private val wednesday = LocalDate(2026, 9, 2)
    private val friday = LocalDate(2026, 9, 4)

    private fun task(name: String, due: LocalDate? = null, done: Boolean = false) =
        Task(name = name, dueDate = due, done = done, createdAt = now)

    @Test
    fun plannerPutsTasksInTheirColumns() {
        val nextWeek = LocalDate(2026, 9, 9)
        val tasks = listOf(task("today", wednesday), task("whenever"), task("later", nextWeek))

        val columns = plannerColumns(tasks, start = wednesday)

        assertEquals(listOf("Wednesday", "Thursday", "Friday", "Someday"), columns.map { it.title })
        assertEquals(listOf(1, 0, 0, 1), columns.map { it.tasks.size })
    }

    @Test
    fun captureReadsTaskDateAndTag() {
        val capture = assertNotNull(parseCapture("call the roofer back [ ] friday #roof", wednesday))

        assertEquals("call the roofer back", capture.title)
        assertEquals(listOf("roof"), capture.tags)
        assertEquals(CapturedTask("call the roofer back", friday), capture.task)
    }

    @Test
    fun captureHandlesOddInput() {
        assertNull(parseCapture("   ", wednesday))
        assertEquals("Untitled", parseCapture("#roof", wednesday)?.title)
        assertEquals("buy milk", parseCapture("[ ] buy milk", wednesday)?.task?.name)
    }

    @Test
    fun duePhrases() {
        assertEquals(wednesday, parseDuePhrase("wednesday", wednesday))
        assertEquals(LocalDate(2026, 9, 3), parseDuePhrase("tomorrow", wednesday))
        assertEquals(LocalDate(2026, 12, 25), parseDuePhrase("2026-12-25", wednesday))
        assertNull(parseDuePhrase("whenever", wednesday))
    }

    @Test
    fun aDemotedTaskCanBePromotedAgain() {
        val note = Note(createdAt = now)
        val demoted = note.demote(task("call Bob", friday), now)

        val (restoredNote, restoredTask) = assertNotNull(demoted.promote(0, now))

        assertEquals(note, restoredNote)
        assertEquals("call Bob", restoredTask.name)
        assertEquals(friday, restoredTask.dueDate)
        assertEquals(note.id, restoredTask.noteId)
        assertNull(demoted.promote(5, now))
    }

    @Test
    fun noteFilters() {
        val roof = NoteWithTasks(Note(title = "Roof", tags = listOf("home"), createdAt = now), listOf(task("call")))
        val old = NoteWithTasks(Note(title = "Old", archived = true, createdAt = now), emptyList())
        val notes = listOf(roof, old)

        assertEquals(listOf(roof), filterNotes(notes))
        assertEquals(listOf(old), filterNotes(notes, NoteFilter.Archive))
        assertEquals(listOf(roof), filterNotes(notes, NoteFilter.Open, tag = "home", search = "CALL"))
    }

    @Test
    fun rolloverClearsPastDatesAndDoneTasks() {
        val late = task("late", LocalDate(2026, 9, 1))
        val finished = task("finished", done = true)

        val (toUpdate, toDelete) = rollover(listOf(late, task("today", wednesday), finished), wednesday)

        assertEquals(listOf(late.copy(dueDate = null)), toUpdate)
        assertEquals(listOf(finished), toDelete)
    }
}
```

## Checkpoint

```bash
./gradlew :core:jvmTest :core:compileKotlinWasmJs
```

The second task compiles the same code for the browser. Nothing in it needed to change.

## Exercises

1. Write `tagCounts(notes: List<NoteWithTasks>): List<Pair<String, Int>>`, matching `tagCounts` in `NotesLog.vue`: skip archived notes, most used first. Look up `flatMap`, `groupingBy` and `eachCount`.
2. Write `isOverdue(task: Task, today: LocalDate): Boolean` from `NoteLogRow.vue`, with a test.
3. Make `parseDuePhrase` understand `in 3 days`. Write the test first.

Next: [draw the planner](03-compose-ui.md).
