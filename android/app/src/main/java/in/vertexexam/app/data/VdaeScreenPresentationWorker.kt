package `in`.vertexexam.app.data

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import dagger.hilt.EntryPoint
import dagger.hilt.InstallIn
import dagger.hilt.android.EntryPointAccessors
import dagger.hilt.components.SingletonComponent

@EntryPoint @InstallIn(SingletonComponent::class)
interface VdaeShellEntryPoint { fun presentationRepository(): VdaeScreenPresentationRepository }

/** Opportunistic public presentation refresh; never submits responses or fetches private data. */
class VdaeScreenPresentationWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result = try {
        val repo=EntryPointAccessors.fromApplication(applicationContext,VdaeShellEntryPoint::class.java)
            .presentationRepository()
        if(repo.refresh()) Result.success() else Result.retry()
    } catch (_:Exception) { Result.retry() }
}
