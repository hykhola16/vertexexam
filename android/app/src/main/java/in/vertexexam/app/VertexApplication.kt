package `in`.vertexexam.app

import android.app.Application
import androidx.work.Constraints
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import `in`.vertexexam.app.data.CatalogRefreshWorker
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
    }
}
