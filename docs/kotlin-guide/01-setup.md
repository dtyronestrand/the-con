# 1. Set up the project

**Goal:** a Gradle project with one module that compiles for every platform and runs a test.

## Install

- **IntelliJ IDEA** or **Android Studio**, with the **Kotlin Multiplatform** plugin.
- **JDK 21.** Gradle and the desktop app run on it.
- **Android SDK platform 37.** Android Studio installs it from *Settings > Languages & Frameworks > Android SDK*.
- **Xcode 27**, on a Mac, only when you reach iOS in chapter 9.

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

## Steps

You can generate a project at [kmp.jetbrains.com](https://kmp.jetbrains.com), and it is worth looking at one. Here you build it by hand, because then every line has a reason you know.

**1. Create the folder** and add the Gradle wrapper. The wrapper is a script that downloads the right Gradle version, so everyone uses the same one. IntelliJ creates it for a new Gradle project. If you have Gradle installed, you can also run:

```bash
gradle wrapper --gradle-version 9.8.1
```

Add `build/`, `.gradle/`, `.kotlin/`, `.idea/`, `local.properties` and `server.db` to `.gitignore`.

**2. Tell Gradle where libraries come from and which modules exist.**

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

**3. Add the version catalog.** This one covers the whole guide. Entries you have not used yet do nothing.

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

These versions were the current stable set that work together when this was written. Kotlin, Gradle and the Android plugin depend on each other's versions, so upgrade them together and check the [compatibility table](https://kotlinlang.org/docs/multiplatform/multiplatform-compatibility-guide.html) first.

**4. Declare the plugins once at the root.** `apply false` means "make this available, but don't use it here". It keeps every module on the same version.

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

**5. Create the `core` module.** It lists its targets, then what each source set depends on.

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

There is no Android target because `core` is plain Kotlin and Android can use the JVM version. `api` means modules that use `core` also see that library. `implementation` keeps it private.

**6. Write one test** to prove the setup works. Put it in `core/src/commonTest/kotlin/thecon/core/SetupTest.kt`:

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

## Checkpoint

```bash
./gradlew :core:jvmTest
```

The first run downloads a lot. You should see `BUILD SUCCESSFUL`. On Linux or Windows you also get a warning that iOS tests are disabled, which is expected.

Delete `SetupTest.kt` and go to [chapter 2](02-kotlin-and-core.md).
