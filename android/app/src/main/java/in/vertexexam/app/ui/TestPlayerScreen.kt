package `in`.vertexexam.app.ui

import `in`.vertexexam.app.data.*
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.*
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import android.os.SystemClock
import java.time.Instant
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Player shows both text languages; result review passes the selected locale to show one. */
@Composable internal fun BilingualLines(record:JSONObject,prefix:String,modifier:Modifier=Modifier,
    bold:Boolean=false,locale:String?=null) {
    val en=record.string("${prefix}_en").trim()
    val hi=record.string("${prefix}_hi").trim()
    val fallback=record.string(prefix).trim()
    val selected=when(locale?:UiLocale.code){"hi"->hi.ifBlank{en};else->en.ifBlank{hi}}
    val values=if(locale==null)listOf(en,hi).filter{it.isNotEmpty()}.distinct()
        else listOf(selected).filter{it.isNotEmpty()}
    Column(modifier,verticalArrangement=Arrangement.spacedBy(3.dp)) {
        values.forEach { value->Text(value,color=textInk,fontSize=if(bold)18.sp else 16.sp,
            fontWeight=if(bold)FontWeight.SemiBold else FontWeight.Normal,lineHeight=if(bold)25.sp else 26.sp) }
        if(values.isEmpty()&&fallback.isNotEmpty())Text(fallback,color=textInk,fontSize=16.sp)
    }
}

/** The ring and progressive reveal are deliberately part of the approved legacy experience.
 * The displayed text comes from verified stored explanation fields, never from client-side scoring.
 */
@Composable internal fun TypingExplanation(text:String,scroll:androidx.compose.foundation.ScrollState,delayMs:Long,nonce:Int=0) {
    var output by remember(text,nonce){mutableStateOf("")}
    var thinking by remember(text,nonce){mutableStateOf(true)}
    LaunchedEffect(text,nonce) {
        thinking=true;output="";delay(delayMs);thinking=false
        val words=text.split(" ")
        words.forEachIndexed {index,word->
            val follow=scroll.maxValue-scroll.value<110
            output+=if(index==0)word else " $word"
            if(follow)scroll.scrollTo(scroll.maxValue)
            delay(55L)
        }
    }
    Surface(shape=RoundedCornerShape(15.dp),tonalElevation=1.dp,modifier=Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp),verticalArrangement=Arrangement.spacedBy(8.dp)) {
            if(thinking) {
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                    CircularProgressIndicator(Modifier.size(27.dp),strokeWidth=3.dp,color=brightBlue)
                    Text("Explain with AI",color=inkMuted)
                }
            } else Text(output,color=textInk,fontSize=16.sp,lineHeight=26.sp)
        }
    }
}

@Composable internal fun QuestionReportDialog(onDismiss:()->Unit,onSubmit:(String,String)->Unit) {
    val reasons=listOf("wrong_answer" to L("Wrong Answer"),"explanation" to L("Explanation"),
        "translation" to L("Translation"),"typo" to "Typo","image" to "Image / Diagram","other" to L("Other"))
    var reason by remember{mutableStateOf("wrong_answer")}
    var details by remember{mutableStateOf("")}
    AlertDialog(onDismissRequest=onDismiss,title={Text(L("Report Question"))},
        text={Column(Modifier.heightIn(max=390.dp).verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(7.dp)) {
            reasons.forEach{(key,name)->
                Row(Modifier.fillMaxWidth().clickable{reason=key},verticalAlignment=Alignment.CenterVertically) {
                    RadioButton(selected=reason==key,onClick={reason=key});Text(name,color=textInk)
                }
            }
            OutlinedTextField(details,{details=it.take(2000)},label={Text("Details (optional)")},
                modifier=Modifier.fillMaxWidth(),minLines=2,maxLines=4)
        }},confirmButton={TextButton(onClick={onSubmit(reason,details)}){Text(L("Submit Report"))}},
        dismissButton={TextButton(onClick=onDismiss){Text(L("Cancel"))}})
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable internal fun PlayerPalette(state:NativeUiState,onJump:(Int)->Unit,onDismiss:()->Unit) {
    val entries=state.session.array("palette").objects()
    ModalBottomSheet(onDismissRequest=onDismiss) {
        Column(Modifier.fillMaxWidth().heightIn(max=540.dp).padding(horizontal=16.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
            Text(L("Question Palette"),style=MaterialTheme.typography.titleLarge,fontWeight=FontWeight.Bold)
            Text(practiceLabel(state.locale,"Green: Answered · Grey: Unanswered · Purple: Marked · Orange: Not Attempted · Blue border: Current",
                "हरा: उत्तर दिया · धूसर: बाकी · बैंगनी: चिह्नित · नारंगी: प्रयास नहीं किया · नीली सीमा: वर्तमान"),
                style=MaterialTheme.typography.bodySmall,color=inkMuted)
            LazyColumn(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(10.dp)) {
                items(entries.chunked(6)){line->
                    Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        line.forEach{entry->
                            val pos=entry.optInt("position")
                            Box(Modifier.weight(1f)) {
                                PaletteNumber(entry,pos==state.position,Modifier.fillMaxWidth()) {onJump(pos)}
                            }
                        }
                        repeat(6-line.size){Spacer(Modifier.weight(1f))}
                    }
                }
            }
            Spacer(Modifier.height(10.dp))
        }
    }
}
@Composable internal fun PaletteNumber(entry:JSONObject,current:Boolean,modifier:Modifier=Modifier,onClick:()->Unit) {
    val state=entry.string("status").ifBlank{entry.string("state")}
    val colour=when(state){"answered"->green;"explicit_skip"->orange;"blank","not_visited","unanswered"->Color.Gray;else->Color.Gray}
    Box(modifier.heightIn(min=42.dp).clickable(onClick=onClick),contentAlignment=Alignment.Center) {
        Box(Modifier.size(36.dp).background(colour,CircleShape)
            .border(if(current)3.dp else 0.dp,if(current)brightBlue else Color.Transparent,CircleShape),contentAlignment=Alignment.Center){
            Text(entry.optInt("position").toString(),fontSize=12.sp,fontWeight=FontWeight.Bold,color=Color.White)
        }
        if(entry.optBoolean("marked_for_review"))Text("★",modifier=Modifier.align(Alignment.TopEnd),color=purple,fontSize=12.sp)
    }
}

/** Three fixed regions: header | ONLY scrolling content | bottom navigation/action strips. */
@Composable internal fun PlayerScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    val scroll=rememberScrollState()
    val paletteScroll=rememberLazyListState()
    val scope=rememberCoroutineScope()
    var paletteOpen by remember{mutableStateOf(false)}
    var reportOpen by remember{mutableStateOf(false)}
    var confirmSubmit by remember{mutableStateOf(false)}
    var confirmExit by remember{mutableStateOf(false)}
    var explainText by remember(s.position,s.sessionKind){mutableStateOf<String?>(null)}
    var explainReplay by remember(s.position,s.sessionKind){mutableIntStateOf(0)}
    val mock=s.sessionKind==SessionKind.MOCK
    val practice=s.sessionKind==SessionKind.PRACTICE
    val paused=s.session.string("status")=="paused"
    val lifecycleOwner=LocalLifecycleOwner.current
    val q=s.question
    val entries=s.session.array("palette").objects()
    val total=entries.size.coerceAtLeast(s.session.optInt("question_count",0))
    val accepted=s.feedback.length()>0
    val locked=practice && (entries.firstOrNull{it.optInt("position")==s.position}?.string("state") in listOf("answered","explicit_skip"))
    val deadline=s.session.string("deadline_at")
    val serverNow=s.session.string("server_now")
    val timeBase=remember(deadline,serverNow){runCatching{
        Instant.parse(deadline).epochSecond-Instant.parse(serverNow).epochSecond
    }.getOrNull()?.let{it to SystemClock.elapsedRealtime()}}
    var ticks by remember{mutableIntStateOf(0)}
    LaunchedEffect(deadline,serverNow){while(isActive){delay(1000);ticks++}}
    val seconds:Long?=if(paused)s.session.optInt("paused_remaining_seconds",0).coerceAtLeast(0).toLong()
        else timeBase?.let{(time,base)->(time-(SystemClock.elapsedRealtime()-base)/1000 + ticks*0).coerceAtLeast(0)}
    LaunchedEffect(s.position,entries.size){
        val index=entries.indexOfFirst{it.optInt("position")==s.position}
        if(index>=0){
            val visible=paletteScroll.layoutInfo.visibleItemsInfo.size.coerceAtLeast(5)
            paletteScroll.animateScrollToItem((index-visible/2).coerceAtLeast(0))
        }
    }
    LaunchedEffect(mock,practice,s.session.long("attempt_id"),s.session.long("id"),s.session.string("status")) {
        if(mock && s.session.long("attempt_id")>0 && s.session.string("status")=="active")
            while(isActive){delay(30_000);vm.heartbeat()}
    }
    DisposableEffect(lifecycleOwner,mock,s.session.long("attempt_id")) {
        val lifecycle=lifecycleOwner.lifecycle
        val observer=LifecycleEventObserver{_,event->when(event){
            Lifecycle.Event.ON_PAUSE->if(mock)vm.setQuestionTimingVisible(false)
            Lifecycle.Event.ON_RESUME->if(mock)vm.setQuestionTimingVisible(true)
            else->Unit
        }}
        lifecycle.addObserver(observer)
        if(mock)vm.setQuestionTimingVisible(lifecycle.currentState.isAtLeast(Lifecycle.State.RESUMED))
        onDispose{lifecycle.removeObserver(observer);if(mock)vm.setQuestionTimingVisible(false)}
    }
    LaunchedEffect(mock,s.session.long("attempt_id"),s.session.string("status")){
        if(mock&&s.session.string("status")=="active")while(isActive){delay(15_000);vm.flushQuestionTiming()}
    }
    BackHandler {if(s.dirty)confirmExit=true else go(Page.CENTER)}
    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        Surface(tonalElevation=2.dp,shadowElevation=2.dp) {
            Row(Modifier.fillMaxWidth().padding(horizontal=11.dp,vertical=7.dp),verticalAlignment=Alignment.CenterVertically) {
                IconButton(onClick={if(s.dirty)confirmExit=true else go(Page.CENTER)}) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack,L("Leave player"))
                }
                Column(Modifier.weight(1f)) {
                    Text(if(mock)"Mock / Live Test" else if(practice)L("Practice Session") else "Recovery Verification",
                        color=textInk,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
                    Text("Q${s.position} / $total  •  ${if(s.dirty)L("Unsaved") else L("Saved")}",
                        style=MaterialTheme.typography.labelSmall,color=if(s.dirty)orange else inkMuted)
                }
                if(seconds!=null)Text("${seconds/60}:${(seconds%60).toString().padStart(2,'0')}",
                    color=if(seconds<120L)red else brightBlue,fontWeight=FontWeight.Bold)
                if(mock||practice)IconButton(onClick=vm::togglePause,enabled=!s.busy&&!s.dirty,
                    modifier=Modifier.size(40.dp)) {
                    Icon(if(paused)Icons.Default.PlayArrow else Icons.Default.Pause,
                        if(paused)L("Resume") else L("Pause"),tint=brightBlue,modifier=Modifier.size(21.dp))
                }
                IconButton(onClick=vm::toggleBookmark,enabled=!s.busy&&!paused) {
                    Icon(if(s.bookmarkSaved)Icons.Default.Bookmark else Icons.Default.BookmarkBorder,
                        if(s.bookmarkSaved)L("Remove Bookmark") else L("Bookmark question"),tint=brightBlue)
                }
            }
        }
        Box(Modifier.weight(1f).fillMaxWidth(),contentAlignment=Alignment.TopCenter) {
            Column(Modifier.fillMaxWidth().widthIn(max=890.dp).verticalScroll(scroll)
                .padding(horizontal=14.dp,vertical=14.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
                Text(practiceLabel(s.locale,"Question ${s.position}","प्रश्न ${s.position}"),style=MaterialTheme.typography.labelMedium,color=inkMuted)
                BilingualLines(q,"stem",Modifier.fillMaxWidth(),true)
                q.array("media").objects().forEach{media->
                    PrivateQuestionMedia(s.questionImages[media.long("media_asset_id")],
                        media.optHuman("alt_en","alt_hi").ifBlank{"Question diagram"})
                }
                q.array("options").objects().forEach{option->
                    val choice=option.string("label")
                    val selected=s.choice==choice
                    val correct=accepted && s.feedback.string("correct_label")==choice
                    val wrong=accepted && selected && !correct
                    val bg=when{correct->green.copy(alpha=.13f);wrong->red.copy(alpha=.13f);selected->fadeBlue;else->MaterialTheme.colorScheme.surface}
                    val outline=when{correct->green;wrong->red;selected->brightBlue;else->MaterialTheme.colorScheme.outlineVariant}
                    Surface(modifier=Modifier.fillMaxWidth().border(1.dp,outline,RoundedCornerShape(13.dp))
                        .clickable(enabled=!s.busy && !locked && !paused){vm.select(choice)},
                        shape=RoundedCornerShape(13.dp),color=bg) {
                        Row(Modifier.padding(10.dp),verticalAlignment=Alignment.Top) {
                            Text(choice,Modifier.padding(top=4.dp,end=12.dp).background(fadeBlue,CircleShape)
                                .padding(horizontal=10.dp,vertical=6.dp),fontWeight=FontWeight.Bold,color=textInk)
                            Column(Modifier.weight(1f)) {
                                BilingualLines(option,"text")
                                PrivateQuestionMedia(s.questionImages[option.long("media_asset_id")],"Option $choice diagram")
                            }
                            if(correct)Icon(Icons.Default.CheckCircle,L("Correct answer"),tint=green)
                            else if(wrong)Icon(Icons.Default.Cancel,L("Incorrect answer"),tint=red)
                        }
                    }
                }
                if(accepted){
                    Badge(if(s.feedback.string("classification")=="correct")L("Correct") else "Answer checked",if(s.feedback.string("classification")=="correct")green else orange)
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        listOf("hi" to L("View Hindi Explanation","हिंदी में समाधान देखें"),
                            "en" to L("View English Explanation","अंग्रेज़ी में समाधान देखें")).forEach{(lang,label)->
                            val text=s.feedback.string("explanation_$lang")
                            if(text.isNotBlank())OutlinedButton(onClick={
                                explainText=text;explainReplay++;scope.launch{scroll.animateScrollTo(scroll.maxValue)}
                            },modifier=Modifier.weight(1f),contentPadding=PaddingValues(7.dp)) {
                                Text(label,fontSize=11.sp,maxLines=2)
                            }
                        }
                    }
                    explainText?.let{TypingExplanation(it,scroll,700,explainReplay)}
                }
                if(practice)OutlinedButton(onClick={reportOpen=true},modifier=Modifier.fillMaxWidth()) {
                    Icon(Icons.Default.Flag,null);Spacer(Modifier.width(8.dp));Text(L("Report Question"))
                }
                Spacer(Modifier.height(8.dp))
            }
        }
        Surface(tonalElevation=2.dp,shadowElevation=3.dp) {
            Column(Modifier.fillMaxWidth().padding(horizontal=9.dp,vertical=5.dp),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                LazyRow(state=paletteScroll,horizontalArrangement=Arrangement.spacedBy(5.dp),contentPadding=PaddingValues(horizontal=4.dp)) {
                    items(entries,key={it.optInt("position")}) {entry->
                        PaletteNumber(entry,entry.optInt("position")==s.position) {
                            if(!s.busy && !s.dirty && !paused)vm.jump(entry.optInt("position"))
                        }
                    }
                }
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(5.dp)) {
                    OutlinedButton(onClick={vm.jump(s.position-1)},enabled=!s.busy && !s.dirty && !paused && s.position>1,
                        modifier=Modifier.weight(1f),contentPadding=PaddingValues(4.dp)){Text(L("Previous"),fontSize=11.sp)}
                    OutlinedButton(onClick={paletteOpen=true},modifier=Modifier.weight(1.3f),
                        contentPadding=PaddingValues(4.dp)){Icon(Icons.Default.GridView,null,Modifier.size(17.dp));Text(" "+L("Question Palette"),fontSize=11.sp)}
                    OutlinedButton(onClick={vm.jump(s.position+1)},enabled=!s.busy && !s.dirty && !paused && s.position<total,
                        modifier=Modifier.weight(1f),contentPadding=PaddingValues(4.dp)){Text(L("Next"),fontSize=11.sp)}
                }
                if(mock){
                    Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(5.dp)) {
                        OutlinedButton(onClick={vm.mark(true);vm.save(next=true)},enabled=!s.busy&&!paused,
                            modifier=Modifier.weight(1.2f),contentPadding=PaddingValues(4.dp)){Text(L("Mark & Next"),fontSize=11.sp)}
                        OutlinedButton(onClick={vm.select(null);vm.save(next=false)},enabled=!s.busy&&!paused,
                            modifier=Modifier.weight(.8f),contentPadding=PaddingValues(4.dp)){Text(L("Clear"),fontSize=11.sp)}
                        Button(onClick={vm.save(next=true)},enabled=!s.busy&&!paused,
                            modifier=Modifier.weight(1.2f),contentPadding=PaddingValues(4.dp)){Text(L("Save & Next"),fontSize=11.sp)}
                    }
                }
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.End) {
                    TextButton(onClick={confirmSubmit=true},enabled=!s.busy && !s.dirty && !paused && total>0) {
                        Text(if(practice)L("Finish Practice") else L("Submit Test"),fontSize=12.sp)
                    }
                }
            }
        }
    }
    if(paletteOpen)PlayerPalette(s,{n->paletteOpen=false;if(!s.dirty && !s.busy && !paused)vm.jump(n)},{paletteOpen=false})
    if(reportOpen)QuestionReportDialog({reportOpen=false},{reason,details->reportOpen=false;vm.reportQuestion(reason,details)})
    if(confirmExit)AlertDialog(onDismissRequest={confirmExit=false},title={Text(L("Unsaved Answer"))},
        text={Text(practiceLabel(s.locale,"Save to the server before leaving, or discard local changes.","जाने से पहले बदलाव सर्वर पर सहेजें या उन्हें हटाएँ।"))},
        confirmButton={TextButton(onClick={confirmExit=false;vm.save(false){go(Page.CENTER)}}){Text(L("Save & Leave"))}},
        dismissButton={Row {
            TextButton(onClick={confirmExit=false;vm.discardUnsavedSelection();go(Page.CENTER)}){Text(L("Discard"))}
            TextButton(onClick={confirmExit=false}){Text(L("Stay"))}
        }})
    if(confirmSubmit)AlertDialog(onDismissRequest={confirmSubmit=false},title={Text(practiceLabel(s.locale,"Submit confirmation","जमा करने की पुष्टि"))},
        text={Text(practiceLabel(s.locale,"Answered: ${s.session.obj("counts").optInt("answered")} · Not Attempted: ${s.session.obj("counts").optInt("explicit_skip")} · Marked: ${s.session.obj("counts").optInt("marked")}. Final submission cannot be undone.","उत्तर दिए: ${s.session.obj("counts").optInt("answered")} · प्रयास नहीं किए: ${s.session.obj("counts").optInt("explicit_skip")} · चिह्नित: ${s.session.obj("counts").optInt("marked")}। अंतिम जमा वापस नहीं लिया जा सकता।"))},
        confirmButton={TextButton(onClick={confirmSubmit=false;vm.submit{go(Page.RESULT)}}){Text(L("Submit"))}},
        dismissButton={TextButton(onClick={confirmSubmit=false}){Text(L("Cancel"))}})
}
