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

@HiltAndroidApp
class VertexApplication : Application() {
    private val pushScope=CoroutineScope(SupervisorJob()+Dispatchers.IO)
    @Volatile private var pushInitialized=false
    @Volatile private var boundExternalId:String?=null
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

    /** The App ID is public client configuration; the REST key remains server-side. */
    fun initializePush() {
        if(pushInitialized)return
        val appId=BuildConfig.ONESIGNAL_APP_ID
        if(appId.isBlank())return
        runCatching { OneSignal.initWithContext(applicationContext,appId) }
            .onSuccess { pushInitialized=true }
    }

    /** Must be called while the Activity is foregrounded so Android can show the system dialog. */
    fun requestPushPermission() {
        initializePush()
        if(!pushInitialized)return
        pushScope.launch(Dispatchers.Main) {
            runCatching { OneSignal.Notifications.requestPermission(fallbackToSettings=false) }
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
