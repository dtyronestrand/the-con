# 9. Run it on Android, iOS and the web

**Goal:** the same app on the other three platforms.

Each app module does one thing: start the platform and call `AppRoot` with the right `DriverFactory`. You can do them in any order.

## Android

1. Install [Android Studio](https://developer.android.com/studio). In *Settings > Languages & Frameworks > Android SDK*, install **Android SDK Platform 37**, and copy the SDK location shown at the top.
2. Create `local.properties` in the project folder with that location. Use forward slashes, on Windows too: `sdk.dir=C:/Users/you/AppData/Local/Android/Sdk`.
3. Add the three Android parts to `shared/build.gradle.kts`: the plugin line, the `android` block and `androidMain.dependencies`. They are in [the finished build file](#the-finished-build-file).
4. Add the two Android files from chapters 5 and 8 if you skipped them.
5. Add `":androidApp"` to `settings.gradle.kts`, then create these files and reload Gradle.

**`androidApp/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.androidApplication)
    alias(libs.plugins.composeCompiler)
}

android {
    namespace = "thecon.android"
    compileSdk = 37
    defaultConfig {
        applicationId = "com.example.thecon"
        minSdk = 26
        targetSdk = 37
        versionCode = 1
        versionName = "1.0"
    }
}

dependencies {
    implementation(project(":shared"))
    implementation(libs.activity.compose)
}
```

**`androidApp/src/main/AndroidManifest.xml`**

```xml
<?xml version="1.0" encoding="utf-8"?>
<manifest xmlns:android="http://schemas.android.com/apk/res/android">
    <uses-permission android:name="android.permission.INTERNET" />
    <application
        android:label="The Con"
        android:theme="@android:style/Theme.Material.NoActionBar"
        android:usesCleartextTraffic="true">
        <activity android:name=".MainActivity" android:exported="true">
            <intent-filter>
                <action android:name="android.intent.action.MAIN" />
                <category android:name="android.intent.category.LAUNCHER" />
            </intent-filter>
        </activity>
    </application>
</manifest>
```

`usesCleartextTraffic` allows plain `http` for your local server. Remove it before you release the app.

**`androidApp/src/main/kotlin/thecon/android/MainActivity.kt`**

```kotlin
package thecon.android

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import thecon.AndroidDriverFactory
import thecon.ui.AppRoot

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        enableEdgeToEdge()
        super.onCreate(savedInstanceState)
        setContent { AppRoot(AndroidDriverFactory(applicationContext)) }
    }
}
```

An **Activity** is a screen that Android owns. It destroys and recreates it when you rotate the phone. `AppViewModel` survives that, which is why the database is opened there and not in a composable.

Run it from the IDE on an emulator, or build it:

```bash
./gradlew :androidApp:assembleDebug
```

Change `applicationId` before you publish. The current app uses `com.dev.jadesolarnova`, and two apps with the same id can't be installed side by side.

## iOS

You need a Mac with Xcode. Kotlin compiles `shared` into a framework, and a small Swift app displays it.

**`shared/src/iosMain/kotlin/thecon/MainViewController.kt`**

```kotlin
package thecon

import androidx.compose.ui.window.ComposeUIViewController
import app.cash.sqldelight.async.coroutines.synchronous
import app.cash.sqldelight.db.SqlDriver
import app.cash.sqldelight.driver.native.NativeSqliteDriver
import thecon.data.DriverFactory
import thecon.db.TheConDb
import thecon.ui.AppRoot

class IosDriverFactory : DriverFactory {
    override suspend fun create(): SqlDriver = NativeSqliteDriver(TheConDb.Schema.synchronous(), "thecon.db")
}

/** Called from Swift. */
fun MainViewController() = ComposeUIViewController { AppRoot(IosDriverFactory()) }
```

1. In Xcode, create an iOS app called `iosApp` with SwiftUI, inside the project folder.
2. In the target's build settings, turn off **User Script Sandboxing**.
3. In **Build Phases**, add a **Run Script** phase above *Compile Sources*:

```bash
cd "$SRCROOT/.."
./gradlew :shared:embedAndSignAppleFrameworkForXcode
```

4. Add `-lsqlite3` to **Other Linker Flags**. The database driver uses the copy of SQLite that comes with iOS.
5. Replace `ContentView.swift`:

```swift
import SwiftUI
import Shared

struct ComposeView: UIViewControllerRepresentable {
    func makeUIViewController(context: Context) -> UIViewController {
        MainViewControllerKt.MainViewController()
    }
    func updateUIViewController(_ controller: UIViewController, context: Context) {}
}

struct ContentView: View {
    var body: some View {
        ComposeView().ignoresSafeArea()
    }
}
```

Kotlin functions outside a class appear in Swift on a class named after the file, which is where `MainViewControllerKt` comes from. To reach a server over plain `http`, add `NSAllowsLocalNetworking` under `NSAppTransportSecurity` in `Info.plist`. Compose also requires `CADisableMinimumFrameDurationOnPhone` set to `YES` there.

## Web

Compose draws the app onto a canvas with WebAssembly. Add `":webApp"` to `settings.gradle.kts`, and the `chapter 9` lines to `shared/build.gradle.kts`.

**`webApp/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinMultiplatform)
    alias(libs.plugins.composeMultiplatform)
    alias(libs.plugins.composeCompiler)
}

kotlin {
    wasmJs {
        browser()
        binaries.executable()
    }
    sourceSets {
        wasmJsMain.dependencies { implementation(project(":shared")) }
    }
}
```

**`webApp/src/wasmJsMain/resources/index.html`**

```html
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title>The Con</title>
        <style>html, body { margin: 0; height: 100%; background: #000; }</style>
    </head>
    <body><script src="webApp.js"></script></body>
</html>
```

**`webApp/src/wasmJsMain/kotlin/thecon/web/Main.kt`**

```kotlin
package thecon.web

import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.window.ComposeViewport
import thecon.WebDriverFactory
import thecon.ui.AppRoot

@OptIn(ExperimentalComposeUiApi::class)
fun main() = ComposeViewport {
    AppRoot(WebDriverFactory())
}
```

SQLite runs inside a web worker here, through the sql.js package:

**`shared/src/wasmJsMain/kotlin/thecon/Driver.wasmJs.kt`**

```kotlin
@file:OptIn(ExperimentalWasmJsInterop::class)

package thecon

import app.cash.sqldelight.async.coroutines.awaitCreate
import app.cash.sqldelight.db.SqlDriver
import app.cash.sqldelight.driver.worker.WebWorkerDriver
import org.w3c.dom.Worker
import thecon.data.DriverFactory
import thecon.db.TheConDb

/** Importing this package teaches the browser build about named time zones. */
@JsModule("@js-joda/timezone")
private external object JsJodaTimeZone : JsAny

private val timeZones = JsJodaTimeZone

private fun sqlWorker(): Worker =
    js("""new Worker(new URL("@cashapp/sqldelight-sqljs-worker/sqljs.worker.js", import.meta.url))""")

/** In memory only: reloading the page starts empty and refills from the server. */
class WebDriverFactory : DriverFactory {
    override suspend fun create(): SqlDriver =
        WebWorkerDriver(sqlWorker()).also { TheConDb.Schema.awaitCreate(it) }
}
```

`external` describes something that exists in JavaScript, like a `.d.ts` file. Webpack also has to copy the SQLite binary next to the app:

**`webApp/webpack.config.d/sqljs.js`**

```js
const CopyPlugin = require('copy-webpack-plugin');

// sql.js has Node-only branches that never run in a browser.
config.resolve = { ...config.resolve, fallback: { fs: false, path: false, crypto: false } };
config.plugins.push(
    new CopyPlugin({ patterns: [require.resolve('sql.js/dist/sql-wasm.wasm')] }),
);
config.devServer = { ...config.devServer, port: 8081 };
```

```bash
./gradlew :webApp:wasmJsBrowserDevelopmentRun
```

Then open <http://localhost:8081>. Know these limits:

- **The web database is in memory.** Reloading the page clears it, including the sign-in and **any change that has not been synced**. Do the first exercise of chapter 8 before you rely on the web version. To keep data, look at SQLite's own WebAssembly build with OPFS storage.
- **CORS.** The browser only lets the page call a server that allows it. The Ktor server in chapter 10 does. On the Laravel server, set `config/cors.php`.
- Text is drawn on a canvas, so the browser's find and some browser extensions don't work.

## The finished build file

**`shared/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinMultiplatform)
    alias(libs.plugins.androidKmpLibrary) // chapter 9
    alias(libs.plugins.composeMultiplatform)
    alias(libs.plugins.composeCompiler)
    alias(libs.plugins.kotlinSerialization) // chapter 7
    alias(libs.plugins.sqldelight) // chapter 5
}

kotlin {
    jvm()
    wasmJs { browser() }
    android { // chapter 9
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

            // chapter 5
            implementation(libs.sqldelight.coroutines)
            implementation(libs.sqldelight.async)

            // chapter 7
            implementation(libs.ktor.client.core)
            implementation(libs.ktor.client.content.negotiation)
            implementation(libs.ktor.serialization.json)
        }
        commonTest.dependencies {
            implementation(libs.kotlin.test)
            implementation(libs.coroutines.test)
            implementation(libs.ktor.client.mock) // chapter 7
        }
        jvmMain.dependencies {
            implementation(libs.sqldelight.jvm) // chapter 5
            implementation(libs.ktor.client.okhttp) // chapter 7
        }
        androidMain.dependencies { // chapter 9
            implementation(libs.sqldelight.android)
            implementation(libs.ktor.client.okhttp)
        }
        iosMain.dependencies {
            implementation(libs.sqldelight.native) // chapter 5
            implementation(libs.ktor.client.darwin) // chapter 7
        }
        wasmJsMain.dependencies {
            implementation(libs.ktor.client.js) // chapter 7
            // chapter 9
            implementation(libs.sqldelight.web)
            npm("@cashapp/sqldelight-sqljs-worker", "2.4.1")
            npm("sql.js", "1.17.0")
            npm("@js-joda/timezone", "2.25.1")
            npmDev("copy-webpack-plugin", "13.0.1")
        }
    }
}

// chapter 5
sqldelight {
    databases {
        create("TheConDb") {
            packageName.set("thecon.db")
            generateAsync.set(true)
        }
    }
}
```

## Checkpoint

One code base on four platforms. Make a task on one and see it arrive on another.

## Exercises

1. Make the rail a bottom bar on phones.
2. Use the camera or a share sheet on one platform only, with the interface pattern.
3. Package the desktop app. `./gradlew :desktopApp:createDistributable` makes a folder you can run without Java installed. Then look up `targetFormats` to make an installer.

Next: [the server](10-server.md).
