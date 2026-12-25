package `in`.vertexexam.app.ui

import `in`.vertexexam.app.data.*
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import org.json.JSONObject

private fun reviewLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun reviewClassificationLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "correct"->reviewLabel(locale,"Correct","सही")
    "incorrect","wrong"->reviewLabel(locale,"Wrong","गलत")
    "explicit_skip"->reviewLabel(locale,"Explicitly skipped","जानबूझकर छोड़ा")
    "visited_blank"->reviewLabel(locale,"Viewed, left blank","देखा, उत्तर नहीं दिया")
    "not_visited"->reviewLabel(locale,"Not visited","नहीं देखा")
    "unattempted","not_attempted"->reviewLabel(locale,"Not attempted","प्रयास नहीं किया")
    else->reviewLabel(locale,"Status unavailable","स्थिति उपलब्ध नहीं")
}
@Composable private fun reviewStatusColor(raw:String)=when(raw.lowercase()){
    "correct"->green;"wrong","incorrect"->red;"explicit_skip"->orange
    "visited_blank"->brightBlue;"not_visited"->inkMuted;else->inkMuted
}
private fun reviewSourceLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "mock"->reviewLabel(locale,"Mock test","मॉक टेस्ट")
    "live"->reviewLabel(locale,"Live test","लाइव टेस्ट")
    "practice"->reviewLabel(locale,"Practice","अभ्यास")
    "pyq"->reviewLabel(locale,"Previous year","पिछला वर्ष")
    else->reviewLabel(locale,"Question","प्रश्न")
}

/** Read-only review, never reuses the active mock player's answer-saving controls. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable internal fun UpgradedReviewScreen(s:NativeUiState,vm:NativeViewModel) {
    val item=s.review.array("questions").optJSONObject(0) ?: s.review.obj("question")
    val scroll=rememberScrollState()
    val scope=rememberCoroutineScope()
    var explanation by remember(s.reviewPosition) {mutableStateOf<String?>(null)}
    var explainReplay by remember(s.reviewPosition){mutableIntStateOf(0)}
    var reportOpen by remember {mutableStateOf(false)}
    var paletteOpen by remember {mutableStateOf(false)}
    val positions=s.reviewPositions.ifEmpty {
        (1..s.session.array("palette").length()).toList()
    }
    val hasQuestion=item.length()>0
    val currentIndex=positions.indexOf(s.reviewPosition)
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        Surface(tonalElevation=2.dp) {
            Row(Modifier.fillMaxWidth().padding(horizontal=10.dp,vertical=7.dp),verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(reviewLabel(s.locale,L("Answer Review"),"उत्तर समीक्षा"),fontWeight=FontWeight.Bold,color=textInk)
                    Text("${reviewLabel(s.locale,"Question","प्रश्न")} ${s.reviewPosition} • ${reviewLabel(s.locale,"Read-only","केवल पढ़ने के लिए")}",color=inkMuted,style=MaterialTheme.typography.labelSmall)
                }
                IconButton(onClick=vm::toggleBookmark,enabled=hasQuestion && !s.busy) {
                    Icon(if(s.bookmarkSaved)Icons.Default.Bookmark else Icons.Default.BookmarkBorder,
                        reviewLabel(s.locale,"Bookmark","बुकमार्क"),tint=brightBlue)
                }
            }
        }
        Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(scroll).padding(14.dp),
            verticalArrangement=Arrangement.spacedBy(13.dp)) {
            if(!hasQuestion) {
                Text(if(s.reviewLimited)reviewLabel(s.locale,
                    "Active Premium unlocks detailed results and full question analysis. Free review includes up to ${s.reviewLimit} wrong questions.",
                    "विस्तृत परिणाम और पूरे प्रश्न विश्लेषण के लिए Active Premium लें। Free में अधिकतम ${s.reviewLimit} गलत प्रश्न देख सकते हैं।")
                    else reviewLabel(s.locale,"This question has not been released for review.","यह प्रश्न समीक्षा के लिए अभी जारी नहीं हुआ है।"),color=inkMuted)
                if(s.reviewLimited)Button(onClick={vm.onPage(Page.PLANS)}){Text(reviewLabel(s.locale,"Activate Premium","Premium सक्रिय करें"))}
            } else {
                if(s.reviewLimited)Surface(Modifier.fillMaxWidth(),shape=RoundedCornerShape(14.dp),color=fadeBlue){
                    Row(Modifier.padding(12.dp),verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)){
                        Icon(Icons.Default.Lock,null,tint=brightBlue)
                        Column(Modifier.weight(1f)){
                            Text(reviewLabel(s.locale,"Active Premium unlocks detailed results and full question analysis.","Active Premium से विस्तृत परिणाम और पूरे प्रश्न का विश्लेषण देखें।"),color=textInk,fontWeight=FontWeight.SemiBold)
                            Text(reviewLabel(s.locale,"Free review: up to ${s.reviewLimit} wrong questions.","Free समीक्षा: अधिकतम ${s.reviewLimit} गलत प्रश्न।"),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                        }
                        TextButton(onClick={vm.onPage(Page.PLANS)}){Text(reviewLabel(s.locale,"Activate","सक्रिय करें"))}
                    }
                }
                BilingualLines(item,"stem",Modifier.fillMaxWidth(),true)
                item.array("media").objects().forEach { media ->
                    PrivateQuestionMedia(s.reviewImages[media.long("media_asset_id")],
                        media.optHuman("alt_en","alt_hi").ifBlank{reviewLabel(s.locale,"Question diagram","प्रश्न का चित्र")})
                }
                val chosen=item.string("selected_label")
                val correct=item.string("correct_label")
                item.array("options").objects().forEach { option ->
                    val label=option.string("label")
                    val isCorrect=label==correct
                    val isWrong=label==chosen && chosen!=correct
                    val color=when{isCorrect->green;isWrong->red;else->MaterialTheme.colorScheme.outlineVariant}
                    val surface=when{isCorrect->green.copy(alpha=.13f);isWrong->red.copy(alpha=.13f);else->MaterialTheme.colorScheme.surface}
                    Surface(Modifier.fillMaxWidth(),shape=RoundedCornerShape(13.dp),color=surface,border=BorderStroke(1.dp,color)) {
                        Row(Modifier.padding(12.dp),verticalAlignment=Alignment.Top) {
                            Text(label,Modifier.padding(end=12.dp),fontWeight=FontWeight.Bold)
                            Column(Modifier.weight(1f)) {
                                BilingualLines(option,"text")
                            PrivateQuestionMedia(s.reviewImages[option.long("media_asset_id")],reviewLabel(s.locale,"Option $label","विकल्प $label"))
                            }
                            if(isCorrect)Icon(Icons.Default.CheckCircle,reviewLabel(s.locale,"Correct option","सही विकल्प"),tint=green)
                            else if(isWrong)Icon(Icons.Default.Cancel,reviewLabel(s.locale,"Incorrect selection","गलत चुना गया"),tint=red)
                        }
                    }
                }
                Text("${reviewLabel(s.locale,L("Your Answer"),"आपका उत्तर")}: ${chosen.ifBlank{reviewLabel(s.locale,L("Unattempted"),"प्रयास नहीं किया")}} · ${reviewLabel(s.locale,L("Correct"),"सही")}: $correct · ${reviewClassificationLabel(item.string("classification"),s.locale)}",
                    color=inkMuted,style=MaterialTheme.typography.bodySmall)
                Text("${reviewLabel(s.locale,"Marks awarded","प्राप्त अंक")}: ${item.string("score").ifBlank{"0.000"}}",color=brightBlue,fontWeight=FontWeight.Bold)
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(7.dp)) {
                    listOf("hi" to reviewLabel(s.locale,"View Hindi Explanation","हिंदी में समाधान देखें"),
                        "en" to reviewLabel(s.locale,"View English Explanation","अंग्रेज़ी में समाधान देखें")).forEach{(lang,label)->
                        val text=item.string("explanation_$lang")
                        if(text.isNotBlank())OutlinedButton(onClick={
                            explanation=text
                            explainReplay++
                            scope.launch {scroll.animateScrollTo(scroll.maxValue)}
                        },modifier=Modifier.weight(1f),contentPadding=PaddingValues(7.dp)) {Text(label,style=MaterialTheme.typography.labelSmall)}
                    }
                }
                explanation?.let {TypingExplanation(it,scroll,1500,explainReplay)}
                // User requirement: reports ONLY from authorized Mock/Live Answer Review.
                if(s.sessionKind==SessionKind.MOCK)OutlinedButton(onClick={reportOpen=true},modifier=Modifier.fillMaxWidth()) {
                    Icon(Icons.Default.Flag,L("Report Question"));Spacer(Modifier.width(8.dp));Text(L("Report Question"))
                }
            }
        }
        Surface(tonalElevation=2.dp,shadowElevation=2.dp) {
            Column(Modifier.fillMaxWidth().padding(8.dp),verticalArrangement=Arrangement.spacedBy(6.dp)) {
                if(s.sessionKind==SessionKind.MOCK)LazyRow(horizontalArrangement=Arrangement.spacedBy(5.dp)) {
                    val filters=listOf("all","wrong","correct","explicit_skip","visited_blank","not_visited")
                    items(filters){filter->
                        val label=when(filter){"all"->reviewLabel(s.locale,"All","सभी");"wrong"->reviewClassificationLabel("wrong",s.locale);"correct"->reviewClassificationLabel("correct",s.locale);else->reviewClassificationLabel(filter,s.locale)}
                        FilterChip(selected=s.reviewFilter==filter,onClick={vm.setReviewFilter(filter)},enabled=!s.busy&&(!s.reviewLimited||filter=="wrong"),label={Text(label,style=MaterialTheme.typography.labelSmall)})
                    }
                }
                LazyRow(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                    items(positions) {pos->
                        OutlinedButton(onClick={vm.reviewAt(pos)},enabled=!s.busy,
                            colors=ButtonDefaults.outlinedButtonColors(containerColor=if(pos==s.reviewPosition)fadeBlue else Color.Transparent),
                            contentPadding=PaddingValues(horizontal=10.dp)) {Column(horizontalAlignment=Alignment.CenterHorizontally){Text(pos.toString());Text("●",color=reviewStatusColor(s.reviewStatusByPosition[pos]?:""),style=MaterialTheme.typography.labelSmall)}}
                    }
                }
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick={vm.reviewAt(positions[currentIndex-1])},enabled=currentIndex>0 && !s.busy,
                        modifier=Modifier.weight(1f)) {Text(L("Previous"))}
                    OutlinedButton(onClick={paletteOpen=true},enabled=positions.isNotEmpty(),
                        modifier=Modifier.weight(1.2f)) {Icon(Icons.Default.GridView,null);Text(" ${reviewLabel(s.locale,"Palette","सूची")}")}
                    OutlinedButton(onClick={vm.reviewAt(positions[currentIndex+1])},enabled=currentIndex>=0 && currentIndex<positions.lastIndex && !s.busy,
                        modifier=Modifier.weight(1f)) {Text(L("Next"))}
                }
            }
        }
    }
    if(paletteOpen)ModalBottomSheet(onDismissRequest={paletteOpen=false}) {
        Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(8.dp)) {
                Text(reviewLabel(s.locale,"Review Question Palette","प्रश्न स्थिति सूची"),style=MaterialTheme.typography.titleMedium)
            LazyRow { items(positions){pos->
                OutlinedButton(onClick={paletteOpen=false;vm.reviewAt(pos)}){Text("$pos · ${reviewClassificationLabel(s.reviewStatusByPosition[pos]?:"",s.locale)}",color=reviewStatusColor(s.reviewStatusByPosition[pos]?:""))}
            }}
            Spacer(Modifier.height(20.dp))
        }
    }
    if(reportOpen)QuestionReportDialog({reportOpen=false},{reason,details->reportOpen=false;vm.reportQuestion(reason,details)})
}

@Composable internal fun BookmarksScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null) {
    val locked=s.payload.optBoolean("locked",false) ||
        !s.payload.optBoolean("premium",true) && s.bookmarkRows.isEmpty()
    var query by remember {mutableStateOf("")}
    val rows=s.bookmarkRows.filter{
        query.isBlank() || it.optHuman("stem_hi","stem_en").contains(query,ignoreCase=true)
    }
    ScrollPage {
        Hero(L("My Bookmarks"),"Free और Premium में Save; Library सिर्फ Premium में")
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("filters") {
                if(!locked)OutlinedTextField(value=query,onValueChange={query=it.take(80)},
                    label={Text("Search saved questions")},singleLine=true,modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
            },
            NativeFunctionalSlot("empty_state") {
                if(locked)Panel("Premium Only") {
                    Icon(Icons.Default.Lock,"Locked",tint=orange)
                    Text("Free में Bookmark किए सभी प्रश्न आपके account में सुरक्षित हैं। Premium पर पूरी Library खुलेगी।",color=textInk)
                    Primary("Unlock with Premium"){go(Page.PLANS)}
                } else if(rows.isEmpty())EmptyState("कोई Bookmarked Question नहीं मिला",{vm.load(Page.BOOKMARKS)})
            },
            NativeFunctionalSlot("bookmarked_questions") {
                if(!locked)rows.forEach{item ->
                    Panel("Saved Question") {
                        BilingualLines(item,"stem")
                        Badge("${reviewSourceLabel(item.string("source_kind"),s.locale)} · Q${item.optInt("source_position")}")
                        Primary("Open Saved Question",!s.busy){vm.openBookmark(item){go(it)}}
                    }
                }
            }
        ))
    }
}
