package `in`.vertexexam.app.data

import android.content.Context
import android.graphics.BitmapFactory
import android.util.AtomicFile
import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.core.sdui.PresentationMedia
import androidx.compose.runtime.*
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.ByteArrayOutputStream
import java.io.File
import java.util.concurrent.TimeUnit

/** Published assets only: fixed API origin, strict hash, bounded size, no redirects or bearer token. */
object VdaePublishedMedia {
    private val http=OkHttpClient.Builder().followRedirects(false).followSslRedirects(false)
        .connectTimeout(8,TimeUnit.SECONDS).readTimeout(12,TimeUnit.SECONDS).build()
    private const val LIMIT=2097152
    suspend fun load(context:Context,asset:PresentationMedia):ImageBitmap?=withContext(Dispatchers.IO) {
        val file=AtomicFile(File(context.noBackupFilesDir,"vdae_media_${asset.id}_${asset.sha256}.png"))
        fun validated(data:ByteArray):ImageBitmap? {
            if(data.size!=asset.bytes || VdaeRemoteRepository.sha256(data)!=asset.sha256)return null
            val options=BitmapFactory.Options().also {it.inJustDecodeBounds=true}
            BitmapFactory.decodeByteArray(data,0,data.size,options)
            if(options.outWidth!=asset.width || options.outHeight!=asset.height ||
                options.outWidth.toLong()*options.outHeight.toLong()>16000000L)return null
            // Decode downsampled to prevent excessive bitmap memory on compact devices.
            val sampled=BitmapFactory.Options().also {
                var step=1
                while(options.outWidth/step>1024 || options.outHeight/step>1024)step*=2
                it.inSampleSize=step
            }
            val decoded=BitmapFactory.decodeByteArray(data,0,data.size,sampled) ?: return null
            return decoded.asImageBitmap()
        }
        try {
            val cached=file.openRead().use { input ->
                val out=ByteArrayOutputStream()
                val chunk=ByteArray(8192)
                while(true) {
                    val n=input.read(chunk);if(n<0)break
                    if(out.size()+n>LIMIT) return@use null
                    out.write(chunk,0,n)
                }
                out.toByteArray()
            }
            if(cached!=null)validated(cached)?.let{return@withContext it}
        } catch (_:Exception) { /* cache miss */ }
        try {
            val url=BuildConfig.API_BASE_URL.toHttpUrl().newBuilder()
                .encodedPath("/api/v2/app/presentations/assets/")
                .addPathSegment(asset.id.toString()).addPathSegment(asset.sha256).build()
            val req=Request.Builder().url(url).header("Accept",asset.mime).build()
            http.newCall(req).execute().use {response->
                if(response.code!=200 || response.header("Content-Type")?.substringBefore(';')!=asset.mime)
                    return@withContext null
                val stream=response.body?.byteStream() ?: return@withContext null
                val out=ByteArrayOutputStream()
                stream.use {input->
                    val buffer=ByteArray(8192)
                    while(true) {
                        val n=input.read(buffer);if(n<0)break
                        if(n+out.size()>LIMIT)return@withContext null
                        out.write(buffer,0,n)
                    }
                }
                val bytes=out.toByteArray()
                val bitmap=validated(bytes) ?: return@withContext null
                val output=file.startWrite()
                try {output.write(bytes);file.finishWrite(output)}
                catch(t:Throwable){file.failWrite(output)}
                return@withContext bitmap
            }
        } catch (_:Exception) {null}
    }
}

@Composable
fun rememberPublishedAsset(asset:PresentationMedia?):ImageBitmap? {
    val context=LocalContext.current.applicationContext
    var value by remember(asset?.sha256) { mutableStateOf<ImageBitmap?>(null) }
    LaunchedEffect(asset?.id,asset?.sha256) {
        value=if(asset==null)null else VdaePublishedMedia.load(context,asset)
    }
    return value
}

/** DEBUG draft image: only bytes from the one-time redeemed response, never a public CDN URL. */
@Composable
fun rememberDraftAsset(asset:PresentationMedia?,images:Map<Int,ByteArray>):ImageBitmap? {
    if(asset==null)return null
    val bytes=images[asset.id] ?: return null
    return remember(asset.sha256,bytes) {
        if(bytes.size!=asset.bytes || VdaeRemoteRepository.sha256(bytes)!=asset.sha256)null
        else {
            val bounds=BitmapFactory.Options().apply{inJustDecodeBounds=true}
            BitmapFactory.decodeByteArray(bytes,0,bytes.size,bounds)
            if(bounds.outWidth!=asset.width || bounds.outHeight!=asset.height ||
               bounds.outWidth.toLong()*bounds.outHeight.toLong()>16000000L)null
            else {
                val sampled=BitmapFactory.Options().apply{
                    var scale=1
                    while(bounds.outWidth/scale>1024 || bounds.outHeight/scale>1024)scale*=2
                    inSampleSize=scale
                }
                BitmapFactory.decodeByteArray(bytes,0,bytes.size,sampled)?.asImageBitmap()
            }
        }
    }
}
