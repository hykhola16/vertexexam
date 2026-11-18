package `in`.vertexexam.app.ui

import `in`.vertexexam.core.sdui.ScreenPresentation
import `in`.vertexexam.core.sdui.PresentationWidget
import `in`.vertexexam.app.data.VdaePublishedMedia
import `in`.vertexexam.app.data.array
import `in`.vertexexam.app.data.obj
import `in`.vertexexam.app.data.rememberPublishedAsset
import `in`.vertexexam.app.data.rememberDraftAsset
import `in`.vertexexam.app.data.string
import androidx.compose.foundation.Image
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Alignment
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import java.util.Locale

/** Protected components are compiled and never hidden, reordered or replaced by published JSON. */
private val protectedPages=setOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT,
    Page.ADDRESS,Page.ADDRESS_CHANGE,Page.PLAYER,Page.REVIEW,Page.INSTRUCTIONS,Page.EDIT_PROFILE)
internal fun canApplySduiShell(page:Page)= page!=Page.HOME && page !in protectedPages

private fun accent(name:String):Color=when(name) {
    "secondary"->Color(0xFF64748B);"teal"->Color(0xFF0D9488)
    "indigo"->Color(0xFF4338CA);"neutral"->Color(0xFF374151)
    else->Color(0xFF2858D7)
}

/** Strictly a Material theme override; no dynamic OTP/timer/answer labels or exam controls. */
@Composable internal fun SduiProtectedTheme(data:ScreenPresentation,content:@Composable ()->Unit) {
    if(data.mode!="protected"){content();return}
    val base=MaterialTheme.colorScheme
    MaterialTheme(colorScheme=base.copy(primary=accent(data.accent)),content=content)
}

/** Bind only to already loaded state; never perform arbitrary API queries or show invented scores. */
/** Strict native state adapters. Never query arbitrary URLs or expose stale page payloads. */
internal fun nativeBindingLabel(source:String,state:NativeUiState):String? {
    val page=state.currentPage
    val data=state.pagePayloads[page] ?: state.payload
    // Empty JSONObject is NOT a verified empty result. Avoid misleading "0 loaded" labels
    // before the relevant API/repository has returned for this page.
    val pageLoaded=data.length()>0
    return when(source) {
        "exam_catalog" -> if(state.exams.isNotEmpty())
            if(state.locale=="hi") "${state.exams.size} परीक्षाएँ उपलब्ध हैं" else "${state.exams.size} exams available" else null
        "mock_catalog" -> if(pageLoaded && page in setOf(Page.MOCKS,Page.CENTER))
            if(state.locale=="hi") "${data.list().size} मॉक टेस्ट उपलब्ध हैं" else "${data.list().size} mock tests available" else null
        "attempt_summary" -> when(page) {
            Page.HISTORY -> if(pageLoaded) if(state.locale=="hi") "${state.historyRows.size} टेस्ट पूरे किए गए" else "${state.historyRows.size} tests completed" else null
            Page.RESULT -> if(data.string("status")=="result_pending_release")null
                else if(data.length()>0) if(state.locale=="hi") "परिणाम उपलब्ध है" else "Result available" else null
            else -> null
        }
        "weakness_summary" -> if(pageLoaded && page==Page.WEAKNESS)
            if(state.locale=="hi") "${data.obj("data").array("profiles").length()} कमजोर क्षेत्र" else "${data.obj("data").array("profiles").length()} weakness areas"
            else if(page==Page.CONCEPT && data.obj("data").obj("concept").length()>0)
                if(state.locale=="hi") "अवधारणा प्रगति उपलब्ध है" else "Concept progress available" else null
        "bookmark_summary" -> if(pageLoaded && page==Page.BOOKMARKS && !data.optBoolean("locked",false))
            if(state.locale=="hi") "${state.bookmarkRows.size} प्रश्न सुरक्षित हैं" else "${state.bookmarkRows.size} saved questions" else null
        "leaderboard_summary" -> if(pageLoaded && page==Page.LEADERBOARD)
            if(state.locale=="hi") "${state.leaderboardRows.size} रैंक उपलब्ध हैं" else "${state.leaderboardRows.size} rankings available" else null
        "revision_summary" -> if(pageLoaded && page==Page.REVISION)
            if(state.locale=="hi") "${data.array("due").length()} दोहराने वाले प्रश्न" else "${data.array("due").length()} revision items" else null
        "progress_summary" -> if(!pageLoaded) null else when(page) {
            Page.ANALYTICS -> if(state.locale=="hi") "${data.array("progress").length()} प्रगति बिंदु" else "${data.array("progress").length()} progress points"
            Page.RECOVERY -> if(state.locale=="hi") "${data.array("concepts").length()} सुधार विषय" else "${data.array("concepts").length()} recovery topics"
            else -> null
        }
        "plans_summary" -> if(page==Page.PLANS && data.has("premium"))
            if(data.optBoolean("premium"))"Premium entitlement verified" else "Free plan verified"
            else null
        "notification_summary" -> if(pageLoaded && page==Page.NOTIFICATIONS)
            if(state.locale=="hi") "${data.list().size} सूचनाएँ" else "${data.list().size} notifications" else null
        else -> null
    }
}

private fun shouldShow(widget:PresentationWidget,language:String,expanded:Boolean,isPremium:Boolean):Boolean {
    val rule=widget.visibility
    return widget.visible && (rule.language=="all" || rule.language==language) &&
        (rule.device=="all" || (rule.device=="expanded")==expanded) &&
        (rule.audience=="all" || (rule.audience=="premium")==isPremium)
}

@Composable
private fun PublishedWidgetCard(widget:PresentationWidget,language:String,state:NativeUiState,
                                modifier:Modifier=Modifier,preview:Boolean=false,
                                previewImages:Map<Int,ByteArray> = emptyMap()) {
    val color=accent(widget.accent)
    val title=if(language=="hi")widget.titleHi.ifBlank{widget.titleEn} else widget.titleEn.ifBlank{widget.titleHi}
    val sub=if(language=="hi")widget.subtitleHi.ifBlank{widget.subtitleEn} else widget.subtitleEn.ifBlank{widget.subtitleHi}
    val value=if(preview) "Test preview · example data only" else nativeBindingLabel(widget.dataSource,state)
    val img=if(preview)rememberDraftAsset(widget.media,previewImages)
        else rememberPublishedAsset(widget.media)
    val surface=when(widget.variant) {
        "filled"->color.copy(alpha=.13f)
        "flat"->MaterialTheme.colorScheme.surface
        else->MaterialTheme.colorScheme.surfaceVariant.copy(alpha=.45f)
    }
    Surface(modifier=modifier,shape=RoundedCornerShape(widget.radiusDp.dp),color=surface,
        border=if(widget.variant=="outlined") androidx.compose.foundation.BorderStroke(1.dp,color) else null) {
        Column(Modifier.padding(widget.paddingDp.dp),
            verticalArrangement=Arrangement.spacedBy(if(widget.density=="compact")2.dp else 6.dp),
            horizontalAlignment=when(widget.align){"center"->Alignment.CenterHorizontally;"end"->Alignment.End;else->Alignment.Start}) {
            if(img!=null)Image(img,contentDescription=title.ifBlank{"Published app design image"},
                modifier=Modifier.fillMaxWidth().heightIn(max=100.dp).height(80.dp),contentScale=ContentScale.Fit)
            if(title.isNotBlank())Text(title,color=color,fontWeight=FontWeight.SemiBold,
                style=MaterialTheme.typography.labelMedium,maxLines=2)
            if(sub.isNotBlank())Text(sub,style=MaterialTheme.typography.bodySmall,maxLines=3)
            if(value!=null && widget.dataSource!="sample")Text(value,
                style=MaterialTheme.typography.labelSmall,color=MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Reorder and style verified presentation components above the real unchanged native screen.
 * Real exam widgets below remain compiled; previews NEVER start student transactions.
 */
@Composable internal fun SduiScreenShell(data:ScreenPresentation,state:NativeUiState,
                                         preview:Boolean=false,previewImages:Map<Int,ByteArray> = emptyMap(),
                                         content:@Composable ()->Unit) {
    if(data.mode!="widgets"){content();return}
    val language=if(state.locale=="hi")"hi" else "en"
    val heading=if(language=="hi")data.titleHi.ifBlank{data.titleEn} else data.titleEn.ifBlank{data.titleHi}
    val subtitle=if(language=="hi")data.subtitleHi.ifBlank{data.subtitleEn} else data.subtitleEn.ifBlank{data.subtitleHi}
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val expanded=maxWidth>=600.dp
        val cards=data.widgets.filter{shouldShow(it,language,expanded,preview || state.premiumAccess)}
        Column(Modifier.fillMaxSize()) {
            if(heading.isNotBlank() || subtitle.isNotBlank())Column(
                Modifier.fillMaxWidth().background(accent(data.accent).copy(alpha=.08f)).padding(12.dp)) {
                if(heading.isNotBlank())Text(heading,color=accent(data.accent),fontWeight=FontWeight.Bold,
                    style=MaterialTheme.typography.titleMedium)
                if(subtitle.isNotBlank())Text(subtitle,style=MaterialTheme.typography.bodySmall)
            }
            if(cards.isNotEmpty()) {
                // No nested vertical scrolling: cards are swipeable on phones and responsive across tablets.
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())
                    .padding(horizontal=12.dp,vertical=6.dp),
                    horizontalArrangement=Arrangement.spacedBy(if(data.density=="compact")6.dp else 12.dp)) {
                    cards.forEach { w ->
                        PublishedWidgetCard(w,language,state,
                            Modifier.width(if(expanded) 270.dp else 190.dp),preview,previewImages)
                    }
                }
            }
            if(preview) {
                Text("DEBUG READ-ONLY DESIGN PREVIEW · Student actions blocked",
                    Modifier.fillMaxWidth().padding(horizontal=12.dp,vertical=6.dp),
                    color=MaterialTheme.colorScheme.error,style=MaterialTheme.typography.labelSmall)
            }
            Box(Modifier.weight(1f).then(if(preview)Modifier.clearAndSetSemantics{} else Modifier)) {
                CompositionLocalProvider(LocalVdaePreviewMode provides preview,
                    LocalVdaePreviewImages provides previewImages) { content() }
                if(preview) {
                    // Intercept all touch events above compiled native content. No mock/OTP/billing actions.
                    Box(Modifier.matchParentSize().background(Color.Transparent)
                        .pointerInput(Unit) { awaitPointerEventScope {
                            while(true) {
                                val event=awaitPointerEvent()
                                event.changes.forEach{it.consume()}
                            }
                        } })
                }
            }
        }
    }
}
