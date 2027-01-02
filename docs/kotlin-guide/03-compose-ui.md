# 3. Draw the planner with Compose

**Goal:** the LCARS frame and the planner in a desktop window. Tasks live in memory for now.

## How Compose compares to Vue

A **composable** is a function that describes a piece of UI. There is no template, no CSS and no DOM.

| Vue | Compose |
| --- | --- |
| A `.vue` component | A function marked `@Composable` |
| Props | Parameters |
| `emit('close')` | A function parameter: `onClose: () -> Unit` |
| `<slot />` | A parameter of type `@Composable () -> Unit` |
| `ref(0)` | `remember { mutableStateOf(0) }` |
| `v-if`, `v-for` | `if`, `forEach` |
| Classes and CSS | `Modifier` |
| Flexbox | `Row` and `Column` |
| Media queries | `BoxWithConstraints` |

When state that a composable reads changes, Compose calls the function again. That is **recomposition**. It can happen often, so a composable must not do work with side effects, such as saving, while it draws.

`remember` keeps a value between those calls. Without it, `mutableStateOf` would start over each time.

## Step 1: the `shared` module

Add the modules to `settings.gradle.kts`:

```kotlin
include(":core", ":shared", ":desktopApp")
```

**`shared/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinMultiplatform)
    alias(libs.plugins.androidKmpLibrary)
    alias(libs.plugins.composeMultiplatform)
    alias(libs.plugins.composeCompiler)
}

kotlin {
    jvm()
    wasmJs { browser() }
    android {
        namespace = "thecon.shared"
        compileSdk = 37
        minSdk = 26
    }
    listOf(iosArm64(), iosSimulatorArm64()).forEach { target ->
        target.binaries.framework {
            baseName = "Shared"
            isStatic = true
        }
    }

    sourceSets {
        commonMain.dependencies {
            api(project(":core"))
            implementation(libs.coroutines.core)

            api(libs.compose.runtime)
            api(libs.compose.foundation)
            api(libs.compose.material3)
            api(libs.compose.ui)
            api(libs.lifecycle.viewmodel)
            api(libs.lifecycle.runtime)
        }
        commonTest.dependencies {
            implementation(libs.kotlin.test)
            implementation(libs.coroutines.test)
        }
    }
}
```

The `android` block needs the Android SDK. IntelliJ writes its location to `local.properties`. `iosArm64` is a real iPhone and `iosSimulatorArm64` is the simulator on an Apple Silicon Mac.

## Step 2: the theme

The colors are the role tokens from `resources/css/lcars-tokens.css`. `DESIGN.md` says components use roles, never palette names, and the same rule holds here.

**`shared/src/commonMain/kotlin/thecon/ui/Theme.kt`**

```kotlin
package thecon.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

/** The role tokens from resources/css/lcars-tokens.css. */
object Lcars {
    val Ground = Color(0xFF000000)
    val Surface = Color(0xFF101321)
    val Ink = Color(0xFFEBF0FF)
    val InkMuted = Color(0xFFAAA4BA)
    val Frame = Color(0xFF67ABFF)
    val Action = Color(0xFF22D3EE)
    val NavA = Color(0xFFB1D9FF)
    val RailFill = Color(0xFF1034B1)
    val Highlight = Color(0xFFA5F3FC)
    val Warn = Color(0xFFFFCC99)
}

@Composable
fun TheConTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = darkColorScheme(
            primary = Lcars.Action,
            onPrimary = Lcars.Ground,
            background = Lcars.Ground,
            onBackground = Lcars.Ink,
            surface = Lcars.Surface,
            onSurface = Lcars.Ink,
            onSurfaceVariant = Lcars.InkMuted,
        ),
        content = content,
    )
}
```

`object` declares a single shared instance. `0xFF67ABFF` is the hex color with its opacity, `FF`, in front.

## Step 3: the frame

This is `Frame.vue`, `RailItem.vue` and part of `lcars.css`, simplified to one frame.

**`shared/src/commonMain/kotlin/thecon/ui/Lcars.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.LocalContentColor
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

private val Seam = 4.dp

@Composable
fun RailItem(label: String, onClick: () -> Unit, code: String? = null, current: Boolean = false) {
    Box(
        contentAlignment = Alignment.BottomEnd,
        modifier = Modifier
            .fillMaxWidth()
            .heightIn(min = 48.dp)
            .background(if (current) Lcars.Action else Lcars.NavA)
            .clickable(role = Role.Button, onClick = onClick)
            .semantics { selected = current }
            .padding(8.dp),
    ) {
        Text(
            text = listOfNotNull(code, label.uppercase()).joinToString(" "),
            color = Lcars.Ground,
            fontSize = 14.sp,
            textAlign = TextAlign.End,
        )
    }
}

@Composable
fun BlockButton(label: String, onClick: () -> Unit, color: Color = Lcars.NavA, enabled: Boolean = true) {
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .heightIn(min = 44.dp)
            .background(if (enabled) color else Lcars.InkMuted, RoundedCornerShape(percent = 50))
            .clickable(enabled = enabled, role = Role.Button, onClick = onClick)
            .padding(horizontal = 20.dp),
    ) {
        Text(label.uppercase(), color = Lcars.Ground, fontSize = 14.sp)
    }
}

@Composable
fun ConsoleFrame(
    title: String,
    code: String,
    rail: @Composable ColumnScope.() -> Unit,
    content: @Composable () -> Unit,
) {
    BoxWithConstraints(Modifier.fillMaxSize().background(Lcars.Ground).safeDrawingPadding()) {
        val railWidth = if (maxWidth < 700.dp) 88.dp else 200.dp
        Column(Modifier.fillMaxSize().padding(8.dp)) {
            Row(Modifier.fillMaxWidth().height(48.dp), verticalAlignment = Alignment.CenterVertically) {
                Box(
                    Modifier.width(railWidth).fillMaxHeight()
                        .background(Lcars.Frame, RoundedCornerShape(topStart = 40.dp)),
                )
                Box(Modifier.weight(1f).height(24.dp).align(Alignment.Top).background(Lcars.Frame))
                Text(
                    "$title $code".uppercase(),
                    color = Lcars.Frame,
                    fontSize = 28.sp,
                    modifier = Modifier.padding(start = 12.dp),
                )
            }
            Row(Modifier.fillMaxSize().padding(top = Seam)) {
                Column(Modifier.width(railWidth).fillMaxHeight(), Arrangement.spacedBy(Seam)) {
                    rail()
                    Box(Modifier.fillMaxWidth().weight(1f).background(Lcars.RailFill))
                }
                Box(Modifier.weight(1f).fillMaxHeight().padding(start = 16.dp, top = 12.dp)) {
                    CompositionLocalProvider(LocalContentColor provides Lcars.Ink, content = content)
                }
            }
        }
    }
}
```

- **Modifier order matters.** Each one wraps the next. `background` before `padding` colors the padding too. After it, the padding stays bare.
- `weight(1f)` is `flex: 1`. `4.dp` is a size that looks the same on every screen density, and `14.sp` is the same for text but also follows the user's font size.
- `content` and `rail` are slots. When the last argument is a function, you can write it after the brackets: `ConsoleFrame(...) { ... }`.
- `role` and `selected` are for screen readers. They take the place of `<button>` and `aria-current`.

## Step 4: the planner

**`shared/src/commonMain/kotlin/thecon/ui/PlannerScreen.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.Checkbox
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import kotlinx.datetime.LocalDate
import thecon.core.PlannerColumn
import thecon.core.Task
import thecon.core.dueDate
import thecon.core.title

data class PlannerUiState(
    val columns: List<PlannerColumn> = emptyList(),
    val openCount: Int = 0,
)

@Composable
fun PlannerContent(
    state: PlannerUiState,
    onShift: (Int) -> Unit,
    onAdd: (String, LocalDate?) -> Unit,
    onToggle: (Task) -> Unit,
) {
    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Text("${state.openCount} open", color = Lcars.InkMuted)
        Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) {
            BlockButton("Earlier", onClick = { onShift(-1) })
            BlockButton("Later", onClick = { onShift(1) })
        }
        BoxWithConstraints {
            val perRow = when {
                maxWidth < 600.dp -> 1
                maxWidth < 1000.dp -> 2
                else -> 4
            }
            LazyVerticalGrid(
                columns = GridCells.Fixed(perRow),
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                verticalArrangement = Arrangement.spacedBy(24.dp),
            ) {
                items(state.columns, key = { it.dueDate?.toString() ?: "someday" }) { column ->
                    PlannerColumnView(column, onAdd = { onAdd(it, column.dueDate) }, onToggle = onToggle)
                }
            }
        }
    }
}

@Composable
private fun PlannerColumnView(column: PlannerColumn, onAdd: (String) -> Unit, onToggle: (Task) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(
            text = listOfNotNull(column.title, column.dueDate?.day).joinToString(" ").uppercase(),
            color = Lcars.Ground,
            modifier = Modifier.fillMaxWidth().background(Lcars.Frame).padding(8.dp),
        )
        column.tasks.forEach { task -> TaskRowView(task, onToggle = { onToggle(task) }) }
        AddTaskField(label = "Add task: ${column.title}", onAdd = onAdd)
    }
}

@Composable
fun TaskRowView(task: Task, onToggle: () -> Unit) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth().background(if (task.done) Lcars.Highlight else Lcars.Surface),
    ) {
        Text(
            text = task.name,
            color = if (task.done) Lcars.Ground else Lcars.Ink,
            textDecoration = if (task.done) TextDecoration.LineThrough else null,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f).padding(horizontal = 12.dp),
        )
        Checkbox(checked = task.done, onCheckedChange = { onToggle() })
    }
}

@Composable
private fun AddTaskField(label: String, onAdd: (String) -> Unit) {
    var text by rememberSaveable { mutableStateOf("") }
    OutlinedTextField(
        value = text,
        onValueChange = { text = it },
        label = { Text(label) },
        singleLine = true,
        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Done),
        keyboardActions = KeyboardActions(onDone = {
            onAdd(text)
            text = ""
        }),
        modifier = Modifier.fillMaxWidth(),
    )
}
```

`PlannerContent` holds no data of its own. State comes in through parameters and events go out through functions. This is called **state hoisting**, and it is props down, events up. You can draw it with any data you like, which pays off in the next chapter.

One behavior changed on purpose. `TaskInput.vue` saves when the field loses focus. This saves when you press Enter, so clicking away never creates a task by accident.

## Step 5: put it on screen

**`shared/src/commonMain/kotlin/thecon/ui/App.kt`**

```kotlin
package thecon.ui

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import kotlinx.datetime.DateTimeUnit
import kotlinx.datetime.TimeZoneContext
import kotlinx.datetime.plus
import kotlinx.datetime.todayIn
import thecon.core.Task
import thecon.core.plannerColumns
import kotlin.time.Clock

@Composable
fun App() {
    var tasks by remember { mutableStateOf(emptyList<Task>()) }
    var firstDay by remember { mutableStateOf(Clock.System.todayIn(TimeZoneContext.System.currentTimeZone())) }

    TheConTheme {
        ConsoleFrame(
            title = "To do",
            code = "01",
            rail = { RailItem("To do", onClick = {}, code = "01", current = true) },
        ) {
            PlannerContent(
                state = PlannerUiState(plannerColumns(tasks, firstDay), tasks.count { !it.done }),
                onShift = { days -> firstDay = firstDay.plus(days, DateTimeUnit.DAY) },
                onAdd = { name, due ->
                    if (name.isNotBlank()) {
                        tasks = tasks + Task(name = name.trim(), dueDate = due, createdAt = Clock.System.now())
                    }
                },
                onToggle = { task ->
                    tasks = tasks.map { if (it.id == task.id) it.copy(done = !it.done) else it }
                },
            )
        }
    }
}
```

- `by` lets you use `tasks` as if it were a plain variable while reads and writes go through the state object.
- `tasks = tasks + task` makes a new list. Changing a list in place would not be noticed, because Compose compares values.

The desktop app is a few lines:

**`desktopApp/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinJvm)
    alias(libs.plugins.composeMultiplatform)
    alias(libs.plugins.composeCompiler)
}

dependencies {
    implementation(project(":shared"))
    implementation(libs.coroutines.swing)
}

compose.desktop {
    application {
        mainClass = "thecon.desktop.MainKt"
        nativeDistributions {
            modules("java.sql") // SQLite needs it. Packaged apps only include the parts of Java you list.
        }
    }
}
```

**`desktopApp/src/main/kotlin/thecon/desktop/Main.kt`**

```kotlin
package thecon.desktop

import androidx.compose.ui.window.Window
import androidx.compose.ui.window.application
import thecon.ui.App

fun main() = application {
    Window(onCloseRequest = ::exitApplication, title = "The Con") {
        App()
    }
}
```

## Checkpoint

```bash
./gradlew :desktopApp:run
```

Add a task, tick it, and press Later. Make the window narrow and watch the columns stack. Close the app and your tasks are gone. That is what chapter 5 fixes.

## Exercises

1. **Fonts.** The design uses Antonio. Download it from Google Fonts, add the Compose resources library, and use it in `TheConTheme` through `typography`.
2. **Long task names.** Clicking a name in Vue opens `TaskModal`. Add a `selectedTask` state and show a Compose `Dialog` with the name and notes.
3. **The second frame.** `ConsoleLayout.vue` always shows services in a lower frame with 36% of the height. Plan it with `weight`. You get the data for it in chapter 6.

Next: [ViewModels, coroutines and flows](04-viewmodels-and-flows.md).
