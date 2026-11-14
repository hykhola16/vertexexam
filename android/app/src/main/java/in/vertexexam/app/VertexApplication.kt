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

@HiltAndroidApp
class VertexApplication : Application() {
    override fun onCreate() {
        super.onCreate()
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
}
