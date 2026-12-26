package `in`.vertexexam.app

import android.app.Application
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import `in`.vertexexam.app.data.CatalogRefreshWorker
import `in`.vertexexam.app.data.VdaeRefreshWorker
import `in`.vertexexam.app.data.VdaeScreenPresentationWorker
import dagger.hilt.android.HiltAndroidApp
import java.util.concurrent.TimeUnit
import com.onesignal.OneSignal
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

@HiltAndroidApp
class VertexApplication : Application() {
    private val pushScope=CoroutineScope(SupervisorJob()+Dispatchers.IO)
    @Volatile private var pushInitialized=false
    @Volatile private var boundExternalId:String?=null
    @Volatile private var pushConfigFetch=false
    override fun onCreate() {
        super.onCreate()
        initializePush()
        // Public published-exam catalog ONLY; never background-submit answers or payments.
        val request=PeriodicWorkRequestBuilder<CatalogRefreshWorker>(12,TimeUnit.HOURS)
            .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
            .build()
        WorkManager.getInstance(this).enqueueUniquePeriodicWork(
            "published_exam_catalog",ExistingPeriodicWorkPolicy.KEEP,request)
        // A published HOME config is verified before activation. WorkManager is opportunistic,
        // foreground HOME always performs its own throttled version check.
        if (BuildConfig.VDAE_REMOTE_HOME) {
            val vdae = PeriodicWorkRequestBuilder<VdaeRefreshWorker>(12, TimeUnit.HOURS)
                .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
                .build()
            WorkManager.getInstance(this).enqueueUniquePeriodicWork(
                "vdae_public_home_sync", ExistingPeriodicWorkPolicy.KEEP, vdae)
        } else {
            // Opting a later APK out must also remove prior scheduled sync jobs.
            WorkManager.getInstance(this).cancelUniqueWork("vdae_public_home_sync")
        }
        if (BuildConfig.VDAE_SCREEN_PRESENTATIONS) {
            val shells=PeriodicWorkRequestBuilder<VdaeScreenPresentationWorker>(12,TimeUnit.HOURS)
                .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
                .build()
            WorkManager.getInstance(this).enqueueUniquePeriodicWork(
                "vdae_public_screen_shells",ExistingPeriodicWorkPolicy.KEEP,shells)
        } else {
            WorkManager.getInstance(this).cancelUniqueWork("vdae_public_screen_shells")
        }
    }

    /** Public App ID only is fetched from the API; the OneSignal REST key stays server-side. */
    fun initializePush() {
        if(pushConfigFetch||pushInitialized)return
        synchronized(this){if(pushConfigFetch||pushInitialized)return;pushConfigFetch=true}
        pushScope.launch {
            val config=runCatching {
                val url=URL(BuildConfig.API_BASE_URL+"system/push-config")
                (url.openConnection() as HttpURLConnection).run {
                    connectTimeout=5000;readTimeout=5000;requestMethod="GET"
                    try { if(responseCode !in 200..299)null else inputStream.bufferedReader().use{JSONObject(it.readText())} }
                    finally {disconnect()}
                }
            }.getOrNull()
            val data=config?.optJSONObject("data")
            val appId=data?.optString("app_id").orEmpty()
            if(data?.optBoolean("enabled")!=true||!appId.matches(Regex("(?i)[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}"))) {
                synchronized(this@VertexApplication){pushConfigFetch=false};return@launch
            }
            withContext(Dispatchers.Main) {
                if(!pushInitialized) {
                    runCatching { OneSignal.initWithContext(applicationContext,appId) }
                        .onFailure { synchronized(this@VertexApplication){pushConfigFetch=false};return@withContext }
                    pushInitialized=true
                }
                boundExternalId?.let { runCatching { OneSignal.login(it) } }
                val prefs=getSharedPreferences("onesignal_push",MODE_PRIVATE)
                if(!prefs.getBoolean("permission_prompt_requested",false)) {
                    prefs.edit().putBoolean("permission_prompt_requested",true).apply()
                    runCatching { OneSignal.Notifications.requestPermission(fallbackToSettings=false) }
                }
            }
        }
    }

    fun bindPushUser(externalId:String?) {
        if(boundExternalId==externalId)return
        boundExternalId=externalId
        if(!pushInitialized)return
        pushScope.launch(Dispatchers.Main) {
            runCatching { if(externalId.isNullOrBlank())OneSignal.logout() else OneSignal.login(externalId) }
        }
    }
}
