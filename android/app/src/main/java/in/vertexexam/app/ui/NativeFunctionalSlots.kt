package `in`.vertexexam.app.ui

import `in`.vertexexam.core.sdui.ScreenPresentation
import `in`.vertexexam.core.sdui.PresentationWidget
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.Image
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import `in`.vertexexam.app.data.rememberPublishedAsset
import `in`.vertexexam.app.data.rememberDraftAsset
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import java.util.Locale

/** Compiled functional sections. Published JSON controls presentation order/style only.
 * Closures contain the original ViewModel/Repository operations and cannot be injected by server.
 */
internal class NativeFunctionalSlot(val id:String,val essential:Boolean=true,
                                     val body:@Composable ()->Unit)

/** In-memory DEBUG preview bytes only; no student identifiers, no persistence. */
internal val LocalVdaePreviewImages=compositionLocalOf<Map<Int,ByteArray>> { emptyMap() }
internal val LocalVdaePreviewMode=compositionLocalOf { false }

private fun slotAccent(token:String):Color=when(token){
    "secondary"->Color(0xFF64748B);"teal"->Color(0xFF0D9488)
    "indigo"->Color(0xFF4338CA);"neutral"->Color(0xFF374151);else->Color(0xFF2858D7)
}

/** Fail-safe: no duplicated slots, no disappearing essential actions, no unknown native actions.
 * Screen functions explicitly pass approved compiled slots; unregistered widgets cannot execute code.
 */
internal fun nativeFunctionalOrder(document:ScreenPresentation?,ids:List<String>):List<String>{
    val registry=ids.toSet()
    if(document==null || document.mode!="widgets")return ids
    return (document.widgets.map{it.id}.filter{it in registry}+ids).distinct()
}

@Composable internal fun NativeFunctionalSections(document:ScreenPresentation?,
                                                  state:NativeUiState,
                                                  slots:List<NativeFunctionalSlot>) {
    val byId=slots.associateBy{it.id}
    require(byId.size==slots.size) {"Duplicate compiled native section"}
    val order=nativeFunctionalOrder(document,slots.map{it.id})
    val language=if(Locale.getDefault().language=="hi")"hi" else "en"
    val preview=LocalVdaePreviewMode.current
    val previewImages=LocalVdaePreviewImages.current
    // Layout is responsive based on the current window, never a server-provided absolute size.
    Column(verticalArrangement=Arrangement.spacedBy(12.dp)) {
        order.forEach {id ->
            val slot=byId[id] ?: return@forEach
            val widget=document?.widgets?.firstOrNull{it.id==id}
            val eligible=widget==null || (widget.visible &&
                (widget.visibility.language=="all" || widget.visibility.language==language) &&
                (widget.visibility.audience=="all" || preview ||
                    /* User-specific filtering is handled by the parent presentation shell. */ false))
            // Functional native sections are never removed by a remote visibility rule.
            // Visibility only applies to cosmetic presentation cards, not business functionality.
            if(slot.essential || eligible) {
                androidx.compose.runtime.key(id) {
                val border=widget?.takeIf{it.variant=="outlined"}
                val bg=widget?.takeIf{it.variant=="filled"}
                val modifier=Modifier.fillMaxWidth()
                    .then(if(bg!=null)Modifier.background(slotAccent(bg.accent).copy(alpha=.05f),
                        RoundedCornerShape(bg.radiusDp.dp)) else Modifier)
                    .then(if(border!=null)Modifier.border(BorderStroke(1.dp,slotAccent(border.accent)),
                        RoundedCornerShape(border.radiusDp.dp)) else Modifier)
                    .padding(horizontal=if(widget?.density=="spacious")8.dp else 0.dp,
                             vertical=if(widget?.density=="compact")0.dp else 2.dp)
                Column(modifier) {
                    if(widget!=null) {
                        val label=if(language=="hi")widget.titleHi.ifBlank{widget.titleEn}
                            else widget.titleEn.ifBlank{widget.titleHi}
                        val detail=if(language=="hi")widget.subtitleHi.ifBlank{widget.subtitleEn}
                            else widget.subtitleEn.ifBlank{widget.subtitleHi}
                        if(label.isNotBlank())Text(label,color=slotAccent(widget.accent),
                            fontWeight=FontWeight.SemiBold,style=MaterialTheme.typography.titleSmall)
                        if(detail.isNotBlank())Text(detail,style=MaterialTheme.typography.bodySmall)
                        val img=if(preview)rememberDraftAsset(widget.media,previewImages)
                            else rememberPublishedAsset(widget.media)
                        if(img!=null)Image(img,contentDescription=label.ifBlank{"Published design image"},
                            modifier=Modifier.fillMaxWidth().heightIn(max=116.dp).height(96.dp),
                            contentScale=ContentScale.Fit)
                        if(!preview && widget.dataSource!="sample")
                            nativeBindingLabel(widget.dataSource,state)?.let{
                                Text(it,style=MaterialTheme.typography.labelSmall,
                                    color=MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                    }
                    slot.body()
                }
            }
                }
        }
    }
}
