# 4. ViewModels, coroutines and flows

**Goal:** move the planner's state and logic out of the UI, in a form that a database can feed later.

**Why:** in chapter 3 the screen owned the tasks. Another screen could not see them, a test would need a UI, and rotating a phone would lose them, because Android rebuilds the screen.

## Coroutines

A **coroutine** is Kotlin's `async`. A function that may wait is marked `suspend`.

```kotlin
suspend fun load(): String {
    delay(1_000)
    return "done"
}
```

There is no `await`. Calling a suspend function waits by default, and the thread is free in the meantime. If you want to start something and carry on, you say so with `launch`.

You can only `launch` inside a **scope**, and when the scope ends, everything in it is cancelled. This is **structured concurrency**. In `Welcome.vue`, `setInterval(runSync, ...)` is never cleared and keeps running after the page is gone. In Kotlin that mistake is hard to make.

## Flows

A **Flow** is a stream of values over time. A **StateFlow** always has a current value and is the closest thing to a Vue `ref`. `combine` is a `computed` that depends on several sources.

## Step 1: a repository

The screen should not know where tasks come from. An **interface** says what you can do with tasks, and the in-memory version is the first of two implementations.

**`shared/src/commonMain/kotlin/thecon/data/TaskRepository.kt`**

```kotlin
package thecon.data

import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.update
import thecon.core.Task

interface TaskRepository {
    val tasks: Flow<List<Task>>
    suspend fun save(task: Task)
    suspend fun delete(task: Task)
}

class InMemoryTaskRepository(initial: List<Task> = emptyList()) : TaskRepository {
    private val state = MutableStateFlow(initial)
    override val tasks: Flow<List<Task>> = state

    override suspend fun save(task: Task) = state.update { current ->
        if (current.any { it.id == task.id }) current.map { if (it.id == task.id) task else it }
        else current + task
    }

    override suspend fun delete(task: Task) = state.update { current -> current.filterNot { it.id == task.id } }
}
```

`tasks` is a stream, not a function that returns a list. Nobody has to remember to reload after saving. In Vue you call `router.reload()` for that.

## Step 2: the ViewModel

**`shared/src/commonMain/kotlin/thecon/ui/PlannerViewModel.kt`**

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
import kotlinx.datetime.DateTimeUnit
import kotlinx.datetime.LocalDate
import kotlinx.datetime.TimeZone
import kotlinx.datetime.TimeZoneContext
import kotlinx.datetime.plus
import kotlinx.datetime.todayIn
import thecon.core.Task
import thecon.core.plannerColumns
import thecon.data.TaskRepository
import kotlin.time.Clock

class PlannerViewModel(
    private val repository: TaskRepository,
    private val clock: Clock = Clock.System,
    zone: TimeZone = TimeZoneContext.System.currentTimeZone(),
) : ViewModel() {

    private val firstDay = MutableStateFlow(clock.todayIn(zone))

    val state: StateFlow<PlannerUiState> =
        combine(repository.tasks, firstDay) { tasks, firstDay ->
            PlannerUiState(plannerColumns(tasks, firstDay), openCount = tasks.count { !it.done })
        }.stateIn(viewModelScope, SharingStarted.WhileSubscribed(5_000), PlannerUiState())

    fun shiftDays(days: Int) = firstDay.update { it.plus(days, DateTimeUnit.DAY) }

    fun addTask(name: String, dueDate: LocalDate?) {
        if (name.isBlank()) return
        viewModelScope.launch {
            repository.save(Task(name = name.trim(), dueDate = dueDate, createdAt = clock.now()))
        }
    }

    fun toggle(task: Task) {
        viewModelScope.launch { repository.save(task.copy(done = !task.done)) }
    }

    fun delete(task: Task) {
        viewModelScope.launch { repository.delete(task) }
    }
}
```

- **Data flows one way.** The UI calls `toggle`. That saves. The repository emits a new list. `combine` builds a new state. The UI redraws. Nothing sets the UI state directly.
- `viewModelScope` is cancelled when the screen is gone for good.
- `WhileSubscribed(5_000)` stops the work five seconds after nobody is watching. That is long enough to survive a rotation.
- The constructor takes a `Clock` and a repository, so a test can pass in its own.

## Step 3: connect it

This is the only function that knows both the ViewModel and the UI.

**`shared/src/commonMain/kotlin/thecon/ui/PlannerRoute.kt`**

```kotlin
package thecon.ui

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle

/** Connects the ViewModel to the plain, stateless PlannerContent. */
@Composable
fun PlannerScreen(viewModel: PlannerViewModel) {
    val state by viewModel.state.collectAsStateWithLifecycle()
    PlannerContent(state, viewModel::shiftDays, viewModel::addTask, viewModel::toggle)
}
```

`viewModel::toggle` passes the function itself, like `viewModel.toggle` in JavaScript, but it remembers which object it belongs to.

**`shared/src/commonMain/kotlin/thecon/ui/App.kt`**

```kotlin
package thecon.ui

import androidx.compose.runtime.Composable
import androidx.lifecycle.viewmodel.compose.viewModel
import thecon.data.InMemoryTaskRepository

@Composable
fun App() {
    val planner = viewModel { PlannerViewModel(InMemoryTaskRepository()) }

    TheConTheme {
        ConsoleFrame(
            title = "To do",
            code = "01",
            rail = { RailItem("To do", onClick = {}, code = "01", current = true) },
        ) {
            PlannerScreen(planner)
        }
    }
}
```

`viewModel { }` creates the ViewModel once and returns the same one on every recomposition.

## Step 4: test it without a UI

**`shared/src/commonTest/kotlin/thecon/PlannerViewModelTest.kt`**

```kotlin
package thecon

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import thecon.data.InMemoryTaskRepository
import thecon.ui.PlannerViewModel
import kotlin.test.AfterTest
import kotlin.test.BeforeTest
import kotlin.test.Test
import kotlin.test.assertEquals

@OptIn(ExperimentalCoroutinesApi::class)
class PlannerViewModelTest {
    @BeforeTest
    fun setUp() = Dispatchers.setMain(UnconfinedTestDispatcher())

    @AfterTest
    fun tearDown() = Dispatchers.resetMain()

    @Test
    fun finishingATaskLowersTheOpenCount() = runTest {
        val viewModel = PlannerViewModel(InMemoryTaskRepository())

        viewModel.addTask("  Write a ViewModel ", dueDate = null)
        val task = viewModel.state.first { it.openCount == 1 }.columns.last().tasks.single()
        assertEquals("Write a ViewModel", task.name)

        viewModel.toggle(task)
        val finished = viewModel.state.first { it.openCount == 0 && it.columns.isNotEmpty() }
        assertEquals(true, finished.columns.last().tasks.single().done)
    }
}
```

`runTest` runs coroutines without really waiting. `viewModelScope` uses the UI thread, which a test does not have, so `setMain` provides a stand-in.

## Checkpoint

```bash
./gradlew :shared:jvmTest :desktopApp:run
```

The app looks the same as before. The structure is what changed.

## Exercises

1. Show a delete button on each task and call `viewModel.delete`.
2. Write a test for `shiftDays`. Pass a fixed `Clock` so that it does not depend on today.
3. Add `rename(task, name)` with a test that a blank name is ignored.

Next: [store tasks in SQLite](05-database.md).
