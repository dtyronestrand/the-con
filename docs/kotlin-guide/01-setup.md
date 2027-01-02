# 1. Set up the project

**Goal:** a Gradle project with one module that compiles for every platform and runs a test.

Follow the steps in order. Everything happens inside IntelliJ IDEA. You don't install Gradle, and you don't need the command line.

## Step 1: install IntelliJ IDEA

Download it from [jetbrains.com/idea](https://www.jetbrains.com/idea/download/) and open it. The free features are enough.

That is the only thing to install now. Java comes in step 2, from inside IntelliJ. Android Studio and Xcode can wait until chapter 9.

## Step 2: create the project

On the welcome screen, click **New Project**. If another project is open, use **File > New > Project**. Choose **Kotlin** in the list on the left, then fill in the form:

| Field | What to enter |
| --- | --- |
| Name | `kmp` |
| Location | The folder of this repository, `the-con` |
| Create Git repository | Off. The folder is already in one |
| Build system | **Gradle** |
| JDK | **21**. If it isn't in the list, choose **Download JDK**, then version 21 |
| Gradle DSL | **Kotlin** |
| Add sample code | Off |

Leave everything else as it is and click **Create**. Labels can differ a little between IntelliJ versions.

IntelliJ now downloads Gradle and prepares the project. Wait until the progress bar at the bottom right is gone. You should have this:

```text
the-con/
  app/                      your Laravel app, untouched
  kmp/                      the new project
    build.gradle.kts
    settings.gradle.kts
    gradle.properties
    gradlew, gradlew.bat
    gradle/wrapper/gradle-wrapper.properties
    src/
```

From here on, every path in this guide starts inside `kmp/`.

## Step 3: set the Gradle version

`gradlew` is the **Gradle wrapper**, a small script that downloads Gradle for this project. That is why you never install it. The version is in `gradle/wrapper/gradle-wrapper.properties`. Open that file and change only this line:

```properties
distributionUrl=https\://services.gradle.org/distributions/gradle-9.8.1-bin.zip
```

If there is a line that starts with `distributionSha256Sum`, delete it. It belongs to the old version.

## Step 4: fill in the project files

Paste these files. They are settings, so there is little to learn from typing them. The explanations come after the checkpoint.

**Delete the `src` folder** in `kmp/`. Your code will live in modules instead.

**Replace everything** in these three files with the following:

**`settings.gradle.kts`**

```kotlin
pluginManagement {
    repositories {
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}

dependencyResolutionManagement {
    repositories {
        google()
        mavenCentral()
    }
}

rootProject.name = "the-con-kmp"
include(":core")
```

**`build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinMultiplatform) apply false
    alias(libs.plugins.kotlinJvm) apply false
    alias(libs.plugins.kotlinSerialization) apply false
    alias(libs.plugins.composeMultiplatform) apply false
    alias(libs.plugins.composeCompiler) apply false
    alias(libs.plugins.androidApplication) apply false
    alias(libs.plugins.androidKmpLibrary) apply false
    alias(libs.plugins.sqldelight) apply false
}
```

**`gradle.properties`**

```properties
org.gradle.jvmargs=-Xmx4g
kotlin.code.style=official
```

**Create a new file.** Right-click the `gradle` folder, choose **New > File** and name it `libs.versions.toml`:

**`gradle/libs.versions.toml`**

```toml
[versions]
kotlin = "2.5.0"
agp = "9.4.1"
compose = "1.13.0"
coroutines = "1.11.0"
serialization = "1.13.0"
datetime = "0.9.1"
lifecycle = "2.11.0"
ktor = "3.6.3"
sqldelight = "2.4.1"
exposed = "1.6.2"
activity = "1.13.1"

[libraries]
kotlin-test = { module = "org.jetbrains.kotlin:kotlin-test", version.ref = "kotlin" }
coroutines-core = { module = "org.jetbrains.kotlinx:kotlinx-coroutines-core", version.ref = "coroutines" }
coroutines-swing = { module = "org.jetbrains.kotlinx:kotlinx-coroutines-swing", version.ref = "coroutines" }
coroutines-test = { module = "org.jetbrains.kotlinx:kotlinx-coroutines-test", version.ref = "coroutines" }
serialization-json = { module = "org.jetbrains.kotlinx:kotlinx-serialization-json", version.ref = "serialization" }
datetime = { module = "org.jetbrains.kotlinx:kotlinx-datetime", version.ref = "datetime" }
ktor-client-core = { module = "io.ktor:ktor-client-core", version.ref = "ktor" }
ktor-client-content-negotiation = { module = "io.ktor:ktor-client-content-negotiation", version.ref = "ktor" }
ktor-client-okhttp = { module = "io.ktor:ktor-client-okhttp", version.ref = "ktor" }
ktor-client-darwin = { module = "io.ktor:ktor-client-darwin", version.ref = "ktor" }
ktor-client-js = { module = "io.ktor:ktor-client-js", version.ref = "ktor" }
ktor-client-mock = { module = "io.ktor:ktor-client-mock", version.ref = "ktor" }
ktor-serialization-json = { module = "io.ktor:ktor-serialization-kotlinx-json", version.ref = "ktor" }
ktor-server-core = { module = "io.ktor:ktor-server-core", version.ref = "ktor" }
ktor-server-netty = { module = "io.ktor:ktor-server-netty", version.ref = "ktor" }
ktor-server-auth = { module = "io.ktor:ktor-server-auth", version.ref = "ktor" }
ktor-server-cors = { module = "io.ktor:ktor-server-cors", version.ref = "ktor" }
ktor-server-content-negotiation = { module = "io.ktor:ktor-server-content-negotiation", version.ref = "ktor" }
ktor-server-test-host = { module = "io.ktor:ktor-server-test-host", version.ref = "ktor" }
sqldelight-coroutines = { module = "app.cash.sqldelight:coroutines-extensions", version.ref = "sqldelight" }
sqldelight-async = { module = "app.cash.sqldelight:async-extensions", version.ref = "sqldelight" }
sqldelight-jvm = { module = "app.cash.sqldelight:sqlite-driver", version.ref = "sqldelight" }
sqldelight-android = { module = "app.cash.sqldelight:android-driver", version.ref = "sqldelight" }
sqldelight-native = { module = "app.cash.sqldelight:native-driver", version.ref = "sqldelight" }
sqldelight-web = { module = "app.cash.sqldelight:web-worker-driver", version.ref = "sqldelight" }
exposed-core = { module = "org.jetbrains.exposed:exposed-core", version.ref = "exposed" }
exposed-jdbc = { module = "org.jetbrains.exposed:exposed-jdbc", version.ref = "exposed" }
sqlite-jdbc = { module = "org.xerial:sqlite-jdbc", version = "3.50.3.0" }
bcrypt = { module = "at.favre.lib:bcrypt", version = "0.10.2" }
logback = { module = "ch.qos.logback:logback-classic", version = "1.6.10" }

compose-runtime = { module = "org.jetbrains.compose.runtime:runtime", version.ref = "compose" }
compose-foundation = { module = "org.jetbrains.compose.foundation:foundation", version.ref = "compose" }
compose-material3 = { module = "org.jetbrains.compose.material3:material3", version.ref = "compose" }
compose-ui = { module = "org.jetbrains.compose.ui:ui", version.ref = "compose" }
lifecycle-viewmodel = { module = "org.jetbrains.androidx.lifecycle:lifecycle-viewmodel-compose", version.ref = "lifecycle" }
lifecycle-runtime = { module = "org.jetbrains.androidx.lifecycle:lifecycle-runtime-compose", version.ref = "lifecycle" }
activity-compose = { module = "androidx.activity:activity-compose", version.ref = "activity" }

[plugins]
kotlinMultiplatform = { id = "org.jetbrains.kotlin.multiplatform", version.ref = "kotlin" }
kotlinJvm = { id = "org.jetbrains.kotlin.jvm", version.ref = "kotlin" }
kotlinSerialization = { id = "org.jetbrains.kotlin.plugin.serialization", version.ref = "kotlin" }
composeCompiler = { id = "org.jetbrains.kotlin.plugin.compose", version.ref = "kotlin" }
composeMultiplatform = { id = "org.jetbrains.compose", version.ref = "compose" }
androidApplication = { id = "com.android.application", version.ref = "agp" }
androidKmpLibrary = { id = "com.android.kotlin.multiplatform.library", version.ref = "agp" }
sqldelight = { id = "app.cash.sqldelight", version.ref = "sqldelight" }
```

**Open `.gitignore`** in `kmp/`, or create it, and make sure it has these lines:

```text
build/
.gradle/
.kotlin/
.idea/
local.properties
server.db
```

## Step 5: create the `core` module

A module is a folder with its own `build.gradle.kts`. Right-click `kmp`, choose **New > File** and enter `core/build.gradle.kts`. IntelliJ creates the folder too.

**`core/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinMultiplatform)
    alias(libs.plugins.kotlinSerialization)
}
kotlin {
    jvm()
    wasmJs { browser() }
    iosArm64()
    iosSimulatorArm64()
    sourceSets {
        commonMain.dependencies {
            api(libs.datetime)
            api(libs.serialization.json)
        }
        commonTest.dependencies { implementation(libs.kotlin.test) }
    }
}
```

## Step 6: load the changes

IntelliJ doesn't read build files until you tell it to. Click the **Gradle icon with the refresh arrows** that appears in the editor's top right corner. You can also open the **Gradle** panel on the right edge and click the refresh button there.

Do this **every time you change a `.gradle.kts` or `.toml` file**. The first time takes a few minutes. A warning that an iOS task is disabled is normal on Windows and Linux.

## Step 7: write a test

Right-click `core`, choose **New > File** and enter this path:

`src/commonTest/kotlin/thecon/core/SetupTest.kt`

```kotlin
package thecon.core

import kotlin.test.Test
import kotlin.test.assertEquals

class SetupTest {
    @Test
    fun theProjectCompiles() {
        val name = "Con"
        assertEquals("The Con", "The $name")
    }
}
```

`fun` declares a function, `val` a constant, and `$name` inside a string works as in PHP.

## Checkpoint: run it

This guide gives you commands like the one below. To run one in IntelliJ:

1. Press **Ctrl** twice quickly. The **Run Anything** box opens.
2. Type `gradle`, a space, and then the part after `./gradlew`. Here that is `gradle :core:jvmTest`.
3. Press **Enter**.

```bash
./gradlew :core:jvmTest
```

You should see **BUILD SUCCESSFUL**. IntelliJ uses the wrapper and the Java you chose in step 2.

You can also use the **Terminal** panel and type the command as shown, or `.\gradlew :core:jvmTest` in Windows PowerShell. If it says `JAVA_HOME is not set`, the terminal can't see the Java that IntelliJ downloaded. Use Run Anything instead.

### If it doesn't work

| You see | Do this |
| --- | --- |
| `Project 'core' not found` | Check that `settings.gradle.kts` ends with `include(":core")`, and that the file is at `kmp/core/build.gradle.kts` |
| `Unresolved reference: libs` | The catalog must be at exactly `kmp/gradle/libs.versions.toml`. Then repeat step 6 |
| An error about the Java version | Open **Settings > Build, Execution, Deployment > Build Tools > Gradle** and set **Gradle JVM** to 21 |
| Anything else | Copy the first lines after `What went wrong` and ask Claude |

When it works, delete `SetupTest.kt`, commit, and read on. The rest of this page explains what you just did.

## What Gradle is

Gradle does the work of Composer, npm and Vite together: it downloads libraries, compiles and runs tasks.

| You know | Gradle |
| --- | --- |
| `composer.json` | `build.gradle.kts`, one per module |
| Version constraints | `gradle/libs.versions.toml`, the version catalog |
| `php artisan ...` | `./gradlew ...` |
| A package in a monorepo | A module, named with a colon: `:core` |

The `.kts` build files are Kotlin code. You are already writing Kotlin when you edit them.

## What "multiplatform" means

A **target** is something Kotlin compiles to: JVM bytecode for desktop and Android, native code for iOS, WebAssembly for browsers. A **source set** is a folder of code that belongs to some targets. Code in `commonMain` compiles for all of them, so it can only use what exists on all of them: no `java.io.File`, no browser `window`. Code in `jvmMain` or `iosMain` sees that platform's own APIs.

Your aim is to keep nearly everything in `commonMain`.

## What is in each file

- **`settings.gradle.kts`** lists where to download libraries from and which modules exist.
- **The root `build.gradle.kts`** names the plugins. `apply false` means "make this available, but don't use it here", which keeps every module on the same version.
- **`gradle/libs.versions.toml`** lists every library in this guide. Entries you don't use yet do nothing. Kotlin, Gradle and the Android plugin depend on each other's versions, so upgrade them together and check the [compatibility table](https://kotlinlang.org/docs/multiplatform/multiplatform-compatibility-guide.html) first.
- **`core/build.gradle.kts`** lists the targets, then what each source set depends on. `api` means modules that use `core` also see that library. `implementation` keeps it private. There is no Android target because `core` is plain Kotlin, and Android can use the JVM version.

Next: [Kotlin through your own models](02-kotlin-and-core.md).
