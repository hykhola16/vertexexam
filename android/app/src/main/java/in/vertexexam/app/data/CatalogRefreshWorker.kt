package `in`.vertexexam.app.data

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import dagger.hilt.EntryPoint
import dagger.hilt.InstallIn
import dagger.hilt.android.EntryPointAccessors
import dagger.hilt.components.SingletonComponent

@EntryPoint @InstallIn(SingletonComponent::class)
interface CatalogEntryPoint { fun catalogRepository(): CatalogRepository }

/** Public catalog only. No attempt/response writes happen in a background worker. */
class CatalogRefreshWorker(context:Context,params:WorkerParameters):CoroutineWorker(context,params) {
    override suspend fun doWork():Result = try {
        EntryPointAccessors.fromApplication(applicationContext,CatalogEntryPoint::class.java)
            .catalogRepository().refresh()
        Result.success()
    } catch (_: Exception) { Result.retry() }
}
