package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.designsystem.VertexColors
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
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject
import java.util.Locale
import java.time.ZoneId
import java.time.ZonedDateTime

/** UI-02 · Approved screen06 recreation. All actions delegate to the original NativeViewModel.
 * Scores, streaks, countdowns and weak concepts are NEVER invented from the design mockup.
 * Read-only dashboard values use previously verified native repository responses only.
 */
private val homeNavy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val homeBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val homeMuted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val homeBorder:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
private val homePanel:Color @Composable get()=MaterialTheme.colorScheme.surface
private val homeGradient:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))

private fun homeLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun homeSeverityLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "critical"->homeLabel(locale,"Critical","बहुत अधिक ध्यान")
    "high"->homeLabel(locale,"High","अधिक ध्यान")
    "moderate"->homeLabel(locale,"Needs Practice","अभ्यास ज़रूरी")
    "strong"->homeLabel(locale,"Strong","अच्छी तैयारी")
    else->homeLabel(locale,"Assessment Needed","आकलन बाकी")
}

@Composable
internal fun UI02HomeDashboard(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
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
            UI02Greeting(s,go)
            UI02ExamSelector(s,vm)
            UI02ContinueCard(s,vm,go,tiny)
            UI02LiveCard(s,dashboard,vm,go)
            UI02QuickActions(s.locale,go,wide)
            UI02SectionHeading(homeLabel(s.locale,"Your Progress","आपकी प्रगति"),s.examName.takeIf { it.isNotBlank() })
            UI02Progress(s,dashboard,go,wide)
            UI02SectionHeading(homeLabel(s.locale,"Weak Topics","कमजोर विषय"),actionLabel=homeLabel(s.locale,"Practice All","सभी का अभ्यास"),action={go(Page.PRACTICE)})
            UI02WeakConcepts(s,dashboard,vm,go,wide)
            UI02SectionHeading(homeLabel(s.locale,"Recent Performance","हाल की तैयारी"),actionLabel=homeLabel(s.locale,"View All Results","सभी परिणाम देखें"),action={go(Page.HISTORY)})
            UI02RecentPerformance(s,dashboard,vm,go)
        }
    }
}

@Composable private fun UI02Greeting(s:NativeUiState,go:(Page)->Unit) {
    val name=s.me.string("name").trim().ifBlank { "Student" }.take(45)
    val time=remember { ZonedDateTime.now(ZoneId.of("Asia/Kolkata")).hour }
    val greeting=when(time){in 4..11->homeLabel(s.locale,"Good Morning","सुप्रभात"); in 12..16->homeLabel(s.locale,"Good Afternoon","नमस्कार");else->homeLabel(s.locale,"Good Evening","शुभ संध्या")}
    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(12.dp)) {
        Box(Modifier.size(53.dp).clip(CircleShape)
            .background(Brush.linearGradient(listOf(MaterialTheme.colorScheme.primaryContainer,
                MaterialTheme.colorScheme.surfaceVariant))),
            contentAlignment=Alignment.Center) {
            Text(name.firstOrNull()?.uppercaseChar()?.toString() ?: "S",fontSize=26.sp,fontWeight=FontWeight.Bold,color=homeBlue)
        }
        Box(Modifier.width(1.dp).height(45.dp).background(homeBorder))
        Column(Modifier.weight(1f)) {
            Text("$greeting, $name",fontSize=19.sp,fontWeight=FontWeight.ExtraBold,
                color=homeNavy,maxLines=2,overflow=TextOverflow.Ellipsis)
            Text(homeLabel(s.locale,"Let's continue your preparation","अपनी तैयारी जारी रखें"),fontSize=12.sp,color=homeMuted,maxLines=2)
        }
        Box(Modifier.size(46.dp).clip(RoundedCornerShape(16.dp))
            .background(MaterialTheme.colorScheme.primaryContainer).clickable(role=Role.Button,onClick={go(Page.NOTIFICATIONS)}),
            contentAlignment=Alignment.Center) {
            Icon(Icons.Default.Notifications,contentDescription="Notifications",tint=homeNavy,modifier=Modifier.size(26.dp))
        }
    }
}

@Composable private fun UI02ExamSelector(s:NativeUiState,vm:NativeViewModel) {
    var expanded by remember { mutableStateOf(false) }
    val selected=s.exams.firstOrNull { it.slug==s.examSlug }
    val title=selected?.localizedName(s.locale).orEmpty().ifBlank {s.examName.ifBlank {"Choose exam"} }
    Box {
        Surface(shape=RoundedCornerShape(24.dp),color=homePanel,border=androidx.compose.foundation.BorderStroke(1.dp,homeBorder),
            shadowElevation=3.dp,modifier=Modifier.widthIn(max=380.dp)) {
            Row(Modifier.clickable(role=Role.Button,onClick={expanded=true}).padding(end=12.dp),
                verticalAlignment=Alignment.CenterVertically) {
                Box(Modifier.size(46.dp).background(MaterialTheme.colorScheme.primaryContainer,CircleShape),contentAlignment=Alignment.Center) {
                    Icon(Icons.Default.TrackChanges,null,tint=homeBlue,modifier=Modifier.size(25.dp))
                }
                Spacer(Modifier.width(9.dp))
                Text(homeLabel(s.locale,"Target Exam:","लक्षित परीक्षा:"),fontSize=12.sp,color=homeMuted)
                Spacer(Modifier.width(5.dp))
                Text(title,Modifier.weight(1f,fill=false),fontWeight=FontWeight.Bold,color=homeBlue,
                    fontSize=13.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                Spacer(Modifier.width(7.dp))
                Icon(Icons.Default.KeyboardArrowDown,"Choose target exam",tint=homeBlue)
            }
        }
        DropdownMenu(expanded=expanded,onDismissRequest={expanded=false}) {
            if(s.exams.isEmpty()) DropdownMenuItem(text={Text("No published exams")},onClick={expanded=false})
            s.exams.forEach {exam->
                DropdownMenuItem(text={Text(exam.localizedName(s.locale).ifBlank{exam.slug})},
                    onClick={expanded=false;vm.chooseExam(exam)},
                    leadingIcon={if(exam.slug==s.examSlug)Icon(Icons.Default.Check,null,tint=homeBlue)})
            }
        }
    }
}

@Composable private fun UI02ContinueCard(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,tiny:Boolean) {
    val current=s.activeMocks.firstOrNull {it.long("id")>0}
    val attemptId=current?.long("id") ?: 0L
    Surface(shape=RoundedCornerShape(26.dp),color=MaterialTheme.colorScheme.surface,
        border=androidx.compose.foundation.BorderStroke(1.5.dp,homeBorder),shadowElevation=6.dp) {
        Box(Modifier.fillMaxWidth().background(Brush.horizontalGradient(listOf(
            MaterialTheme.colorScheme.surface,MaterialTheme.colorScheme.surfaceVariant)))) {
            Row(Modifier.fillMaxWidth().padding(start=18.dp,top=20.dp,bottom=18.dp,end=8.dp),
                verticalAlignment=Alignment.CenterVertically) {
                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(9.dp)) {
                    Text(homeLabel(s.locale,"Continue Practice","अभ्यास जारी रखें"),fontWeight=FontWeight.ExtraBold,color=homeNavy,
                        fontSize=if(tiny)23.sp else 26.sp,lineHeight=29.sp)
                    Text(if(attemptId>0)homeLabel(s.locale,"Pick up where you left off and keep your progress.","जहाँ छोड़ा था वहीं से तैयारी जारी रखें।")
                         else homeLabel(s.locale,"Smart practice and mock tests for ${s.examName.ifBlank{"your exam"}}.","${s.examName.ifBlank{"आपकी परीक्षा"}} के लिए स्मार्ट अभ्यास और मॉक टेस्ट।"),
                        color=homeMuted,fontSize=12.sp,lineHeight=16.sp,maxLines=3)
                    Row(verticalAlignment=Alignment.CenterVertically) {
                        UI02ActionButton(if(attemptId>0)homeLabel(s.locale,"Resume Practice","अभ्यास फिर शुरू करें") else homeLabel(s.locale,"Start Practice","अभ्यास शुरू करें"),
                            enabled=(!s.busy && (attemptId>0 || s.examSlug.isNotBlank())),modifier=Modifier.weight(1f,fill=false)) {
                            if(attemptId>0) vm.resume(SessionKind.MOCK,attemptId){go(Page.PLAYER)}
                            else go(Page.PRACTICE)
                        }
                    }
                    if(attemptId>0) Text("Active attempt #$attemptId",color=homeBlue,
                        style=MaterialTheme.typography.labelSmall)
                }
                Image(painterResource(R.drawable.dashboard_book),"VertexExam learning book",
                    modifier=Modifier.width(if(tiny)104.dp else 136.dp).height(154.dp),contentScale=ContentScale.Fit)
            }
        }
    }
}

@Composable private fun UI02LiveCard(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit) {
    val cached=dashboard.liveMocks ?: s.pagePayloads[Page.MOCKS] ?: s.pagePayloads[Page.CENTER]
    val live=cached?.list()?.firstOrNull { it.string("type")=="live" }
    val schedule=live?.optHuman("scheduled_at","starts_at","start_at")?.takeIf {it.isNotBlank()}
    val formatted=schedule?.let(::UI02SafeDate)
    UI02Tile {
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(12.dp)) {
            UI02IconBox(R.drawable.feature_live_test)
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(4.dp)) {
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(5.dp)) {
                    Text("Upcoming Live Test",color=homeNavy,fontWeight=FontWeight.Bold,fontSize=16.sp)
                    if(live!=null) UI02Chip("LIVE",Color(0xFFE76B10))
                }
                Text(live?.localizedName(s.locale)?.takeIf {it.isNotBlank()} ?: "Browse upcoming scheduled tests",
                    fontSize=12.sp,color=homeMuted,maxLines=2,overflow=TextOverflow.Ellipsis)
                if(formatted!=null) Text(formatted,fontSize=11.sp,color=homeNavy)
            }
        }
        Spacer(Modifier.height(9.dp))
        UI02OutlineButton("View Details  →",modifier=Modifier.fillMaxWidth()) {
            vm.chooseMockType("live");go(Page.MOCKS)
        }
    }
}

/** No made-up dates; unparseable server values are not displayed as a fake countdown. */
private fun UI02SafeDate(raw:String):String? = displayDateTime(raw).takeIf { it != raw || raw.isNotBlank() }

@Composable private fun UI02QuickActions(locale:String,go:(Page)->Unit,wide:Boolean) {
    val items=listOf(Triple(homeLabel(locale,"Mock Tests","मॉक टेस्ट"),R.drawable.feature_mock_test,Page.CENTER),
        Triple(homeLabel(locale,"Weakness Practice","कमजोरी का अभ्यास"),R.drawable.feature_weakness,Page.WEAKNESS),
        Triple(homeLabel(locale,"Results","परिणाम"),R.drawable.feature_analytics,Page.HISTORY),
        Triple(homeLabel(locale,"Revision","दोहराव"),R.drawable.feature_revision,Page.REVISION))
    val chunk=if(wide)4 else 2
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
    val points=(dashboard.analytics ?: s.pagePayloads[Page.ANALYTICS])?.array("progress")?.objects().orEmpty()
    val latest=points.lastOrNull()
    val accuracy=latest?.opt("accuracy_pct")?.takeIf {it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()?.takeIf{it in 0.0..100.0}
    val score=latest?.opt("score")?.takeIf {it!=JSONObject.NULL}?.toString()?.toDoubleOrNull()
    val metrics=listOf(homeLabel(s.locale,"Accuracy","सटीकता") to (accuracy?.let{"${"%.1f".format(Locale.US,it)}%"} ?: "—"),
        homeLabel(s.locale,"Tests Analyzed","विश्लेषित टेस्ट") to (if(points.isNotEmpty())points.size.toString() else "—"),
        homeLabel(s.locale,"Latest Mock Score","नवीनतम मॉक स्कोर") to (score?.let {"${"%.1f".format(Locale.US,it)}"} ?: "—"))
    val perRow=if(wide)3 else  if(s.examName.length>30)1 else 3
    Column(verticalArrangement=Arrangement.spacedBy(9.dp)) {
        metrics.chunked(perRow).forEach {group->
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                group.forEach {pair->
                    UI02Tile(Modifier.weight(1f).clickable(role=Role.Button,onClick={go(Page.ANALYTICS)}),padding=10.dp) {
                        Icon(when(pair.first){homeLabel(s.locale,"Accuracy","सटीकता")->Icons.Default.TrackChanges;homeLabel(s.locale,"Tests Analyzed","विश्लेषित टेस्ट")->Icons.Default.Layers;else->Icons.Default.EmojiEvents},
                            null,tint=homeBlue,modifier=Modifier.size(23.dp))
                        Text(pair.second,fontSize=if(perRow==1)21.sp else 16.sp,fontWeight=FontWeight.ExtraBold,
                            color=homeNavy,maxLines=1,overflow=TextOverflow.Ellipsis)
                        Text(pair.first,fontSize=10.sp,color=homeMuted,lineHeight=12.sp,maxLines=2)
                    }
                }
            }
        }
        if(points.isEmpty()) Text("Verified performance will appear after your test results are loaded.",
            color=homeMuted,fontSize=11.sp)
    }
}

@Composable private fun UI02WeakConcepts(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit,wide:Boolean) {
    val report=dashboard.weakness ?: s.pagePayloads[Page.WEAKNESS]
    val locked=report?.obj("data")?.optBoolean("upgrade_required",false)==true
    val concepts=if(report?.string("status")=="ready" && !locked)
        report.obj("data").array("profiles").objects().take(3) else emptyList()
    if(concepts.isEmpty()) {
        UI02Tile {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                Icon(Icons.Default.Psychology,null,tint=homeBlue,modifier=Modifier.size(28.dp))
                Text(if(locked)"Weakness details require Premium access."
                    else "Open Weakness Analysis to see verified weak topics.",
                    Modifier.weight(1f),color=homeMuted,fontSize=12.sp)
                TextButton(onClick={go(Page.WEAKNESS)}) {Text("View",color=homeBlue)}
            }
        }
    } else {
        Column(verticalArrangement=Arrangement.spacedBy(9.dp)) {
            concepts.chunked(if(wide)3 else 1).forEach {items ->
                Row(horizontalArrangement=Arrangement.spacedBy(9.dp)) {
                    items.forEach { concept ->
                        UI02Tile(Modifier.weight(1f),padding=13.dp) {
                            Text(concept.localizedName(s.locale).ifBlank{"Concept"},
                                fontWeight=FontWeight.Bold,color=homeNavy,fontSize=12.sp,maxLines=2)
                            val severity=concept.string("severity")
                            if(severity.isNotBlank()) UI02Chip(homeSeverityLabel(severity,s.locale),
                                if(severity=="critical" || severity=="high")Color(0xFFE75C3E) else Color(0xFFE58A04))
                            UI02OutlineButton("Practice  →") {vm.preparePractice(if(concept.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",concept.long("id").takeIf{it>0}?:concept.long("concept_id"));go(Page.PRACTICE)}
                        }
                    }
                }
            }
        }
    }
}

@Composable private fun UI02RecentPerformance(s:NativeUiState,dashboard:UI02HomeSnapshot,vm:NativeViewModel,go:(Page)->Unit) {
    val attempts=dashboard.attempts?.list().orEmpty().ifEmpty{s.historyRows}
    val last=attempts.firstOrNull {it.long("id")>0} ?: attempts.firstOrNull {it.long("attempt_id")>0}
    UI02Tile {
        if(last==null) {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                UI02IconBox(R.drawable.feature_analytics)
                Text("Your recent mock results will appear here after loading Test History.",
                    Modifier.weight(1f),fontSize=12.sp,color=homeMuted)
                TextButton(onClick={go(Page.HISTORY)}) {Text("History",color=homeBlue)}
            }
        } else {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                UI02IconBox(R.drawable.feature_analytics)
                Column(Modifier.weight(1f)) {
                    Text(mockAttemptTitle(last,s.locale,"Mock Test"),
                        fontWeight=FontWeight.Bold,fontSize=12.sp,color=homeNavy,maxLines=2)
                    Text(displayDateTime(last.optHuman("submitted_at","created_at")),
                        fontSize=11.sp,color=homeMuted)
                }
                UI02ActionButton("View Result") {
                    val id=last.long("id").takeIf{it>0} ?: last.long("attempt_id")
                    if(id>0) vm.openFinishedAttempt(id) {go(Page.RESULT)} else go(Page.HISTORY)
                }
            }
        }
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
        Text(text,Modifier.padding(horizontal=9.dp,vertical=4.dp),fontSize=10.sp,
            fontWeight=FontWeight.SemiBold,color=color,maxLines=1)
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
