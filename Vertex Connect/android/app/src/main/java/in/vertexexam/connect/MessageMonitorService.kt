package `in`.vertexexam.connect

import android.Manifest
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.media.AudioAttributes
import android.media.RingtoneManager
import android.os.Build
import android.os.IBinder
import android.os.PowerManager
import android.provider.Settings
import kotlinx.coroutines.*
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.util.UUID
import java.util.concurrent.TimeUnit

internal const val CONNECT_API_BASE = "https://vertexexam.in/api/vertex-connect"
internal const val EXTRA_CHAT_ID = "vertex_connect_chat_id"
internal object Monitor {
    const val ALERTS = "vertex_connect_messages_v1"
    const val SERVICE = "vertex_connect_monitor_v1"
    private const val PREFS = "vertex_connect_monitor"
    private fun prefs(c: Context) = c.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
    fun enabled(c: Context) = prefs(c).getBoolean("enabled", true)
    fun setEnabled(c: Context, value: Boolean) { prefs(c).edit().putBoolean("enabled", value).apply() }
    fun asked(c: Context) = prefs(c).getBoolean("permission_asked", false)
    fun markAsked(c: Context) { prefs(c).edit().putBoolean("permission_asked", true).apply() }
    @Synchronized fun device(c: Context): String {
        prefs(c).getString("device", null)?.let { return it }
        return UUID.randomUUID().toString().also { check(prefs(c).edit().putString("device", it).commit()) }
    }
    fun status(c: Context) = prefs(c).getString("status", "Not started").orEmpty()
    fun status(c: Context, value: String) { prefs(c).edit().putString("status", value).apply() }
    fun lastSuccess(c: Context) = prefs(c).getLong("last_success", 0)
    fun success(c: Context) { prefs(c).edit().putLong("last_success", System.currentTimeMillis()).putString("status", "Connected").apply() }
    fun allowed(c: Context): Boolean {
        val nm = c.getSystemService(NotificationManager::class.java)
        return (Build.VERSION.SDK_INT < 33 || c.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED) && nm.areNotificationsEnabled() && nm.getNotificationChannel(ALERTS)?.importance != NotificationManager.IMPORTANCE_NONE
    }
    fun createChannels(c: Context) {
        val nm = c.getSystemService(NotificationManager::class.java)
        val audio = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
        nm.createNotificationChannel(NotificationChannel(ALERTS, "New WhatsApp messages", NotificationManager.IMPORTANCE_HIGH).apply {
            description = "Customer message tone, vibration and lock screen alerts"
            setSound(RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION), audio)
            enableVibration(true); vibrationPattern = longArrayOf(0, 220, 120, 220)
            lockscreenVisibility = Notification.VISIBILITY_PRIVATE
        })
        nm.createNotificationChannel(NotificationChannel(SERVICE, "Background connection", NotificationManager.IMPORTANCE_LOW).apply {
            description = "Shows when direct server monitoring is running"
            setSound(null, null); enableVibration(false); setShowBadge(false)
        })
    }
    fun start(c: Context) {
        createChannels(c)
        if (!enabled(c) || !allowed(c) || SecureSession(c).load().isBlank()) return
        runCatching { c.startForegroundService(Intent(c, MessageMonitorService::class.java)) }
            .onFailure { status(c, "Could not start; open the app and try again") }
    }
    fun stop(c: Context) {
        c.stopService(Intent(c, MessageMonitorService::class.java))
        c.getSystemService(NotificationManager::class.java).cancelAll()
        status(c, "Stopped")
    }
    fun channelSettings(c: Context) {
        c.startActivity(Intent(Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, c.packageName).putExtra(Settings.EXTRA_CHANNEL_ID, ALERTS).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    }
    fun batterySettings(c: Context) {
        runCatching { c.startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
            .onFailure { c.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, android.net.Uri.parse("package:${c.packageName}")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
    }
    fun batteryExempt(c: Context) = c.getSystemService(PowerManager::class.java).isIgnoringBatteryOptimizations(c.packageName)
    fun open(c: Context, chatId: Long = 0, key: String = "monitor"): PendingIntent {
        val i = Intent(c, MainActivity::class.java).apply {
            action = "${c.packageName}.OPEN_CHAT"
            data = android.net.Uri.parse("vertexconnect://notification/$key")
            flags = Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
            putExtra(EXTRA_CHAT_ID, chatId)
        }
        return PendingIntent.getActivity(c, 0, i, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
    }
    fun test(c: Context) {
        createChannels(c); if (!allowed(c)) return
        c.getSystemService(NotificationManager::class.java).notify("vc-test", 1, Notification.Builder(c, ALERTS)
            .setSmallIcon(R.drawable.ic_message_notification).setContentTitle("Vertex Connect").setContentText("Notification tone and vibration test")
            .setAutoCancel(true).setContentIntent(open(c, key="test")).build())
    }
}

class MonitorBootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED || intent.action == Intent.ACTION_MY_PACKAGE_REPLACED) Monitor.start(context)
    }
}

class MessageMonitorService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private var job: Job? = null
    private val http = OkHttpClient.Builder().callTimeout(20, TimeUnit.SECONDS).connectTimeout(8, TimeUnit.SECONDS).followRedirects(false).followSslRedirects(false).build()
    private val nm by lazy { getSystemService(NotificationManager::class.java) }
    private class Unauthorized : IOException()
    override fun onBind(intent: Intent?): IBinder? = null
    private fun ongoing(): Notification = Notification.Builder(this, Monitor.SERVICE)
        .setSmallIcon(R.drawable.ic_message_notification).setContentTitle("Vertex Connect")
        .setContentText("Background message monitoring is on").setOngoing(true).setOnlyAlertOnce(true)
        .setContentIntent(Monitor.open(this)).setCategory(Notification.CATEGORY_SERVICE).build()
    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        Monitor.createChannels(this)
        // Foreground notification must be posted immediately after a startForegroundService call.
        if (Build.VERSION.SDK_INT >= 34) startForeground(9001, ongoing(), ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE)
        else startForeground(9001, ongoing())
        val token = SecureSession(this).load()
        if (token.isBlank() || !Monitor.enabled(this) || !Monitor.allowed(this)) { stopSelf(); return START_NOT_STICKY }
        if (job?.isActive != true) {
            Monitor.status(this, "Connecting")
            job = scope.launch { listen(token) }
        }
        return START_STICKY
    }
    private fun stillAllowed(token: String): Boolean = Monitor.enabled(this) && Monitor.allowed(this) && SecureSession(this).load() == token
    private fun request(token: String, path: String, data: JSONObject? = null): JSONObject {
        val b = Request.Builder().url(CONNECT_API_BASE + path).header("Authorization", "Bearer $token").header("Accept", "application/json")
        if (data != null) b.post(data.toString().toRequestBody("application/json".toMediaType()))
        http.newCall(b.build()).execute().use { response ->
            if (response.code == 401 || response.code == 403) throw Unauthorized()
            if (!response.isSuccessful) throw IOException("HTTP ${response.code}")
            return JSONObject(response.body?.string().orEmpty())
        }
    }
    private fun post(m: JSONObject) {
        val id = m.getLong("id"); val chat = m.getLong("chat_id")
        val name = m.optString("name").ifBlank { "+${m.optString("customer")}" }
        val body = m.optString("body").ifBlank { "New ${m.optString("kind", "WhatsApp")} message" }
        val publicVersion = Notification.Builder(this, Monitor.ALERTS).setSmallIcon(R.drawable.ic_message_notification)
            .setContentTitle("Vertex Connect").setContentText("New WhatsApp message").build()
        val n = Notification.Builder(this, Monitor.ALERTS).setSmallIcon(R.drawable.ic_message_notification)
            .setContentTitle(name).setContentText(body).setStyle(Notification.BigTextStyle().bigText(body))
            .setSubText("+${m.optString("sender")}").setCategory(Notification.CATEGORY_MESSAGE)
            .setVisibility(Notification.VISIBILITY_PRIVATE).setPublicVersion(publicVersion)
            .setAutoCancel(true).setOnlyAlertOnce(true).setContentIntent(Monitor.open(this, chat, "message-$id"))
            .build()
        // Stable message tag prevents duplicate visible alerts if an ACK response is lost.
        nm.notify("vc-message-$id", 1, n)
    }
    private suspend fun listen(token: String) {
        val device = Monitor.device(this)
        var backoff = 10_000L
        try {
            while (currentCoroutineContext().isActive && stillAllowed(token)) {
                try {
                    val feed = request(token, "/notifications?device=$device")
                    currentCoroutineContext().ensureActive()
                    val items = feed.getJSONArray("items"); val ack = JSONArray()
                    for (i in 0 until items.length()) {
                        currentCoroutineContext().ensureActive()
                        if (!stillAllowed(token)) break
                        val m = items.getJSONObject(i); post(m); ack.put(m.getLong("id"))
                    }
                    if (ack.length() > 0 && stillAllowed(token)) {
                        val result = request(token, "/notifications/ack", JSONObject().put("device", device).put("ids", ack))
                        if (!result.optBoolean("ok")) throw IOException("Notification ACK failed")
                    }
                    Monitor.success(this); backoff = 10_000L
                    delay(if (feed.optBoolean("has_more")) 1000L else 10_000L)
                } catch (e: CancellationException) { throw e }
                catch (e: Unauthorized) { Monitor.status(this, "Operator login expired or revoked"); break }
                catch (e: Exception) { Monitor.status(this, "Disconnected · retrying"); delay(backoff); backoff = (backoff * 2).coerceAtMost(120_000L) }
            }
        } finally { withContext(NonCancellable + Dispatchers.Main) { stopSelf() } }
    }
    override fun onDestroy() {
        scope.cancel(); http.dispatcher.cancelAll(); stopForeground(STOP_FOREGROUND_REMOVE)
        if (Monitor.status(this) == "Connected" || Monitor.status(this) == "Connecting") Monitor.status(this, "Stopped")
        super.onDestroy()
    }
}
