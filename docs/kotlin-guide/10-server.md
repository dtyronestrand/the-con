# 10. Replace the server with Ktor

**Goal:** a Kotlin server that speaks the same three calls, so the client does not change.

**Why last:** you now have a client and tests that define exactly what the server must do.

## The idea

The Laravel server has a table for each model. This one stores every record as JSON in a single `records` table. The server never needs to understand a task. It only has to answer "what changed for this user since this time?" A new kind of record then needs no server change except its name.

The cost is that you can't easily query inside the data on the server. If you later want the server to send reminders for due tasks, give tasks a real table.

## Step 1: the module

Add `":server"` to `settings.gradle.kts`.

**`server/build.gradle.kts`**

```kotlin
plugins {
    alias(libs.plugins.kotlinJvm)
    application
}
application { mainClass.set("thecon.server.MainKt") }
dependencies {
    implementation(project(":core"))
    implementation(libs.ktor.server.core)
    implementation(libs.ktor.server.netty)
    implementation(libs.ktor.server.auth)
    implementation(libs.ktor.server.cors)
    implementation(libs.ktor.server.content.negotiation)
    implementation(libs.ktor.serialization.json)
    implementation(libs.exposed.core)
    implementation(libs.exposed.jdbc)
    implementation(libs.sqlite.jdbc)
    implementation(libs.bcrypt)
    runtimeOnly(libs.logback)
    testImplementation(libs.kotlin.test)
    testImplementation(libs.ktor.server.test.host)
    testImplementation(libs.ktor.client.content.negotiation)
}
```

It uses `core` and not `shared`. `PushRequest`, `LoginResponse` and `WireJson` are the same classes the client uses, so the two sides can't disagree about the format.

## Step 2: storage

Exposed is a Kotlin library for SQL. Tables are objects, and queries are checked by the compiler.

**`server/src/main/kotlin/thecon/server/Store.kt`**

```kotlin
package thecon.server

import at.favre.lib.crypto.bcrypt.BCrypt
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.jsonObject
import org.jetbrains.exposed.v1.core.Table
import org.jetbrains.exposed.v1.core.and
import org.jetbrains.exposed.v1.core.eq
import org.jetbrains.exposed.v1.core.greaterEq
import org.jetbrains.exposed.v1.jdbc.Database
import org.jetbrains.exposed.v1.jdbc.SchemaUtils
import org.jetbrains.exposed.v1.jdbc.insert
import org.jetbrains.exposed.v1.jdbc.selectAll
import org.jetbrains.exposed.v1.jdbc.transactions.transaction
import org.jetbrains.exposed.v1.jdbc.upsert
import thecon.core.PushRequest
import thecon.core.newId
import thecon.core.toPullKeys
import java.security.MessageDigest
import java.security.SecureRandom
import kotlin.time.Clock
import kotlin.time.Instant

private object Users : Table("users") {
    val id = varchar("id", 36)
    val email = varchar("email", 255).uniqueIndex()
    val passwordHash = varchar("password_hash", 100)
    override val primaryKey = PrimaryKey(id)
}

private object Tokens : Table("tokens") {
    val hash = varchar("hash", 64)
    val userId = varchar("user_id", 36)
    override val primaryKey = PrimaryKey(hash)
}

private object Records : Table("records") {
    val userId = varchar("user_id", 36)
    val type = varchar("type", 40)
    val recordId = varchar("record_id", 36)
    val payload = text("payload")
    val updatedAt = long("updated_at")
    val deletedAt = long("deleted_at").nullable()
    override val primaryKey = PrimaryKey(userId, type, recordId)
}

val SYNCED_TABLES = setOf("categories", "services", "notes", "tasks")

class Store(jdbcUrl: String, private val clock: Clock = Clock.System) {
    private val db = Database.connect(jdbcUrl)

    init {
        transaction(db) { SchemaUtils.create(Users, Tokens, Records) }
    }

    fun createUser(email: String, password: String) {
        val hashed = BCrypt.withDefaults().hashToString(12, password.toCharArray())
        transaction(db) {
            Users.insert {
                it[id] = newId()
                it[Users.email] = email.lowercase()
                it[passwordHash] = hashed
            }
        }
    }

    /** Returns a new token, or null if the email or password is wrong. */
    fun login(email: String, password: String): String? = transaction(db) {
        val user = Users.selectAll().where { Users.email eq email.lowercase() }.singleOrNull()
            ?: return@transaction null
        val matches = BCrypt.verifyer().verify(password.toCharArray(), user[Users.passwordHash]).verified
        if (!matches) return@transaction null
        val token = ByteArray(32).also(SecureRandom()::nextBytes).toHexString()
        Tokens.insert {
            it[hash] = sha256(token)
            it[userId] = user[Users.id]
        }
        token
    }

    fun userIdFor(token: String): String? = transaction(db) {
        Tokens.selectAll().where { Tokens.hash eq sha256(token) }.singleOrNull()?.get(Tokens.userId)
    }

    fun push(user: String, change: PushRequest) {
        val now = clock.now().toEpochMilliseconds()
        transaction(db) {
            Records.upsert {
                it[userId] = user
                it[type] = change.table
                it[recordId] = change.modelUuid
                it[payload] = change.payload.toString()
                it[updatedAt] = now
                it[deletedAt] = if (change.action == "deleted") now else null
            }
        }
    }

    fun pull(user: String, since: Instant?): Map<String, List<JsonObject>> = transaction(db) {
        val from = since?.toEpochMilliseconds() ?: 0
        Records.selectAll()
            .where { (Records.userId eq user) and (Records.updatedAt greaterEq from) }
            .groupBy({ it[Records.type] }) { row ->
                val deletedAt = row[Records.deletedAt]
                    ?.let { JsonPrimitive(Instant.fromEpochMilliseconds(it).toString()) }
                    ?: JsonNull
                JsonObject(Json.parseToJsonElement(row[Records.payload]).jsonObject.toPullKeys() + ("deleted_at" to deletedAt))
            }
    }
}

private fun sha256(text: String): String =
    MessageDigest.getInstance("SHA-256").digest(text.encodeToByteArray()).toHexString()
```

- **Passwords** are hashed with bcrypt, which is slow on purpose. **Tokens** are random and long, so a fast hash is enough. Storing only the hash means a stolen database contains no usable tokens.
- **Deleted records stay as tombstones.** A device that was offline has to be told about the deletion later.
- `updatedAt` uses the server's clock, never the client's. Device clocks are often wrong.
- Every query filters by `userId`. Leave that out once, and users see each other's data.

## Step 3: the routes

**`server/src/main/kotlin/thecon/server/Main.kt`**

```kotlin
package thecon.server

import io.ktor.http.HttpHeaders
import io.ktor.http.HttpStatusCode
import io.ktor.serialization.kotlinx.json.json
import io.ktor.server.application.Application
import io.ktor.server.application.install
import io.ktor.server.auth.Authentication
import io.ktor.server.auth.UserIdPrincipal
import io.ktor.server.auth.authenticate
import io.ktor.server.auth.bearer
import io.ktor.server.auth.principal
import io.ktor.server.engine.embeddedServer
import io.ktor.server.netty.Netty
import io.ktor.server.plugins.contentnegotiation.ContentNegotiation
import io.ktor.server.plugins.cors.routing.CORS
import io.ktor.server.request.receive
import io.ktor.server.response.respond
import io.ktor.server.routing.RoutingContext
import io.ktor.server.routing.get
import io.ktor.server.routing.post
import io.ktor.server.routing.routing
import kotlinx.datetime.LocalDateTime
import kotlinx.datetime.TimeZone
import kotlinx.datetime.toInstant
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import thecon.core.LoginRequest
import thecon.core.LoginResponse
import thecon.core.PullResponse
import thecon.core.PushRequest
import thecon.core.WireJson

fun main(args: Array<String>) {
    val store = Store("jdbc:sqlite:server.db")
    if (args.firstOrNull() == "create-user") {
        store.createUser(args[1], args[2])
        println("Created ${args[1]}")
        return
    }
    embeddedServer(Netty, port = 8080) { theConServer(store) }.start(wait = true)
}

fun Application.theConServer(store: Store) {
    install(ContentNegotiation) { json(WireJson) }
    install(CORS) {
        allowHost("localhost:8081")
        allowHeader(HttpHeaders.Authorization)
        allowHeader(HttpHeaders.ContentType)
    }
    install(Authentication) {
        bearer("token") {
            authenticate { credential -> store.userIdFor(credential.token)?.let(::UserIdPrincipal) }
        }
    }
    routing {
        post("/api/login") {
            val (email, password) = call.receive<LoginRequest>()
            val token = store.login(email, password)
            if (token == null) call.respond(HttpStatusCode.Unauthorized) else call.respond(LoginResponse(token))
        }
        authenticate("token") {
            get("/api/services/pull") {
                val since = call.queryParameters["since"]
                    ?.let { LocalDateTime.parse(it.replace(' ', 'T')).toInstant(TimeZone.UTC) }
                val changes = store.pull(userId(), since)
                call.respond(PullResponse(JsonObject(changes.mapValues { JsonArray(it.value) })))
            }
            post("/api/services/push") {
                val change = call.receive<PushRequest>()
                if (change.table !in SYNCED_TABLES) return@post call.respond(HttpStatusCode.UnprocessableEntity)
                store.push(userId(), change)
                call.respond(HttpStatusCode.NoContent)
            }
        }
    }
}

private fun RoutingContext.userId(): String = call.principal<UserIdPrincipal>()!!.name
```

`install` adds a feature to the server, like middleware. `authenticate("token") { }` guards everything inside it, like `Route::middleware('auth:sanctum')`.

Without a logging setup, Ktor prints a flood of debug lines:

**`server/src/main/resources/logback.xml`**

```xml
<configuration>
    <appender name="STDOUT" class="ch.qos.logback.core.ConsoleAppender">
        <encoder><pattern>%d{HH:mm:ss} %-5level %logger{20} %msg%n</pattern></encoder>
    </appender>
    <root level="INFO"><appender-ref ref="STDOUT" /></root>
</configuration>
```

There is one mismatch to fix in the client. The server reads `since` as UTC, and the client sends New York time. In `AppContainer`, change `serverZone` to `TimeZone.UTC`. If you forget, each pull repeats the last few hours of changes, which is wasteful but harmless.

## Step 4: test the whole round trip

**`server/src/test/kotlin/thecon/server/ServerTest.kt`**

```kotlin
package thecon.server

import io.ktor.client.call.body
import io.ktor.client.plugins.contentnegotiation.ContentNegotiation
import io.ktor.client.request.*
import io.ktor.http.*
import io.ktor.serialization.kotlinx.json.json
import io.ktor.server.testing.testApplication
import kotlinx.serialization.json.*
import thecon.core.*
import java.nio.file.Files
import kotlin.test.*
import kotlin.time.Instant

class ServerTest {
    @Test
    fun `a pushed task comes back on the next pull`() = testApplication {
        val store = Store("jdbc:sqlite:${Files.createTempFile("thecon", ".db")}")
        store.createUser("me@example.com", "secret")
        application { theConServer(store) }
        val client = createClient { install(ContentNegotiation) { json(WireJson) } }

        assertEquals(HttpStatusCode.Unauthorized, client.get("/api/services/pull").status)

        val token = client.post("/api/login") {
            contentType(ContentType.Application.Json)
            setBody(LoginRequest("me@example.com", "secret"))
        }.body<LoginResponse>().accessToken

        val task = Task(name = "Write a server", noteId = "n1", createdAt = Instant.parse("2026-09-02T12:00:00Z"))
        suspend fun push(action: String) = client.post("/api/services/push") {
            bearerAuth(token); contentType(ContentType.Application.Json)
            setBody(PushRequest("tasks", task.id, WireJson.encodeToJsonElement(task.toRow()).jsonObject, action))
        }
        suspend fun pull(since: String? = null) =
            client.get("/api/services/pull") { bearerAuth(token); parameter("since", since) }.body<PullResponse>()

        assertEquals(HttpStatusCode.NoContent, push("updated").status)
        val row = pull().rows("tasks").single()
        assertEquals(task, WireJson.decodeFromJsonElement<TaskRow>(row.toLocalKeys()).toTask(task.createdAt))
        assertFalse(row.isTombstone)

        push("deleted")
        assertTrue(pull().rows("tasks").single().isTombstone)
        assertTrue(pull("2999-01-01 00:00:00").rows("tasks").isEmpty())
        assertEquals(HttpStatusCode.Unauthorized, client.post("/api/login") {
            contentType(ContentType.Application.Json); setBody(LoginRequest("me@example.com", "wrong"))
        }.status)
    }
}
```

Kotlin allows a sentence as a function name between backticks. It works well for tests that only run on the JVM.

## Step 5: run it

```bash
./gradlew :server:test
```

```bash
./gradlew :server:run --args="create-user you@example.com a-long-password"
```

```bash
./gradlew :server:run
```

## Checkpoint

Start the server and two clients, for example desktop and web. Sign in on both and watch a task travel between them.

## Before you put it on the internet

- Put it behind HTTPS, with a reverse proxy such as Caddy.
- Limit login attempts. Ktor has a `RateLimit` plugin.
- Let tokens expire, and add a way to revoke them.
- Limit the size of a push.
- Replace `localhost:8081` in the CORS settings with the real address of your web app.
- Back up `server.db`.

To move your data, sign in to the Laravel server on one device and sync. Then copy every local record into the outbox, switch the address, sign in to the new server and push. Keep the old server until you have checked the result.

## What is still missing

| Feature today | How to approach it |
| --- | --- |
| Google Calendar as tasks | OAuth with a browser redirect, which differs on each platform. Consider doing it on the server, which then pushes tasks to the clients. `calendar_id` is already in the model. |
| Outlook | The PHP has the sign-in, but no route uses `CalendarController::index`. Decide whether you still want it. |
| Rich text in notes | See [chapter 6](06-notes-and-services.md#notes-contain-html). |
| Two-factor sign-in | Only matters if others use your server. |
| Subtasks and the task dialog | `Task.subTasks` is stored and synced. It needs a screen. |

Congratulations. You now have a Kotlin app from the database to the screen, on four platforms, with its own server.
