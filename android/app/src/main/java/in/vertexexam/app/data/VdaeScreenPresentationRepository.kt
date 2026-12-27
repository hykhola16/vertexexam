package `in`.vertexexam.app.data

import android.content.Context
import android.util.AtomicFile
import dagger.hilt.android.qualifiers.ApplicationContext
import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.core.sdui.PresentationBundle
import `in`.vertexexam.core.sdui.ScreenPresentationSchema
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.File
import java.util.concurrent.TimeUnit
import javax.inject.Inject
import javax.inject.Singleton

/** Separate verified channel: one presentation bundle for 27 routes, not an executable UI update.
 * Never carries auth headers, student data, JavaScript, image URLs or exam/business logic.
 */
@Singleton
class VdaeScreenPresentationRepository @Inject constructor(@param:ApplicationContext private val context: Context) {
    data class State(val bundle: PresentationBundle? = null, val origin: String = "native", val detail: String = "")
    private val _active = MutableStateFlow(State())
    val active = _active.asStateFlow()
    private val lock = Mutex()
    private val preferences = context.getSharedPreferences("vdae_shell_bundle_v1", Context.MODE_PRIVATE)
    private val cache = AtomicFile(File(context.noBackupFilesDir, "vdae_presentation_bundle.json"))
    private val previous = AtomicFile(File(context.noBackupFilesDir, "vdae_presentation_previous.json"))
    private val origin = BuildConfig.API_BASE_URL.toHttpUrl().newBuilder()
        .encodedPath("/api/v2/app/presentations/").query(null).fragment(null).build()
    private val http = OkHttpClient.Builder().followRedirects(false).followSslRedirects(false)
        .connectTimeout(10, TimeUnit.SECONDS).readTimeout(15, TimeUnit.SECONDS).build()
    private val digestRegex = Regex("[0-9a-f]{64}")
    private val MAX_MANIFEST_BYTES = 8192
    private val CHECK_INTERVAL_MS = 60_000L

    private fun endpoint(name: String) = origin.newBuilder()
        .addPathSegment(name).addQueryParameter("app_version_code", BuildConfig.VERSION_CODE.toString())
        .addQueryParameter("capabilities", ScreenPresentationSchema.CAPABILITY).build()
    private fun readBounded(stream: java.io.InputStream, limit: Int): ByteArray {
        val out = ByteArrayOutputStream()
        stream.use { input ->
            val buffer = ByteArray(8192)
            while(true) {
                val n = input.read(buffer)
                if(n < 0) break
                check(out.size() + n <= limit) { "Excessive presentation payload" }
                out.write(buffer, 0, n)
            }
        }
        return out.toByteArray()
    }
    private data class Stored(val payload: String, val sha: String, val doc: PresentationBundle)
    private fun readCache(file: AtomicFile): Stored? = try {
        val data = JSONObject(String(readBounded(file.openRead(), ScreenPresentationSchema.MAX_BYTES * 2 + 2048), Charsets.UTF_8))
        val raw = data.getString("raw")
        val sha = data.getString("sha256")
        require(sha.matches(digestRegex) && VdaeRemoteRepository.sha256(raw.toByteArray(Charsets.UTF_8)) == sha)
        val parsed = ScreenPresentationSchema.parse(raw, BuildConfig.VERSION_CODE)
        require(parsed.version == data.getLong("version"))
        Stored(raw, sha, parsed)
    } catch (_: Exception) { null }
    private fun cached(): Stored? = readCache(cache) ?: readCache(previous)
    private fun persist(file: AtomicFile, stored: Stored) {
        val payload = JSONObject().put("raw", stored.payload).put("sha256", stored.sha)
            .put("version", stored.doc.version).toString().toByteArray(Charsets.UTF_8)
        val output = file.startWrite()
        try { output.write(payload); file.finishWrite(output) }
        catch(t: Throwable) { file.failWrite(output); throw t }
    }
    data class NativeDraft(val screen: `in`.vertexexam.core.sdui.ScreenPresentation,
        val images: Map<Int,ByteArray>)
    /** One-time DEBUG-only draft and verified images. Never persisted or merged into releases. */
    suspend fun redeemDraft(code:String): NativeDraft = withContext(Dispatchers.IO) {
        require(BuildConfig.DEBUG && code.matches(Regex("VDAE-[a-fA-F0-9]{32}")))
        val endpoint=BuildConfig.API_BASE_URL.toHttpUrl().newBuilder()
            .encodedPath("/api/v2/app/preview/redeem").build()
        val body=JSONObject().put("code",code).put("app_version_code",BuildConfig.VERSION_CODE)
            .put("capabilities",ScreenPresentationSchema.CAPABILITY).toString()
            .toRequestBody("application/json".toMediaType())
        http.newCall(Request.Builder().url(endpoint).post(body).header("Accept","application/json").build())
            .execute().use { response ->
                require(response.code==200) { "Preview unavailable" }
                val raw=String(readBounded(response.body?.byteStream() ?: error("Preview empty"),
                    1024*1024),Charsets.UTF_8)
                val envelope=JSONObject(raw);require(envelope.getBoolean("ok"))
                val payload=envelope.getJSONObject("data")
                val screen=payload.getString("screenId")
                val bundle=ScreenPresentationSchema.parse(payload.getJSONObject("previewBundle").toString(),
                    BuildConfig.VERSION_CODE)
                require(bundle.screens.size==1)
                val selected=bundle.screens[screen] ?: error("Preview screen mismatch")
                val expected=selected.widgets.mapNotNull{it.media}.associateBy{it.id}
                val images=mutableMapOf<Int,ByteArray>()
                val entries=payload.optJSONArray("previewImages") ?: org.json.JSONArray()
                require(entries.length()<=expected.size && entries.length()<=16)
                var total=0
                for(i in 0 until entries.length()) {
                    val item=entries.getJSONObject(i)
                    require(item.keys().asSequence().toSet()==setOf("id","sha256","mime","dataBase64"))
                    val id=item.getInt("id");val meta=expected[id] ?: error("Unknown preview asset")
                    require(item.getString("sha256")==meta.sha256 && item.getString("mime")==meta.mime)
                    val bytes=android.util.Base64.decode(item.getString("dataBase64"),android.util.Base64.DEFAULT)
                    require(bytes.size==meta.bytes && VdaeRemoteRepository.sha256(bytes)==meta.sha256)
                    total+=bytes.size;require(total<=524288 && images.put(id,bytes)==null)
                }
                NativeDraft(selected,images)
            }
    }
    suspend fun warmCache() = withContext(Dispatchers.IO) {
        if (!BuildConfig.VDAE_SCREEN_PRESENTATIONS) return@withContext
        lock.withLock {
            if (!preferences.getBoolean("disabled_by_server", false))
                cached()?.let { _active.value = State(it.doc, "offline-cache") }
        }
    }
    suspend fun refresh(force: Boolean = false): Boolean = withContext(Dispatchers.IO) {
        if (!BuildConfig.VDAE_SCREEN_PRESENTATIONS) return@withContext false
        lock.withLock {
            val now = System.currentTimeMillis()
            if(!force && now - preferences.getLong("last_check", 0L) in 0 until CHECK_INTERVAL_MS)
                return@withLock true
            try {
                val local = if(preferences.getBoolean("disabled_by_server", false)) null else cached()
                val reqBuilder=Request.Builder().url(endpoint("manifest")).header("Accept","application/json")
                // A corrupted current file may have fallen back to a previous release.
                // Do not issue a conditional request for the newer release's ETag in that case.
                if(local!=null && readCache(cache)?.doc?.version==local.doc.version)
                    preferences.getString("etag",null)?.let { reqBuilder.header("If-None-Match",it) }
                http.newCall(reqBuilder.build()).execute().use { response ->
                    if(response.code == 304) {
                        check(local!=null) { "Manifest 304 without cached layout" }
                        _active.value = State(local.doc, "verified-cache")
                    } else {
                        check(response.code == 200) { "Manifest HTTP ${response.code}" }
                        val envelope=JSONObject(String(readBounded(response.body?.byteStream()
                            ?: error("Missing manifest"),MAX_MANIFEST_BYTES),Charsets.UTF_8))
                        require(envelope.getBoolean("ok"))
                        val data=envelope.getJSONObject("data")
                        if(!data.getBoolean("available")) {
                            preferences.edit().putBoolean("disabled_by_server",true)
                                .remove("etag").putLong("last_check",now).apply()
                            _active.value=State(null,"native","No compatible published bundle")
                            return@use
                        }
                        require(data.getInt("schemaVersion")==4)
                        val version=data.getLong("releaseVersion")
                        val size=data.getInt("bytes")
                        val sha=data.getString("sha256")
                        val min=data.getInt("minAppVersionCode")
                        val caps=data.getJSONArray("requiredCapabilities")
                        val path=data.getString("path")
                        require(version>=1L && size in 1..ScreenPresentationSchema.MAX_BYTES)
                        require(sha.matches(digestRegex) && min==ScreenPresentationSchema.MIN_ANDROID_VERSION)
                        require(caps.length()==1 && caps.getString(0)==ScreenPresentationSchema.CAPABILITY)
                        require(path=="/api/v2/app/presentations/bundle?release=$version")
                        if(local!=null && local.doc.version>version) error("Release rollback must increment version")
                        if(local!=null && local.doc.version==version && local.sha!=sha)
                            error("Immutable version digest changed")
                        val stored = if(local!=null && local.doc.version==version && local.sha==sha) local else {
                            val url=endpoint("bundle").newBuilder().addQueryParameter("release",version.toString()).build()
                            http.newCall(Request.Builder().url(url).header("Accept","application/json").build())
                                .execute().use { content ->
                                    check(content.code==200) { "Bundle HTTP ${content.code}" }
                                    val bytes=readBounded(content.body?.byteStream() ?: error("No bundle"),
                                        ScreenPresentationSchema.MAX_BYTES)
                                    require(bytes.size==size && VdaeRemoteRepository.sha256(bytes)==sha)
                                    require(content.header("X-VDAE-SHA256")==sha)
                                    val raw=String(bytes,Charsets.UTF_8)
                                    val parsed=ScreenPresentationSchema.parse(raw,BuildConfig.VERSION_CODE)
                                    require(parsed.version==version)
                                    Stored(raw,sha,parsed)
                                }
                        }
                        if(stored !== local) {
                            // AtomicFile preserves the old file on a failed write; a verified
                            // last-known-good backup also survives a corrupt current file.
                            if(local != null) persist(previous,local)
                            persist(cache,stored)
                        }
                        preferences.edit().putBoolean("disabled_by_server",false)
                            .putLong("last_check",now).putString("etag",response.header("ETag")).apply()
                        _active.value=State(stored.doc,"published")
                    }
                }
                preferences.edit().putLong("last_check",now).apply()
                true
            } catch(e:Exception) {
                if(_active.value.bundle==null && !preferences.getBoolean("disabled_by_server",false))
                    cached()?.let { _active.value=State(it.doc,"offline-cache") }
                _active.value=_active.value.copy(detail="Sync deferred: ${e.javaClass.simpleName}")
                false
            }
        }
    }
}
