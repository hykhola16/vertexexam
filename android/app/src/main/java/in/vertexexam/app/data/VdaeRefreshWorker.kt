package `in`.vertexexam.app.data

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import dagger.hilt.EntryPoint
import dagger.hilt.InstallIn
import dagger.hilt.android.EntryPointAccessors
import dagger.hilt.components.SingletonComponent

@EntryPoint @InstallIn(SingletonComponent::class)
interface VdaeSyncEntryPoint { fun vdaeRepository(): VdaeRemoteRepository }

/** Periodic non-urgent public config check; never touches student answers, billing or player state. */
class VdaeRefreshWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result = try {
        val repo = EntryPointAccessors.fromApplication(applicationContext, VdaeSyncEntryPoint::class.java)
            .vdaeRepository()
        if (repo.refresh()) Result.success() else Result.retry()
    } catch (_: Exception) { Result.retry() }
}
