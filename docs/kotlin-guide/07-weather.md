# 7. Weather: calling an HTTP API

**Goal:** search for a place and show its forecast.

**Why now:** it is a small, read-only use of the network. You learn the HTTP client here, before sync adds the hard parts.

Today the browser asks Laravel and Laravel asks weather.gov. The app can now ask weather.gov itself, so `WeatherController` has no replacement.

## Step 1: the client

Add the Ktor dependencies marked `chapter 7` in the [finished build file](09-platforms.md#the-finished-build-file). The shared code uses `ktor-client-core`, and each platform adds an **engine** that does the real work: OkHttp on the JVM and Android, Apple's own on iOS, and `fetch` in the browser.

**`shared/src/commonMain/kotlin/thecon/net/Http.kt`**

```kotlin
package thecon.net

import io.ktor.client.HttpClient
import io.ktor.client.plugins.HttpTimeout
import io.ktor.client.plugins.contentnegotiation.ContentNegotiation
import io.ktor.serialization.kotlinx.json.json
import kotlinx.coroutines.CancellationException
import thecon.core.WireJson

/** `HttpClient()` picks up whichever engine the platform has as a dependency. */
fun createHttpClient(base: HttpClient = HttpClient()): HttpClient = base.config {
    install(ContentNegotiation) { json(WireJson) }
    install(HttpTimeout) { requestTimeoutMillis = 10_000 }
}

/**
 * Runs a request and returns null if it failed.
 * It catches Throwable because a failed fetch in the browser is not an Exception.
 */
suspend fun <T : Any> reachServer(request: suspend () -> T): T? =
    try {
        request()
    } catch (e: CancellationException) {
        throw e
    } catch (e: Throwable) {
        println("Request failed: $e")
        null
    }
```

`reachServer` has one subtle part. Cancelling a coroutine works by throwing `CancellationException`. If you catch everything and swallow that one, cancelled work keeps going. Always throw it again.

## Step 2: the API

**`shared/src/commonMain/kotlin/thecon/weather/WeatherApi.kt`**

```kotlin
package thecon.weather

import io.ktor.client.HttpClient
import io.ktor.client.call.body
import io.ktor.client.request.get
import io.ktor.client.request.header
import io.ktor.client.request.parameter
import io.ktor.http.HttpHeaders
import kotlinx.serialization.Serializable

@Serializable
data class Place(val lat: String, val lon: String, val display_name: String) {
    val shortName: String get() = display_name.substringBefore(',')
}

@Serializable
data class ForecastPeriod(
    val number: Int,
    val name: String,
    val temperature: Int,
    val temperatureUnit: String,
    val shortForecast: String,
    val detailedForecast: String,
)

@Serializable
private data class PointResponse(val properties: Properties) {
    @Serializable
    data class Properties(val forecast: String)
}

@Serializable
private data class ForecastResponse(val properties: Properties) {
    @Serializable
    data class Properties(val periods: List<ForecastPeriod>)
}

class WeatherApi(private val client: HttpClient, private val userAgent: String) {
    private val gridUrls = mutableMapOf<String, String>()

    suspend fun findPlace(query: String): Place? =
        client.get("https://nominatim.openstreetmap.org/search") {
            header(HttpHeaders.UserAgent, userAgent)
            parameter("q", query)
            parameter("format", "json")
            parameter("limit", 1)
        }.body<List<Place>>().firstOrNull()

    suspend fun forecast(place: Place): List<ForecastPeriod> {
        val point = "${place.lat.toCoordinate()},${place.lon.toCoordinate()}"
        val url = gridUrls.getOrPut(point) {
            get<PointResponse>("https://api.weather.gov/points/$point").properties.forecast
        }
        return get<ForecastResponse>(url).properties.periods
    }

    private suspend inline fun <reified T> get(url: String): T =
        client.get(url) { header(HttpHeaders.UserAgent, userAgent) }.body()
}

/** weather.gov redirects coordinates that have more than four decimals. */
private fun String.toCoordinate(): String =
    if ('.' in this) substringBefore('.') + "." + substringAfter('.').take(4).trimEnd('0').ifEmpty { "0" } else this
```

- The `@Serializable` classes list only the fields you use, since `WireJson` ignores the rest. In `WeatherWidget.vue` this data is `any`. Here a typo does not compile.
- `body()` decides what to parse from the type you ask for.
- Put your own contact address in the `User-Agent` in `AppContainer`. Both services ask for one. The PHP version has a personal email address committed in the source, so consider a different one.

## Step 3: state for a screen that can fail

**`shared/src/commonMain/kotlin/thecon/ui/WeatherViewModel.kt`**

```kotlin
package thecon.ui

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import thecon.net.reachServer
import thecon.weather.ForecastPeriod
import thecon.weather.WeatherApi

sealed interface WeatherUiState {
    data object Idle : WeatherUiState
    data object Loading : WeatherUiState
    data class Loaded(val place: String, val periods: List<ForecastPeriod>) : WeatherUiState
    data class Failed(val message: String) : WeatherUiState
}

class WeatherViewModel(private val api: WeatherApi) : ViewModel() {
    private val _state = MutableStateFlow<WeatherUiState>(WeatherUiState.Idle)
    val state: StateFlow<WeatherUiState> = _state.asStateFlow()
    private var search: Job? = null

    fun search(query: String) {
        if (query.isBlank()) return
        search?.cancel()
        search = viewModelScope.launch {
            _state.value = WeatherUiState.Loading
            _state.value = reachServer { load(query) } ?: WeatherUiState.Failed("Weather unavailable.")
        }
    }

    private suspend fun load(query: String): WeatherUiState {
        val place = api.findPlace(query)
            ?: return WeatherUiState.Failed("Location not found. Try a different search.")
        return WeatherUiState.Loaded(place.shortName, api.forecast(place).take(3))
    }
}
```

`WeatherWidget.vue` has separate `loading`, `error` and `weather` values, which can contradict each other. The sealed interface allows exactly one state at a time.

Keeping the `Job` lets a new search cancel the old one, so a slow early answer can't overwrite a newer one.

**`shared/src/commonMain/kotlin/thecon/ui/WeatherScreen.kt`**

```kotlin
package thecon.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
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
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle

@Composable
fun WeatherScreen(viewModel: WeatherViewModel) {
    val state by viewModel.state.collectAsStateWithLifecycle()
    var query by rememberSaveable { mutableStateOf("") }

    Column(Modifier.verticalScroll(rememberScrollState()), Arrangement.spacedBy(12.dp)) {
        OutlinedTextField(
            value = query,
            onValueChange = { query = it },
            label = { Text("Location") },
            singleLine = true,
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
            keyboardActions = KeyboardActions(onSearch = { viewModel.search(query) }),
        )
        when (val current = state) {
            WeatherUiState.Idle -> Text("Enter a city or address.", color = Lcars.InkMuted)
            WeatherUiState.Loading -> Text("Locating")
            is WeatherUiState.Failed -> Text(current.message, color = Lcars.Warn)
            is WeatherUiState.Loaded -> {
                Text(current.place.uppercase(), color = Lcars.Frame, fontSize = 20.sp)
                current.periods.forEach { period ->
                    Column(Modifier.fillMaxWidth().background(Lcars.Surface).padding(16.dp)) {
                        Text("${period.name}: ${period.temperature}°${period.temperatureUnit}", fontSize = 20.sp)
                        Text(period.shortForecast)
                    }
                }
            }
        }
    }
}
```

Inside each `is` branch, Kotlin knows the exact type, so `current.periods` just works. This is a **smart cast**.

## Step 4: add it to the app

Add `Weather("03", "Weather")` to `Section`, `WeatherApi` to `AppContainer` and a branch to the `when`, as you did for notes.

## Step 5: test without the network

**`shared/src/jvmTest/kotlin/thecon/WeatherApiTest.kt`**

```kotlin
package thecon

import io.ktor.client.HttpClient
import io.ktor.client.engine.mock.MockEngine
import io.ktor.client.engine.mock.respond
import io.ktor.http.HttpHeaders
import io.ktor.http.headersOf
import kotlinx.coroutines.test.runTest
import thecon.net.createHttpClient
import thecon.weather.Place
import thecon.weather.WeatherApi
import kotlin.test.Test
import kotlin.test.assertEquals

class WeatherApiTest {
    private val requests = mutableListOf<String>()
    private val client = createHttpClient(
        HttpClient(
            MockEngine { request ->
                requests += request.url.encodedPath
                val body = if (request.url.encodedPath.startsWith("/points")) {
                    """{"properties":{"forecast":"https://api.weather.gov/forecast"}}"""
                } else {
                    """{"properties":{"periods":[{"number":1,"name":"Tonight","temperature":60,
                        "temperatureUnit":"F","shortForecast":"Clear","detailedForecast":"Clear."}]}}"""
                }
                respond(body, headers = headersOf(HttpHeaders.ContentType, "application/geo+json"))
            },
        ),
    )

    @Test
    fun theGridAddressIsOnlyLookedUpOnce() = runTest {
        val api = WeatherApi(client, userAgent = "test")
        val richmond = Place("37.5407246", "-77.4360481", "Richmond, Virginia")

        assertEquals("Tonight", api.forecast(richmond).single().name)
        api.forecast(richmond)

        assertEquals(listOf("/points/37.5407,-77.436", "/forecast", "/forecast"), requests)
    }
}
```

`MockEngine` replaces the engine, so everything above it is the real code.

## Checkpoint

```bash
./gradlew :shared:jvmTest :desktopApp:run
```

Search for a US city. weather.gov only covers the United States, so anywhere else gives "Weather unavailable".

## Exercises

1. Show `detailedForecast` in a dialog.
2. Remember the last place with the `settings` table, and load it on start.
3. **Use the device's location.** Write an interface `LocationProvider` with `suspend fun current(): Place?` in `commonMain`. Return null on desktop, and write the Android version after chapter 9. Use the same pattern as `DriverFactory`.

Next: [sync](08-sync.md).
