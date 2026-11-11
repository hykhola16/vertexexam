package `in`.vertexexam.app.ui

import android.graphics.BitmapFactory
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.unit.dp

/** Bytes are fetched through owner-authorized Retrofit endpoints, never external URLs. */
@Composable fun PrivateQuestionMedia(bytes:ByteArray?,alt:String) {
    if(bytes==null)return
    val image=remember(bytes) {
        val bounds=BitmapFactory.Options().apply{inJustDecodeBounds=true}
        BitmapFactory.decodeByteArray(bytes,0,bytes.size,bounds)
        val factor=(maxOf(bounds.outWidth,bounds.outHeight)/1500).coerceAtLeast(1)
        BitmapFactory.decodeByteArray(bytes,0,bytes.size,BitmapFactory.Options().apply{inSampleSize=factor})?.asImageBitmap()
    }
    if(image!=null)Image(bitmap=image,contentDescription=alt,
        modifier=Modifier.fillMaxWidth().heightIn(min=80.dp,max=270.dp),contentScale=ContentScale.Fit)
}
