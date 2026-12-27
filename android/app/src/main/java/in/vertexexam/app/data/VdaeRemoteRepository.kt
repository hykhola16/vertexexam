package `in`.vertexexam.app.data

import android.content.Context
import android.util.AtomicFile
import dagger.hilt.android.qualifiers.ApplicationContext
import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.core.sdui.SduiSchema
import `in`.vertexexam.core.sdui.UiScreen
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import okhttp3.HttpUrl
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.File
import java.security.MessageDigest
import java.util.concurrent.TimeUnit
import javax.inject.Inject
import javax.inject.Singleton

/** A public CONFIG channel, deliberately separate from the bearer-auth student API client.
 * Network data is display-only. Only HOME schema V1 can be activated by this module.
 */
@Singleton
class VdaeRemoteRepository @Inject constructor(@param:ApplicationContext private val context: Context) {
    data class Active(val document: UiScreen?, val version: Long, val origin: String, val detail: String = "")
    private data class Stored(val raw: String, val version: Long, val sha: String, val parsed: UiScreen)

    companion object {
        const val CHECK_INTERVAL_MS = 60_000L
        const val MAX_MANIFEST_BYTES = 32_768
        const val MAX_SCREEN_BYTES = SduiSchema.MAX_BYTES
        val CAPABILITIES: List<String> = listOf("vertical_list.v1", "section.v1", "hero.v1", "text.v1",
            "exam_card.v1", "native_slot.v1", "divider.v1", "spacer.v1", "navigate.v1")
        fun sha256(bytes: ByteArray): String = MessageDigest.getInstance("SHA-256")
            .digest(bytes).joinToString("") { "%02x".format(it.toInt() and 0xff) }
    }

    private val lock = Mutex()
    private val preferences = context.getSharedPreferences("vdae_public_cache_v1", Context.MODE_PRIVATE)
    private val current = AtomicFile(File(context.noBackupFilesDir, "vdae_home_current.json"))
    private val previous = AtomicFile(File(context.noBackupFilesDir, "vdae_home_previous.json"))
    // Explicit server host, never taken from remotely supplied JSON or a preview document.
    private val apiOrigin: HttpUrl = BuildConfig.API_BASE_URL.toHttpUrl().newBuilder()
        .encodedPath("/api/v2/app/").query(null).fragment(null).build()
    private val http = OkHttpClient.Builder().connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(15, TimeUnit.SECONDS).followRedirects(false).followSslRedirects(false).build()
    private val _active = MutableStateFlow(Active(null, 0L, "native"))
    val active = _active.asStateFlow()

    private fun endpoint(route: String): HttpUrl {
        require(route in listOf("manifest", "screens/HOME", "preview/redeem"))
        return apiOrigin.newBuilder().addEncodedPathSegments(route).build()
    }
    private fun withClient(url: HttpUrl): HttpUrl = url.newBuilder()
        .addQueryParameter("app_version_code", BuildConfig.VERSION_CODE.toString())
        .addQueryParameter("capabilities", CAPABILITIES.joinToString(",")).build()

    private fun request(url: HttpUrl, etag: String? = null): Request = Request.Builder().url(url)
        .header("Accept", "application/json").apply { if (!etag.isNullOrBlank()) header("If-None-Match", etag) }.build()

    /** Bounded read: an attacker-controlled Content-Length or streamed payload cannot exhaust memory. */
    private fun limitedBytes(response: Response, limit: Int): ByteArray {
        val body = response.body ?: error("Empty VDAE body")
        if (body.contentLength() > limit) error("Oversized VDAE response")
        val output = ByteArrayOutputStream()
        body.byteStream().use { stream ->
            val chunk = ByteArray(8192)
            while (true) {
                val count = stream.read(chunk)
                if (count < 0) break
                if (output.size() + count > limit) error("Oversized VDAE response")
                output.write(chunk, 0, count)
            }
        }
        return output.toByteArray()
    }

    private fun read(file: AtomicFile): Stored? {
        return try {
        val bytes = file.openRead().use { stream ->
            val buffer = ByteArrayOutputStream()
            val chunk = ByteArray(8192)
            while(true) {
                val count = stream.read(chunk)
                if(count < 0) break
                if(buffer.size() + count > 2 * MAX_SCREEN_BYTES + 4096) error("Oversize cached document")
                buffer.write(chunk, 0, count)
            }
            buffer.toByteArray()
        }
        val stored = JSONObject(String(bytes, Charsets.UTF_8))
        val raw = stored.getString("raw")
        val sha = stored.getString("sha256")
        val version = stored.getLong("version")
        val content = raw.toByteArray(Charsets.UTF_8)
        if (version < 1 || !sha.matches(Regex("[a-f0-9]{64}")) || sha256(content) != sha) return null
        val parsed = SduiSchema.parse(raw, "HOME", BuildConfig.VERSION_CODE)
        if (parsed.revision != version) return null
        Stored(raw, version, sha, parsed)
        } catch (_: Exception) { null }
    }

    private fun persist(file: AtomicFile, stored: Stored) {
        val payload = JSONObject().put("version", stored.version).put("sha256", stored.sha)
            .put("raw", stored.raw).toString().toByteArray(Charsets.UTF_8)
        val stream = file.startWrite()
        try { stream.write(payload); file.finishWrite(stream) }
        catch (t: Throwable) { file.failWrite(stream); throw t }
    }

    private fun cached(): Stored? = read(current) ?: read(previous)
    suspend fun warmCache() = withContext(Dispatchers.IO) {
        lock.withLock {
            if (preferences.getBoolean("server_disabled", false)) return@withLock
            cached()?.let { _active.value = Active(it.parsed, it.version, "offline-cache") }
        }
    }

    /** Safe to call from HOME resume and periodic worker; mutual exclusion + 60s foreground throttle. */
    suspend fun refresh(force: Boolean = false): Boolean = withContext(Dispatchers.IO) {
        if (!BuildConfig.VDAE_REMOTE_HOME) return@withContext false
        lock.withLock {
            val now = System.currentTimeMillis()
            if (!force && now - preferences.getLong("last_check", 0L) in 0 until CHECK_INTERVAL_MS) return@withLock true
            try {
                // 304 is meaningful only when a valid document remains cached.
                val local = if (preferences.getBoolean("server_disabled", false)) null else cached()
                val tag = if (local != null) preferences.getString("manifest_etag", null) else null
                val manifestUrl = withClient(endpoint("manifest"))
                http.newCall(request(manifestUrl, tag)).execute().use { response ->
                    if (response.code == 304) {
                        if(local == null) error("304 without validated cached configuration")
                        _active.value = Active(local.parsed, local.version, "verified-cache")
                    } else {
                        if (response.code != 200) error("Manifest HTTP ${response.code}")
                        val manifest = JSONObject(String(limitedBytes(response, MAX_MANIFEST_BYTES), Charsets.UTF_8))
                        if (!manifest.optBoolean("ok")) error("Manifest was rejected")
                        val data = manifest.getJSONObject("data")
                        if (!data.getBoolean("available")) {
                            // Intentional publisher disable/incompatibility: do NOT reactivate stale cache.
                            preferences.edit().putBoolean("server_disabled", true).remove("manifest_etag")
                                .putLong("last_check", now).apply()
                            _active.value = Active(null, 0L, "bundled", "no compatible release")
                            return@use
                        }
                        val offer = VdaeReleaseContract.manifest(manifest, BuildConfig.VERSION_CODE,
                            CAPABILITIES.toSet()) ?: error("Missing compatible HOME release")
                        val version = offer.version
                        val digest = offer.sha
                        if (local != null && local.version > version) error("Release version moved backwards")
                        if (local != null && local.version == version && local.sha != digest)
                            error("Immutable release digest changed")
                        val verified = if (local != null && local.version == version && local.sha == digest) local else {
                            val screenUrl = withClient(endpoint("screens/HOME")).newBuilder()
                                .addQueryParameter("release", version.toString()).build()
                            http.newCall(request(screenUrl)).execute().use { screenResponse ->
                                if (screenResponse.code != 200) error("Screen HTTP ${screenResponse.code}")
                                val bytes = limitedBytes(screenResponse, MAX_SCREEN_BYTES)
                                val parsed = VdaeReleaseContract.verify(offer, bytes, BuildConfig.VERSION_CODE,
                                    screenResponse.header("X-VDAE-SHA256"))
                                val raw = bytes.toString(Charsets.UTF_8)
                                Stored(raw, version, digest, parsed)
                            }
                        }
                        if (verified !== local) {
                            // Atomic backup / promotion; previous remains a verified last-known-good snapshot.
                            if (local != null) persist(previous, local)
                            persist(current, verified)
                        }
                        preferences.edit().putBoolean("server_disabled", false)
                            .putString("manifest_etag", response.header("ETag"))
                            .putLong("last_check", now).apply()
                        _active.value = Active(verified.parsed, verified.version, "published")
                    }
                }
                preferences.edit().putLong("last_check", now).apply()
                true
            } catch (e: Exception) {
                if (_active.value.document == null && !preferences.getBoolean("server_disabled", false)) {
                    cached()?.let { _active.value = Active(it.parsed, it.version, "offline-cache") }
                }
                _active.value = _active.value.copy(detail = "Sync deferred: ${e.javaClass.simpleName}")
                false
            }
        }
    }

    /** Test-build only: one-time, 128-bit, short-lived admin-issued code; never persisted or sent as URL. */
    suspend fun redeemPreview(code: String): UiScreen = withContext(Dispatchers.IO) {
        check(BuildConfig.DEBUG) { "Draft preview is not available in production builds" }
        require(code.matches(Regex("VDAE-[a-fA-F0-9]{32}"))) { "Invalid preview code" }
        val json = JSONObject().put("code", code).put("app_version_code", BuildConfig.VERSION_CODE)
            .put("capabilities", CAPABILITIES.joinToString(","))
        val req = Request.Builder().url(endpoint("preview/redeem"))
            .header("Accept", "application/json").post(json.toString().toRequestBody("application/json; charset=utf-8".toMediaType())).build()
        http.newCall(req).execute().use { response ->
            if (response.code != 200) error("Preview code rejected or expired")
            val wrapped = JSONObject(String(limitedBytes(response, 2 * MAX_SCREEN_BYTES + 4096), Charsets.UTF_8))
            if (!wrapped.optBoolean("ok")) error("Preview not authorized")
            val raw = wrapped.getJSONObject("data").getJSONObject("document").toString()
            SduiSchema.parse(raw, "HOME", BuildConfig.VERSION_CODE)
        }
    }
}
