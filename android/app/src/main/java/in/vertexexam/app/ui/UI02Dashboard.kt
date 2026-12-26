package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import android.graphics.BitmapFactory
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject
import java.util.Locale
import java.time.ZoneId
import java.time.ZonedDateTime
import kotlinx.coroutines.delay


private val homeNavy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val homeBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val homeMuted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val homeBorder:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
private val homePanel:Color @Composable get()=MaterialTheme.colorScheme.surface
private val homeGradient:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))

private fun homeSeverityLabel(raw:String,copy:HomeCopy):String=when(raw.lowercase()){
    "critical" -> copy(R.string.vx_home_critical)
    "high" -> copy(R.string.vx_home_high)
    "moderate" -> copy(R.string.vx_home_moderate)
    "strong" -> copy(R.string.vx_home_strong)
    else -> copy(R.string.vx_home_assessment)
}

@Composable
internal fun UI02HomeDashboard(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    val copy = rememberHomeCopy(s.locale)
    val dashboardVm:UI02HomeDataViewModel = androidx.hilt.navigation.compose.hiltViewModel()
    val dashboard by dashboardVm.data.collectAsState()
    LaunchedEffect(s.signedIn,s.examSlug,s.examId,s.me.string("id")) {
        if(s.signedIn && s.examSlug.isNotBlank()) {
            vm.refreshActiveMocks()
            dashboardVm.refresh(s.examSlug,s.examId,s.me.string("id").ifBlank{s.me.string("mobile")})
        } else dashboardVm.invalidate()
    }
    BoxWithConstraints(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        val scheme=MaterialTheme.colorScheme
        val wide=maxWidth>=410.dp
        val tiny=maxWidth<360.dp
        val availableWidth=maxWidth
        val horizontal=if(tiny)14.dp else if(wide)28.dp else 18.dp
        Canvas(Modifier.matchParentSize()) {
            drawCircle(scheme.primaryContainer.copy(alpha=.72f),radius=size.width*.57f,
                center=Offset(size.width*.99f,size.height*.11f))
            drawCircle(scheme.surfaceVariant,radius=size.width*.51f,
                center=Offset(size.width*.06f,size.height*.93f))
        }
        Column(Modifier.widthIn(max=900.dp).fillMaxWidth().align(Alignment.TopCenter)
            .verticalScroll(rememberScrollState()).padding(start=horizontal,end=horizontal,top=12.dp,bottom=25.dp),
            verticalArrangement=Arrangement.spacedBy(17.dp)) {
            UI02Greeting(s,dashboard.unreadNotifications==true,go)
            UI02ExamSelector(s,vm)
            UI02ContinueCard(s,dashboard,vm,go,tiny)
            val pendingMock=s.activeMocks.firstOrNull { it.long("id")>0 && it.string("status") in setOf("active","paused") }
            val pendingPractice=s.practiceHistory.firstOrNull { it.long("id")>0 && it.long("exam_id")==s.examId && it.string("status") in setOf("active","paused") }
            if(pendingMock!=null && pendingPractice!=null) UI02PendingPracticeCard(s,pendingPractice,vm,go)
            UI02LiveCard(s,dashboard,vm,go)
            UI02QuickActions(s.locale,go,wide)
            UI02SectionHeading(copy(R.string.vx_home_progress),s.examName.takeIf { it.isNotBlank() })
            UI02Progress(s,dashboard,go,availableWidth>=460.dp)
            UI02SectionHeading(copy(R.string.vx_home_topics),actionLabel=copy(R.string.vx_home_all),action={go(Page.PRACTICE)})
            UI02WeakConcepts(s,dashboard,vm,go,wide)
            UI02SectionHeading(copy(R.string.vx_home_recent),actionLabel=copy(R.string.vx_home_view_all),action={go(Page.HISTORY)})
            UI02RecentPerformance(s,dashboard,vm,go)
        }
    }
}

@Composable private fun UI02Greeting(s:NativeUiState,unread:Boolean,go:(Page)->Unit) {
    val copy = rememberHomeCopy(s.locale)
    val name=s.me.string("name").trim().ifBlank { copy(R.string.vx_home_student) }.take(45)
    val time=remember { ZonedDateTime.now(ZoneId.of("Asia/Kolkata")).hour }
    val greeting=when(time){in 4..11->copy(R.string.vx_home_morning); in 12..16->copy(R.string.vx_home_afternoon);else->copy(R.string.vx_home_evening)}
    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(12.dp)) {
        val avatar=remember(s.avatarBytes) { s.avatarBytes?.let { bytes ->
            BitmapFactory.decodeByteArray(bytes,0,bytes.size)?.asImageBitmap()
        } }
        Box(Modifier.size(53.dp).clip(CircleShape)
            .background(Brush.linearGradient(listOf(MaterialTheme.colorScheme.primaryContainer,
                MaterialTheme.colorScheme.surfaceVariant))),
            contentAlignment=Alignment.Center) {
            if(avatar!=null) Image(avatar,copy(R.string.vx_home_student_photo),Modifier.fillMaxSize(),contentScale=ContentScale.Crop)
            else Text(name.firstOrNull()?.uppercaseChar()?.toString() ?: "",fontSize=26.sp,fontWeight=FontWeight.Bold,color=homeBlue)
        }
        Box(Modifier.width(1.dp).height(45.dp).background(homeBorder))
        Column(Modifier.weight(1f)) {
            Text("$greeting, $name",fontSize=19.sp,fontWeight=FontWeight.ExtraBold,
                color=homeNavy,maxLines=2,overflow=TextOverflow.Ellipsis)
            Text(copy(R.string.vx_home_intro),fontSize=12.sp,color=homeMuted,maxLines=2)
        }
        Box {
            IconButton(onClick={go(Page.NOTIFICATIONS)}) {
                Icon(Icons.Default.Notifications,copy(R.string.vx_home_notifications),
                    tint=homeNavy,modifier=Modifier.size(25.dp))
            }
            if(unread) Box(Modifier.align(Alignment.TopEnd).padding(top=5.dp,end=5.dp).size(9.dp)
                .clip(CircleShape).background(Color(0xFFE76B10)))
        }
    }
}

@Composable private fun UI02ExamSelector(s:NativeUiState,vm:NativeViewModel) {
    val copy = rememberHomeCopy(s.locale)
    var expanded by remember { mutableStateOf(false) }
    val selected=s.exams.firstOrNull { it.slug==s.examSlug }
    val title=selected?.localizedName(s.locale).orEmpty().ifBlank {s.examName.ifBlank {copy(R.string.vx_home_choose)} }
    Box {
        Surface(shape=RoundedCornerShape(24.dp),color=homePanel,border=androidx.compose.foundation.BorderStroke(1.dp,homeBorder),
            shadowElevation=3.dp,modifier=Modifier.widthIn(max=380.dp)) {
            Row(Modifier.clickable(role=Role.Button,onClick={expanded=true}).padding(end=12.dp),
                verticalAlignment=Alignment.CenterVertically) {
                Box(Modifier.size(46.dp).background(MaterialTheme.colorScheme.primaryContainer,CircleShape),contentAlignment=Alignment.Center) {
                    Icon(Icons.Default.TrackChanges,null,tint=homeBlue,modifier=Modifier.size(25.dp))
                }
                Spacer(Modifier.width(9.dp))
                Text(copy(R.string.vx_home_target) + ":",fontSize=12.sp,color=homeMuted)
                Spacer(Modifier.width(5.dp))
                Text(title,Modifier.weight(1f,fill=false),fontWeight=FontWeight.Bold,color=homeBlue,
                    fontSize=13.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                Spacer(Modifier.width(7.dp))
                Icon(Icons.Default.KeyboardArrowDown,copy(R.string.vx_home_choose_target),tint=homeBlue)
            }
        }
        DropdownMenu(expanded=expanded,onDismissRequest={expanded=false}) {
            if(s.exams.isEmpty()) DropdownMenuItem(text={Text(copy(R.string.vx_home_no_exams))},onClick={expanded=false})
            s.exams.forEach {exam->
                DropdownMenuItem(text={Text(exam.localizedName(s.locale).ifBlank{exam.slug})},
                    onClick={expanded=false;vm.chooseExam(exam)},
                    leadingIcon={if(exam.slug==s.examSlug)Icon(Icons.Default.Check,null,tint=homeBlue)})
            }
        }
    }
}

@Composable private fun UI02ContinueCard(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit,tiny:Boolean) {
    val copy = rememberHomeCopy(s.locale)
    val current=s.activeMocks.firstOrNull {it.long("id")>0 && it.string("status") in setOf("active","paused")}
    val pendingPractice=s.practiceHistory.firstOrNull {it.long("id")>0 && it.long("exam_id")==s.examId && it.string("status") in setOf("active","paused")}
    val attempts=dashboard.attempts?.list().orEmpty().filter { it.long("exam_id")==s.examId }
    val completedMock=attempts.any { it.string("status") in setOf("submitted","auto_submitted") && it.string("test_type")!="live" }
    val activityLoaded=dashboard.attempts!=null && s.activeMocksExamId==s.examId && s.practiceHistoryExamId==s.examId
    val firstMock=activityLoaded && s.examId>0 && s.examSlug.isNotBlank() && current==null && pendingPractice==null && !completedMock
    val id=current?.long("id") ?: 0L
    val isLive=current?.string("test_type")=="live"
    val mockName=current?.localizedName(s.locale).orEmpty().ifBlank { copy(R.string.vx_home_mock) }
    val title=when {
        current!=null -> copy(if(isLive)R.string.vx_home_resume_live else R.string.vx_home_resume_mock)
        pendingPractice!=null -> copy(R.string.vx_home_resume)
        firstMock -> copy(R.string.vx_home_first_mock_title)
        else -> copy(R.string.vx_home_continue)
    }
    val subtitle=when {
        current!=null -> copy(R.string.vx_home_pending_mock,mockName)
        pendingPractice!=null -> copy(R.string.vx_home_pending_practice)
        firstMock -> copy(R.string.vx_home_first_mock_body)
        else -> copy(R.string.vx_home_prepare,s.examName.ifBlank { copy(R.string.vx_home_your_exam) })
    }
    val action=when {
        current!=null -> copy(if(isLive)R.string.vx_home_resume_live else R.string.vx_home_resume_mock)
        pendingPractice!=null -> copy(R.string.vx_home_resume)
        firstMock -> copy(R.string.vx_home_first_mock_action)
        else -> copy(R.string.vx_home_start)
    }
    Surface(shape=RoundedCornerShape(26.dp),color=MaterialTheme.colorScheme.surface,
        border=androidx.compose.foundation.BorderStroke(1.5.dp,homeBorder),shadowElevation=6.dp) {
        Box(Modifier.fillMaxWidth().background(Brush.horizontalGradient(listOf(
            MaterialTheme.colorScheme.surface,MaterialTheme.colorScheme.surfaceVariant)))) {
            Row(Modifier.fillMaxWidth().padding(start=18.dp,top=20.dp,bottom=18.dp,end=8.dp),
                verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(9.dp)) {
                    val titleText=if(title==copy(R.string.vx_home_continue)) buildAnnotatedString {
                        val phrase=title;val split=phrase.lastIndexOf(' ')
                        if(split>0){append(phrase.substring(0,split+1));pushStyle(SpanStyle(color=homeBlue));append(phrase.substring(split+1));pop()}
                        else append(phrase)
                    } else buildAnnotatedString {append(title)}
                    Text(titleText,fontWeight=FontWeight.ExtraBold,color=homeNavy,
                        fontSize=if(tiny)23.sp else 26.sp,lineHeight=29.sp)
                    Text(subtitle,
                        color=homeMuted,fontSize=12.sp,lineHeight=16.sp,maxLines=3)
                    Row(verticalAlignment=Alignment.CenterVertically) {
                        UI02ActionButton(action,
                            enabled=(!s.busy && (id>0 || pendingPractice!=null || s.examSlug.isNotBlank())),modifier=Modifier.weight(1f,fill=false)) {
                            when {
                                id>0 -> vm.resume(SessionKind.MOCK,id){go(Page.PLAYER)}
                                pendingPractice!=null -> vm.resume(SessionKind.PRACTICE,pendingPractice.long("id")){go(Page.PLAYER)}
                                firstMock -> go(Page.CENTER)
                                else -> go(Page.PRACTICE)
                            }
                        }
                    }
                }
                Image(painterResource(R.drawable.dashboard_book),copy(R.string.vx_home_book),
                    modifier=Modifier.width(if(tiny)104.dp else 136.dp).height(154.dp),contentScale=ContentScale.Fit)
            }
        }
    }
}

@Composable private fun UI02PendingPracticeCard(s:NativeUiState,attempt:JSONObject,vm:NativeViewModel,go:(Page)->Unit) {
    val copy=rememberHomeCopy(s.locale)
    UI02Tile {
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
            UI02IconBox(R.drawable.feature_weakness)
            Column(Modifier.weight(1f)) {
                Text(copy(R.string.vx_home_resume),fontWeight=FontWeight.Bold,color=homeNavy,fontSize=14.sp)
                Text(copy(R.string.vx_home_pending_practice),color=homeMuted,fontSize=11.sp)
            }
            UI02ActionButton(copy(R.string.vx_home_resume),enabled=!s.busy) {
                vm.resume(SessionKind.PRACTICE,attempt.long("id")){go(Page.PLAYER)}
            }
        }
    }
}

@Composable private fun UI02LiveCard(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit) {
    val copy = rememberHomeCopy(s.locale)
    val cached=dashboard.liveMocks ?: s.pagePayloads[Page.MOCKS] ?: s.pagePayloads[Page.CENTER]
    val live=cached?.list()?.firstOrNull { it.string("type")=="live" }
    val schedule=live?.obj("scheduled")
    val startsAt=schedule?.optHuman("starts_at")?.takeIf {it.isNotBlank()}
    val formatted=startsAt?.let(::UI02SafeDate)
    var countdownNow by remember(startsAt) { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(startsAt) {
        if(startsAt!=null) while(true) {
            delay(60_000L)
            countdownNow=System.currentTimeMillis()
        }
    }
    val countdown=startsAt?.let{UI02Countdown(it,countdownNow)}
    BoxWithConstraints {
        // Keep the web-style trailing action on normal phones; only reserve a
        // stacked layout for unusually narrow screens.
        val compact=maxWidth<300.dp
        UI02Tile(Modifier.fillMaxWidth(),padding=13.dp) {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(11.dp)) {
                UI02IconBox(R.drawable.feature_live_test)
                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(4.dp)) {
                    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                        Text(copy(R.string.vx_home_upcoming),modifier=Modifier.weight(1f),color=homeNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,
                            maxLines=1,overflow=TextOverflow.Ellipsis)
                        // The web dashboard uses this as a browse card, so keep the
                        // EXPLORE pill visible even when there is no live item yet.
                        UI02Chip(copy(R.string.vx_home_explore),Color(0xFFE76B10))
                    }
                    Text(live?.localizedName(s.locale)?.takeIf {it.isNotBlank() }
                        ?: copy(R.string.vx_home_find,s.examName.ifBlank { copy(R.string.vx_home_your_exam) }),
                        fontSize=12.sp,color=homeNavy,fontWeight=FontWeight.SemiBold,maxLines=2,overflow=TextOverflow.Ellipsis)
                    if(formatted!=null) Text(formatted,fontSize=11.sp,color=homeMuted,maxLines=1,overflow=TextOverflow.Ellipsis)
                }
                if(!compact) {
                    Column(horizontalAlignment=Alignment.CenterHorizontally) {
                        if(countdown!=null) {
                            UI02CountdownBadge(countdown,s.locale)
                            Spacer(Modifier.height(6.dp))
                        }
                        UI02OutlineButton(copy(R.string.vx_home_details) + "  →",modifier=Modifier.width(122.dp)) {
                            vm.requestCenterLive();go(Page.CENTER)
                        }
                    }
                }
            }
            if(compact && countdown!=null) {
                Spacer(Modifier.height(5.dp)); UI02CountdownBadge(countdown,s.locale)
            }
            if(compact) {
                Spacer(Modifier.height(8.dp))
                UI02OutlineButton(copy(R.string.vx_home_details) + "  →",modifier=Modifier.fillMaxWidth()) {
                    vm.requestCenterLive();go(Page.CENTER)
                }
            }
        }
    }
}

private fun UI02SafeDate(raw:String):String? = displayDateTime(raw).takeIf { it.isNotBlank() && it != raw.trim() }

private fun UI02Countdown(raw:String,nowMillis:Long):List<String>? = try {
    val target=java.time.OffsetDateTime.parse(raw).toInstant()
    val seconds=java.time.Duration.between(java.time.Instant.ofEpochMilli(nowMillis),target).seconds
    if(seconds<=0)null else {
        val days=seconds/86400;val hours=(seconds%86400)/3600;val mins=(seconds%3600)/60
        listOf(days.toString().padStart(2,'0'),hours.toString().padStart(2,'0'),mins.toString().padStart(2,'0'))
    }
} catch(_:Exception){null}

@Composable private fun UI02CountdownBadge(values:List<String>,locale:String) {
    Surface(color=MaterialTheme.colorScheme.primaryContainer.copy(alpha=.42f),shape=RoundedCornerShape(15.dp)) {
        Row(Modifier.padding(horizontal=8.dp,vertical=7.dp),horizontalArrangement=Arrangement.spacedBy(5.dp),
            verticalAlignment=Alignment.CenterVertically) {
            values.forEachIndexed {index,value->
                Column(horizontalAlignment=Alignment.CenterHorizontally) {
                    Text(value,color=homeBlue,fontSize=15.sp,fontWeight=FontWeight.ExtraBold)
                    val copy=rememberHomeCopy(locale)
                    Text(copy(when(index){0->R.string.vx_home_countdown_days;1->R.string.vx_home_countdown_hours;else->R.string.vx_home_countdown_minutes}),color=homeMuted,fontSize=8.sp)
                }
            }
        }
    }
}

@Composable private fun UI02QuickActions(locale:String,go:(Page)->Unit,wide:Boolean) {
    val copy = rememberHomeCopy(locale)
    val items=listOf(Triple(copy(R.string.vx_home_mocks),R.drawable.feature_mock_test,Page.CENTER),
        Triple(copy(R.string.vx_home_weak_practice),R.drawable.feature_weakness,Page.WEAKNESS),
        Triple(copy(R.string.vx_home_results),R.drawable.feature_analytics,Page.HISTORY),
        Triple(copy(R.string.vx_home_revision),R.drawable.feature_revision,Page.REVISION))
    // The reference dashboard keeps all four shortcuts in one compact row.
    // The cards are intentionally small on phone widths so the next sections
    // remain visible without turning the home screen into a tall two-column grid.
    val chunk=4
    Column(verticalArrangement=Arrangement.spacedBy(10.dp)) {
        items.chunked(chunk).forEach {row->
            Row(horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                row.forEach {(name,asset,page)->
                    UI02Tile(Modifier.weight(1f).heightIn(min=110.dp).clickable(role=Role.Button,onClick={go(page)}),padding=11.dp) {
                        Image(painterResource(asset),null,Modifier.size(49.dp).align(Alignment.CenterHorizontally))
                        Spacer(Modifier.height(3.dp))
                        Text(name,Modifier.fillMaxWidth(),textAlign=TextAlign.Center,fontSize=12.sp,
                            fontWeight=FontWeight.Bold,color=homeNavy,lineHeight=15.sp,minLines=2)
                    }
                }
            }
        }
    }
}

@Composable private fun UI02SectionHeading(title:String,badge:String?=null,
    actionLabel:String?=null,action:(()->Unit)?=null) {
    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
        Text(title,Modifier.weight(1f),fontSize=19.sp,color=homeNavy,fontWeight=FontWeight.ExtraBold)
        if(!badge.isNullOrBlank()) UI02Chip(badge,homeBlue)
        if(action!=null && actionLabel!=null) TextButton(onClick=action,contentPadding=PaddingValues(horizontal=3.dp)) {
            Text("$actionLabel  →",color=homeBlue,fontWeight=FontWeight.Bold,fontSize=12.sp)
        }
    }
}

@Composable private fun UI02Progress(s:NativeUiState,dashboard:UI02HomeSnapshot,go:(Page)->Unit,wide:Boolean) {
    val copy = rememberHomeCopy(s.locale)
    val points=(dashboard.analytics ?: s.pagePayloads[Page.ANALYTICS])?.array("progress")?.objects().orEmpty()
    val latest=points.lastOrNull()
    val accuracy=latest?.opt("accuracy_pct")?.takeIf {it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()?.takeIf{it in 0.0..100.0}
    val score=latest?.opt("score")?.takeIf {it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()
    val practiceCount=dashboard.practiceProgress?.array("concepts")?.objects()?.sumOf{it.optInt("total").coerceAtLeast(0)}
    val mockCount=dashboard.attempts?.list().orEmpty().filter {it.long("exam_id")==s.examId && it.string("status") in setOf("submitted","auto_submitted")}
        .sumOf {it.obj("result_summary").optInt("question_count").coerceAtLeast(0)}
    val questionCount=practiceCount?.plus(mockCount)
    Row(horizontalArrangement=Arrangement.spacedBy(8.dp),verticalAlignment=Alignment.CenterVertically) {
        UI02Tile(Modifier.weight(1.04f).heightIn(min=91.dp).clickable(role=Role.Button,onClick={go(Page.ANALYTICS)}),padding=9.dp) {
            if(wide) {
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                    UI02AccuracyRing(accuracy)
                    Text(copy(R.string.vx_home_accuracy),fontWeight=FontWeight.Bold,color=homeNavy,fontSize=11.sp,maxLines=1,
                        overflow=TextOverflow.Ellipsis)
                }
            } else {
                Column(Modifier.fillMaxWidth(),horizontalAlignment=Alignment.CenterHorizontally,
                    verticalArrangement=Arrangement.spacedBy(3.dp)) {
                    UI02AccuracyRing(accuracy,44.dp)
                    Text(copy(R.string.vx_home_accuracy),fontWeight=FontWeight.Bold,color=homeNavy,fontSize=10.sp,
                        maxLines=1,overflow=TextOverflow.Ellipsis)
                }
            }
        }
        UI02MetricCard(Modifier.weight(1f),Icons.Default.Layers,questionCount?.takeIf{it>0}?.toString() ?: "—",
            copy(R.string.vx_home_questions_practiced),go)
        UI02MetricCard(Modifier.weight(1f),Icons.Default.EmojiEvents,score?.let {"${"%.0f".format(Locale.US,it)}"} ?: "—",
            copy(R.string.vx_home_score),go)
    }
}

@Composable private fun UI02AccuracyRing(value:Double?,size:androidx.compose.ui.unit.Dp=52.dp) {
    val blue=homeBlue
    Box(Modifier.size(size),contentAlignment=Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            drawArc(blue.copy(alpha=.15f),-90f,360f,false,style=androidx.compose.ui.graphics.drawscope.Stroke(width=5.dp.toPx()))
            if(value!=null) drawArc(blue,-90f,(value/100f*360f).toFloat(),false,
                style=androidx.compose.ui.graphics.drawscope.Stroke(width=5.dp.toPx(),cap=androidx.compose.ui.graphics.StrokeCap.Round))
        }
        Text(value?.let{"${"%.0f".format(Locale.US,it)}%"} ?: "—",fontSize=10.sp,fontWeight=FontWeight.ExtraBold,color=homeNavy)
    }
}

@Composable private fun UI02MetricCard(modifier:Modifier,icon:androidx.compose.ui.graphics.vector.ImageVector,value:String,label:String,go:(Page)->Unit) {
    UI02Tile(modifier.heightIn(min=91.dp).clickable(role=Role.Button,onClick={go(Page.ANALYTICS)}),padding=9.dp) {
        Icon(icon,null,tint=homeBlue,modifier=Modifier.size(23.dp))
        Text(value,fontSize=16.sp,fontWeight=FontWeight.ExtraBold,color=homeNavy,maxLines=1,overflow=TextOverflow.Ellipsis)
        Text(label,fontSize=9.sp,color=homeMuted,lineHeight=11.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
    }
}

@Composable private fun UI02WeakConcepts(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit,wide:Boolean) {
    val copy = rememberHomeCopy(s.locale)
    val report=dashboard.weakness ?: s.pagePayloads[Page.WEAKNESS]
    val locked=report?.obj("data")?.optBoolean("upgrade_required",false)==true
    val concepts=if(report?.string("status")=="ready" && !locked)
        report.obj("data").array("profiles").objects().take(3) else emptyList()
    if(concepts.isEmpty()) {
        UI02Tile {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                Icon(Icons.Default.Psychology,null,tint=homeBlue,modifier=Modifier.size(28.dp))
                Text(if(locked)copy(R.string.vx_home_locked)
                    else copy(R.string.vx_home_open_weak),
                    Modifier.weight(1f),color=homeMuted,fontSize=12.sp)
                TextButton(onClick={go(Page.WEAKNESS)}) {Text(copy(R.string.vx_home_view),color=homeBlue)}
            }
        }
    } else {
        Column(verticalArrangement=Arrangement.spacedBy(9.dp)) {
            concepts.chunked(3).forEach {items ->
                Row(horizontalArrangement=Arrangement.spacedBy(9.dp)) {
                    items.forEach { concept ->
                        UI02Tile(Modifier.weight(1f).heightIn(min=135.dp),padding=10.dp) {
                            Icon(Icons.Default.Psychology,null,tint=homeBlue,modifier=Modifier.size(26.dp))
                            Text(concept.localizedName(s.locale).ifBlank{copy(R.string.vx_home_concept)},
                                fontWeight=FontWeight.Bold,color=homeNavy,fontSize=12.sp,maxLines=2)
                            val severity=concept.string("severity")
                            if(severity.isNotBlank()) UI02Chip(homeSeverityLabel(severity,copy),
                                if(severity=="critical" || severity=="high")Color(0xFFE75C3E) else Color(0xFFE58A04))
                            UI02OutlineButton(copy(R.string.vx_home_practice) + "  →") {vm.preparePractice(if(concept.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",concept.long("id").takeIf{it>0}?:concept.long("concept_id"));go(Page.PRACTICE)}
                        }
                    }
                }
            }
        }
    }
}

@Composable private fun UI02RecentPerformance(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit) {
    val copy = rememberHomeCopy(s.locale)
    val attempts=dashboard.attempts?.list().orEmpty().ifEmpty{s.historyRows}
    val last=attempts.firstOrNull {it.long("id")>0} ?: attempts.firstOrNull {it.long("attempt_id")>0}
    BoxWithConstraints {
        val compact=maxWidth<390.dp
        UI02Tile(Modifier.fillMaxWidth()) {
            if(last==null) {
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                    UI02IconBox(R.drawable.feature_analytics)
                    Text(copy(R.string.vx_home_no_history),Modifier.weight(1f),fontSize=12.sp,color=homeMuted)
                    TextButton(onClick={go(Page.HISTORY)}) {Text(copy(R.string.vx_home_history),color=homeBlue)}
                }
            } else {
                val summary=last.obj("result_summary")
                val resultScore=summary.opt("score")?.takeIf{it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()
                val resultAccuracy=summary.opt("accuracy_pct")?.takeIf{it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()
                val openResult:()->Unit={
                    val id=last.long("id").takeIf{it>0} ?: last.long("attempt_id")
                    if(id>0) vm.openFinishedAttempt(id) {go(Page.RESULT)} else go(Page.HISTORY)
                }
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                    UI02IconBox(R.drawable.feature_analytics)
                    Column(Modifier.weight(1f)) {
                        Text(mockAttemptTitle(last,s.locale,copy(R.string.vx_home_mock)),
                            fontWeight=FontWeight.Bold,fontSize=12.sp,color=homeNavy,maxLines=2,overflow=TextOverflow.Ellipsis)
                        Text(displayDateTime(last.optHuman("submitted_at","created_at")),
                            fontSize=11.sp,color=homeMuted,maxLines=1,overflow=TextOverflow.Ellipsis)
                    }
                    if(!compact) {
                        if(resultScore!=null) UI02ResultMetric("${"%.0f".format(Locale.US,resultScore)}",copy(R.string.vx_home_score),homeNavy)
                        if(resultAccuracy!=null) UI02ResultMetric("${"%.0f".format(Locale.US,resultAccuracy)}%",copy(R.string.vx_home_accuracy),Color(0xFF16834A))
                        UI02ActionButton(copy(R.string.vx_home_view_analysis),onClick=openResult)
                    }
                }
                if(compact) {
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                        horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                        if(resultScore!=null) UI02ResultMetric("${"%.0f".format(Locale.US,resultScore)}",copy(R.string.vx_home_score),homeNavy)
                        if(resultAccuracy!=null) UI02ResultMetric("${"%.0f".format(Locale.US,resultAccuracy)}%",copy(R.string.vx_home_accuracy),Color(0xFF16834A))
                        Spacer(Modifier.weight(1f))
                        UI02ActionButton(copy(R.string.vx_home_view_analysis),onClick=openResult)
                    }
                }
            }
        }
    }
}

@Composable private fun UI02ResultMetric(value:String,label:String,color:Color) {
    Column(horizontalAlignment=Alignment.CenterHorizontally) {
        Text(value,fontSize=14.sp,fontWeight=FontWeight.ExtraBold,color=color,maxLines=1)
        Text(label,fontSize=9.sp,color=homeMuted,maxLines=1,overflow=TextOverflow.Ellipsis)
    }
}

@Composable private fun UI02IconBox(res:Int) {
    Box(Modifier.size(55.dp).clip(RoundedCornerShape(15.dp)).background(MaterialTheme.colorScheme.primaryContainer),contentAlignment=Alignment.Center) {
        Image(painterResource(res),null,modifier=Modifier.size(43.dp),contentScale=ContentScale.Fit)
    }
}

@Composable private fun UI02Tile(modifier:Modifier=Modifier,padding:androidx.compose.ui.unit.Dp=16.dp,
    content:@Composable ColumnScope.()->Unit) {
    Surface(modifier,shape=RoundedCornerShape(20.dp),color=homePanel,
        border=androidx.compose.foundation.BorderStroke(1.dp,homeBorder),shadowElevation=3.dp) {
        Column(Modifier.padding(padding),verticalArrangement=Arrangement.spacedBy(6.dp),content=content)
    }
}

@Composable private fun UI02Chip(text:String,color:Color) {
    Surface(color=color.copy(alpha=.10f),shape=RoundedCornerShape(30.dp)) {
        Text(text,Modifier.widthIn(max=130.dp).padding(horizontal=9.dp,vertical=4.dp),fontSize=10.sp,
            fontWeight=FontWeight.SemiBold,color=color,maxLines=1,overflow=TextOverflow.Ellipsis)
    }
}

@Composable private fun UI02ActionButton(label:String,enabled:Boolean=true,modifier:Modifier=Modifier,onClick:()->Unit) {
    Box(modifier.heightIn(min=42.dp).clip(RoundedCornerShape(13.dp))
        .background(if(enabled)homeGradient else Brush.horizontalGradient(listOf(homeMuted.copy(alpha=.45f),homeMuted.copy(alpha=.45f))))
        .clickable(enabled=enabled,role=Role.Button,onClick=onClick)
        .padding(horizontal=15.dp,vertical=11.dp),contentAlignment=Alignment.Center) {
        Text(label,color=Color.White,fontWeight=FontWeight.Bold,fontSize=12.sp,maxLines=2,textAlign=TextAlign.Center)
    }
}

@Composable private fun UI02OutlineButton(label:String,modifier:Modifier=Modifier,onClick:()->Unit) {
    Surface(modifier.clip(RoundedCornerShape(13.dp)).clickable(role=Role.Button,onClick=onClick),
        color=homePanel,shape=RoundedCornerShape(13.dp),border=androidx.compose.foundation.BorderStroke(1.dp,homeBlue)) {
        Box(Modifier.padding(horizontal=14.dp,vertical=10.dp),contentAlignment=Alignment.Center) {
            Text(label,color=homeBlue,fontWeight=FontWeight.Bold,fontSize=12.sp,textAlign=TextAlign.Center)
        }
    }
}
private fun mockAttemptTitle(record:JSONObject,locale:String,fallback:String):String {
    val name=record.localizedName(locale).ifBlank{fallback}
    val number=record.optInt("mock_attempt_number",record.optInt("attempt_number",1))
    return if(number>1) "$name - #$number" else name
}
