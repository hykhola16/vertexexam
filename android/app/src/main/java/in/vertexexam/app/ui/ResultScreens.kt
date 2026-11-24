package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.designsystem.*
import androidx.compose.foundation.Image
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.navigation.NavHostController
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import android.os.SystemClock
import java.time.Instant
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import org.json.JSONArray
import org.json.JSONObject

private fun resultLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun mockResultTitle(record:JSONObject,locale:String,fallback:String="Mock Test"):String {
    val name=record.localizedName(locale).ifBlank{fallback}
    val number=record.optInt("mock_attempt_number",record.optInt("attempt_number",1))
    return if(number>1) "$name - #$number" else name
}
private fun resultModeLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "smart_mixed","smart_practice","practice"->resultLabel(locale,"Smart Practice","स्मार्ट अभ्यास")
    "recovery"->resultLabel(locale,"Recovery Verification","रिकवरी सत्यापन")
    "revision"->resultLabel(locale,"Revision","दोहराव")
    "mock"->resultLabel(locale,"Mock Test","मॉक टेस्ट")
    else->resultLabel(locale,"Practice","अभ्यास")
}
private fun resultRecoveryLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "verified","passed"->resultLabel(locale,"Verified","सत्यापित")
    "failed","needs_practice"->resultLabel(locale,"Keep Practicing","अभ्यास जारी रखें")
    else->resultLabel(locale,"In review","समीक्षा में")
}

@Composable internal fun ResultScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val summary=s.payload.obj("summary").takeIf{it.length()>0} ?: s.payload
    val released=summary.length()>0 && summary.string("status")!="result_pending_release"
    if(s.sessionKind==SessionKind.MOCK){
        MockResultDashboard(s,vm,go,presentation,summary,released)
        return
    }
    ScrollPage {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("score") {
                if(!released)EmptyState("Result अभी जारी नहीं हुआ है",{vm.load(Page.RESULT)})
                else Panel("Score") {
                    if(s.sessionKind==SessionKind.RECOVERY){
                        val grade=summary.obj("score")
                        Badge(if(grade.optBoolean("passed"))"Recovery Verified" else "Keep Practicing",
                            if(grade.optBoolean("passed"))green else orange)
                        Text("${resultLabel(s.locale,"Recovery status","रिकवरी स्थिति")}: ${resultRecoveryLabel(summary.string("recovery_status"),s.locale)}",color=textInk)
                    } else if(s.sessionKind==SessionKind.PRACTICE){
                        Text("${resultLabel(s.locale,"Practice session","अभ्यास सत्र")} • ${resultModeLabel(summary.string("mode"),s.locale)}",color=brightBlue,
                            fontWeight=FontWeight.Bold)
                        if(summary.has("accuracy_bps") && !summary.isNull("accuracy_bps"))
                            Badge("Accuracy: ${summary.optInt("accuracy_bps")/100}%",green)
                    }
                    if(summary.has("accuracy_pct"))Badge("Accuracy ${summary.opt("accuracy_pct")}%",green)
                    val countSource=if(s.sessionKind==SessionKind.RECOVERY)summary.obj("score")
                        else if(s.sessionKind==SessionKind.PRACTICE)summary.obj("counts") else summary
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        ValueCard("Correct",countSource.opt("correct")?.toString() ?: "—",green,Modifier.weight(1f))
                        ValueCard("Wrong",countSource.opt("wrong")?.toString() ?: "—",red,Modifier.weight(1f))
                        ValueCard("Explicit Skip",countSource.opt("explicit_skip")?.toString() ?: "—",purple,Modifier.weight(1f))
                    }
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        ValueCard("Visited Blank",countSource.opt("visited_blank")?.toString() ?: "—",orange,Modifier.weight(1f))
                        ValueCard("Not Visited",countSource.opt("not_visited")?.toString() ?: "—",inkMuted,Modifier.weight(1f))
                    }
                }
            },
            NativeFunctionalSlot("chart") {
                if(released && s.sessionKind==SessionKind.MOCK)Panel("Verified Score") {
                    VerifiedScoreRing(summary.opt("score")?.toString() ?: "",
                        summary.opt("maximum_score")?.toString() ?: "")
                }
            },
            NativeFunctionalSlot("analysis") {
                if(released)s.payload.obj("breakdown").let{breakdown ->
                    if(breakdown.length()>0)Panel("Performance Breakdown") {
                        listOf("subjects","topics","difficulty").forEach{key ->
                            if(breakdown.array(key).length()>0)
                                Text("${key.replaceFirstChar{it.uppercase()}}: ${breakdown.array(key).length()} sections",color=textInk)
                        }
                    }
                }
            },
            NativeFunctionalSlot("actions") {
                Primary("Answer Review"){go(Page.REVIEW)}
                if(s.sessionKind==SessionKind.MOCK)Outline("Published Leaderboard"){go(Page.LEADERBOARD)}
                Outline("Test History"){go(Page.HISTORY)}
            }
        ))
    }
}

private val resultNavy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val resultBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val resultGreen=Color(0xFF19A85B)
private val resultRed=Color(0xFFE6424E)
private val resultAmber=Color(0xFFE8A11D)
private val resultMuted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val resultEdge:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant

/**
 * Mock-only result dashboard. Every number shown here comes from the released result payload.
 * The shared app header is intentionally owned by UI02Chrome/NativeScreens and is not duplicated.
 */
@Composable private fun MockResultDashboard(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?,summary:JSONObject,released:Boolean){
    val breakdown=s.payload.obj("breakdown")
    val subjects=breakdown.array("subjects").objects()
    val topics=breakdown.array("topics").objects()
    ScrollPage {
        if(!released){
            EmptyState("Result is not published yet."){vm.load(Page.RESULT)}
            return@ScrollPage
        }
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("score") {
                MockResultOverview(summary,s.payload,s.locale){go(Page.LEADERBOARD)}
            },
            NativeFunctionalSlot("chart") {
                MockResultCounts(summary)
            },
            NativeFunctionalSlot("analysis") {
                SubjectPerformanceCard(subjects,s.locale)
                ResultFocusAndInsights(summary,subjects,topics,s.locale)
                RecommendedResultActions(summary,s,vm,go)
            },
            NativeFunctionalSlot("actions") {
                MockResultButtons(summary,s,vm,go)
            }
        ))
    }
}

@Composable private fun ResultSurface(modifier:Modifier=Modifier,
    content:@Composable ColumnScope.()->Unit){
    Surface(modifier=modifier.fillMaxWidth(),shape=RoundedCornerShape(20.dp),color=MaterialTheme.colorScheme.surface,
        border=BorderStroke(1.dp,resultEdge),shadowElevation=2.dp){
        Column(Modifier.padding(14.dp),verticalArrangement=Arrangement.spacedBy(12.dp),content=content)
    }
}

@Composable private fun MockResultOverview(summary:JSONObject,payload:JSONObject,locale:String,onLeaderboard:()->Unit){
    val accuracy=summary.optDouble("accuracy_pct",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
    val message=when{
        accuracy==null->resultLabel(locale,"Your verified result is ready","आपका सत्यापित परिणाम तैयार है")
        accuracy>=80f->resultLabel(locale,"Excellent control across this mock","इस मॉक पर बहुत अच्छा नियंत्रण")
        accuracy>=60f->resultLabel(locale,"Good control with a few weak spots","अच्छी तैयारी, कुछ कमजोर विषयों पर ध्यान दें")
        accuracy>=40f->resultLabel(locale,"A solid start — focus on weak areas","अच्छी शुरुआत — कमजोर विषयों का अभ्यास करें")
        else->resultLabel(locale,"Build the fundamentals and practise weak areas","बुनियादी विषयों को मजबूत करें और अभ्यास करें")
    }
    val rank=payload.opt("your_rank")?.takeUnless{it==JSONObject.NULL}?.toString()
        ?:summary.opt("your_rank")?.takeUnless{it==JSONObject.NULL}?.toString()
    val percentile=payload.opt("your_percentile_pct")?.takeUnless{it==JSONObject.NULL}?.toString()
        ?:summary.opt("your_percentile_pct")?.takeUnless{it==JSONObject.NULL}?.toString()
    Surface(Modifier.fillMaxWidth(),shape=RoundedCornerShape(22.dp),color=Color.Transparent,
        border=BorderStroke(1.dp,MaterialTheme.colorScheme.outlineVariant),shadowElevation=2.dp){
        Column(Modifier.background(Brush.horizontalGradient(listOf(
            MaterialTheme.colorScheme.surfaceVariant,MaterialTheme.colorScheme.primaryContainer)))
            .padding(16.dp),verticalArrangement=Arrangement.spacedBy(14.dp)){
            BoxWithConstraints(Modifier.fillMaxWidth()){
                if(maxWidth<340.dp){
                    Column(Modifier.fillMaxWidth(),horizontalAlignment=Alignment.CenterHorizontally,
                        verticalArrangement=Arrangement.spacedBy(12.dp)){
                        ResultAccuracyRing(accuracy)
                        ResultHeadline(message,summary,Modifier.fillMaxWidth())
                    }
                }else{
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                        horizontalArrangement=Arrangement.spacedBy(16.dp)){
                        ResultAccuracyRing(accuracy)
                        ResultHeadline(message,summary,Modifier.weight(1f))
                    }
                }
            }
            HorizontalDivider(color=MaterialTheme.colorScheme.outlineVariant.copy(alpha=.75f))
            Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(10.dp)){
                ResultPublishedMetric("Rank",rank?.let{"#$it"} ?: "Not published",
                    Icons.Default.Leaderboard,Modifier.weight(1f))
                ResultPublishedMetric("Percentile",percentile?.let{"$it%"} ?: "Not published",
                    Icons.Default.PieChart,Modifier.weight(1f))
            }
            TextButton(onClick=onLeaderboard,modifier=Modifier.align(Alignment.End)){
                Text("View published leaderboard",color=resultBlue,fontWeight=FontWeight.Bold,fontSize=12.sp)
                Spacer(Modifier.width(4.dp));Icon(Icons.Default.ChevronRight,null,tint=resultBlue,
                    modifier=Modifier.size(18.dp))
            }
        }
    }
}

@Composable private fun ResultAccuracyRing(accuracy:Float?){
    val ringTrack=MaterialTheme.colorScheme.outlineVariant.copy(alpha=.75f)
    Box(Modifier.size(112.dp),contentAlignment=Alignment.Center){
        Canvas(Modifier.fillMaxSize()){
            drawArc(ringTrack,-90f,360f,false,
                style=Stroke(11.dp.toPx(),cap=StrokeCap.Round))
            if(accuracy!=null)drawArc(if(accuracy>=60f)resultGreen else resultRed,-90f,
                360f*accuracy.coerceIn(0f,100f)/100f,false,
                style=Stroke(11.dp.toPx(),cap=StrokeCap.Round))
        }
        Column(horizontalAlignment=Alignment.CenterHorizontally){
            Text(accuracy?.let{"${it.toInt()}%"} ?: "—",color=resultNavy,fontSize=27.sp,
                fontWeight=FontWeight.ExtraBold)
            Text("Accuracy",color=resultMuted,fontSize=11.sp)
        }
    }
}

@Composable private fun ResultHeadline(message:String,summary:JSONObject,modifier:Modifier=Modifier){
    Column(modifier,verticalArrangement=Arrangement.spacedBy(6.dp)){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.WarningAmber,null,tint=resultAmber,modifier=Modifier.size(21.dp))
            Text(message,color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,lineHeight=19.sp)
        }
        Text("Keep practising the areas that need attention.",color=resultMuted,fontSize=11.sp)
        Text("${summary.opt("score") ?: "—"} / ${summary.opt("maximum_score") ?: "—"}",
            color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=24.sp)
        Text("Verified score",color=resultMuted,fontSize=11.sp)
    }
}

@Composable private fun ResultPublishedMetric(label:String,value:String,icon:androidx.compose.ui.graphics.vector.ImageVector,
    modifier:Modifier=Modifier){
    Row(modifier,verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
        Surface(shape=CircleShape,color=resultBlue.copy(alpha=.10f)){
            Icon(icon,null,tint=resultBlue,modifier=Modifier.padding(7.dp).size(18.dp))
        }
        Column{
            Text(label,color=resultMuted,fontSize=10.sp)
            Text(value,color=resultNavy,fontWeight=FontWeight.Bold,fontSize=12.sp,maxLines=1,
                overflow=TextOverflow.Ellipsis)
        }
    }
}

@Composable private fun MockResultCounts(summary:JSONObject){
    val attempted=summary.optInt("attempted",summary.optInt("correct")+summary.optInt("wrong"))
    val correct=summary.optInt("correct")
    val wrong=summary.optInt("wrong")
    val skipped=summary.optInt("explicit_skip")
    val blank=summary.optInt("visited_blank")
    val untouched=summary.optInt("not_visited")
    val unattempted=skipped+blank+untouched
    ResultSurface{
        Row(Modifier.fillMaxWidth()){
            ResultCountCell("Attempted",attempted,Icons.Default.Assignment,resultBlue,Modifier.weight(1f))
            ResultCountCell("Correct",correct,Icons.Default.CheckCircle,resultGreen,Modifier.weight(1f))
            ResultCountCell("Incorrect",wrong,Icons.Default.Cancel,resultRed,Modifier.weight(1f))
            ResultCountCell("Unattempted",unattempted,Icons.Default.RemoveCircle,resultMuted,Modifier.weight(1f))
        }
        Text("Unattempted details: $skipped explicit skip • $blank visited blank • $untouched not visited",
            color=resultMuted,fontSize=10.sp,lineHeight=14.sp)
    }
}

@Composable private fun ResultCountCell(label:String,value:Int,icon:androidx.compose.ui.graphics.vector.ImageVector,
    tint:Color,modifier:Modifier=Modifier){
    Column(modifier.padding(horizontal=3.dp),horizontalAlignment=Alignment.CenterHorizontally,
        verticalArrangement=Arrangement.spacedBy(4.dp)){
        Surface(shape=CircleShape,color=tint.copy(alpha=.11f)){
            Icon(icon,null,tint=tint,modifier=Modifier.padding(7.dp).size(18.dp))
        }
        Text(value.toString(),color=tint,fontSize=21.sp,fontWeight=FontWeight.ExtraBold)
        Text(label,color=resultMuted,fontSize=9.sp,textAlign=TextAlign.Center,maxLines=2,lineHeight=11.sp)
    }
}

@Composable private fun SubjectPerformanceCard(subjects:List<JSONObject>,locale:String){
    ResultSurface{
        Row(verticalAlignment=Alignment.CenterVertically){
            Text("Subject Performance",color=resultNavy,fontSize=16.sp,fontWeight=FontWeight.ExtraBold,
                modifier=Modifier.weight(1f))
            Text("${subjects.size} subjects",color=resultBlue,fontSize=11.sp,fontWeight=FontWeight.Bold)
        }
        if(subjects.isEmpty())Text("Subject-wise performance is not available for this result.",
            color=resultMuted,fontSize=12.sp)
        subjects.forEachIndexed{index,row->SubjectPerformanceRow(row,locale,index)}
    }
}

@Composable private fun SubjectPerformanceRow(row:JSONObject,locale:String,index:Int){
    val total=row.optInt("questions")
    val correct=row.optInt("correct")
    val wrong=row.optInt("wrong")
    val remaining=(row.optInt("explicit_skip")+row.optInt("visited_blank")+row.optInt("not_visited"))
        .coerceAtLeast((total-correct-wrong).coerceAtLeast(0))
    val attempted=correct+wrong
    val accuracy=if(attempted>0)correct*100f/attempted else null
    val subjectName=row.localizedName(locale).ifBlank{"Subject ${index+1}"}
    Column(verticalArrangement=Arrangement.spacedBy(6.dp)){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
            Surface(shape=CircleShape,color=resultBlue.copy(alpha=.08f)){
                Icon(listOf(Icons.Default.MenuBook,Icons.Default.Public,Icons.Default.Science,
                    Icons.Default.Calculate,Icons.Default.Psychology)[index%5],null,tint=resultBlue,
                    modifier=Modifier.padding(7.dp).size(17.dp))
            }
            Text(subjectName,color=resultNavy,fontWeight=FontWeight.Bold,fontSize=12.sp,
                maxLines=1,overflow=TextOverflow.Ellipsis,modifier=Modifier.weight(1f))
            Text("$correct correct • $wrong wrong • $remaining left",color=resultMuted,fontSize=9.sp,
                maxLines=1,overflow=TextOverflow.Ellipsis)
            Text(accuracy?.let{"${it.toInt()}%"} ?: "—",color=when{
                accuracy==null->resultMuted;accuracy>=60f->resultGreen;else->resultRed},
                fontWeight=FontWeight.ExtraBold,fontSize=11.sp)
        }
        ResultSegmentedBar(correct,wrong,remaining,total)
    }
}

@Composable private fun ResultSegmentedBar(correct:Int,wrong:Int,remaining:Int,total:Int){
    val safeTotal=total.coerceAtLeast(correct+wrong+remaining).coerceAtLeast(1)
    Row(Modifier.fillMaxWidth().height(6.dp).clip(RoundedCornerShape(8.dp))){
        if(correct>0)Spacer(Modifier.weight(correct.toFloat()).fillMaxHeight().background(resultGreen))
        if(wrong>0)Spacer(Modifier.weight(wrong.toFloat()).fillMaxHeight().background(resultRed))
        if(remaining>0)Spacer(Modifier.weight(remaining.toFloat()).fillMaxHeight().background(MaterialTheme.colorScheme.outlineVariant))
        val missing=(safeTotal-correct-wrong-remaining).coerceAtLeast(0)
        if(missing>0)Spacer(Modifier.weight(missing.toFloat()).fillMaxHeight().background(MaterialTheme.colorScheme.outlineVariant))
    }
}

@Composable private fun ResultFocusAndInsights(summary:JSONObject,subjects:List<JSONObject>,topics:List<JSONObject>,locale:String){
    val focus=topics.filter{it.optInt("correct")+it.optInt("wrong")>0}
        .sortedWith(compareBy<JSONObject>{row->
            val attempted=row.optInt("correct")+row.optInt("wrong")
            if(attempted==0)101f else row.optInt("correct")*100f/attempted
        }.thenByDescending{it.optInt("wrong")}).take(3)
    BoxWithConstraints(Modifier.fillMaxWidth()){
        if(maxWidth>=620.dp){
            Row(horizontalArrangement=Arrangement.spacedBy(12.dp)){
                FocusTopicsCard(focus,locale,Modifier.weight(1f))
                ResultInsightsCard(summary,subjects,locale,Modifier.weight(1f))
            }
        }else{
            Column(verticalArrangement=Arrangement.spacedBy(12.dp)){
                FocusTopicsCard(focus,locale)
                ResultInsightsCard(summary,subjects,locale)
            }
        }
    }
}

@Composable private fun FocusTopicsCard(topics:List<JSONObject>,locale:String,modifier:Modifier=Modifier){
    ResultSurface(modifier){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.WarningAmber,null,tint=resultRed,modifier=Modifier.size(20.dp))
            Text("Focus Topics",color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        }
        if(topics.isEmpty())Text("No attempted topic evidence is available for this result.",
            color=resultMuted,fontSize=11.sp)
        topics.forEach{topic->
            val correct=topic.optInt("correct");val wrong=topic.optInt("wrong")
            Surface(shape=RoundedCornerShape(13.dp),color=resultRed.copy(alpha=.055f)){
                Row(Modifier.fillMaxWidth().padding(10.dp),verticalAlignment=Alignment.CenterVertically){
                    Column(Modifier.weight(1f)){
                        Text(topic.localizedName(locale).ifBlank{"Topic"},color=resultNavy,
                            fontWeight=FontWeight.Bold,fontSize=11.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                        Text("$correct correct • $wrong wrong in this mock",color=resultMuted,fontSize=9.sp)
                    }
                    Icon(Icons.Default.Close,null,tint=resultRed,modifier=Modifier.size(15.dp))
                }
            }
        }
        Text("Based only on this mock's verified topic breakdown.",color=resultMuted,fontSize=9.sp)
    }
}

@Composable private fun ResultInsightsCard(summary:JSONObject,subjects:List<JSONObject>,locale:String,
    modifier:Modifier=Modifier){
    val correct=summary.optInt("correct");val wrong=summary.optInt("wrong")
    val unattempted=summary.optInt("explicit_skip")+summary.optInt("visited_blank")+summary.optInt("not_visited")
    val weakest=subjects.filter{it.optInt("correct")+it.optInt("wrong")>0}.minByOrNull{
        val attempts=it.optInt("correct")+it.optInt("wrong")
        it.optInt("correct")*100f/attempts
    }
    val insights=buildList{
        add(if(correct>=wrong)"You got more attempted questions correct than wrong."
            else "$wrong attempted questions were incorrect; review their solutions.")
        if(unattempted>0)add("$unattempted questions were unattempted in this mock.")
        weakest?.let{add("Lowest attempted accuracy: ${it.localizedName(locale).ifBlank{"one subject"}}.")}
    }.take(3)
    ResultSurface(modifier){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.AutoAwesome,null,tint=purple,modifier=Modifier.size(20.dp))
            Text("Smart Insights",color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,
                modifier=Modifier.weight(1f))
            Badge("Result-based",purple)
        }
        insights.forEachIndexed{index,text->
            Surface(shape=RoundedCornerShape(13.dp),color=MaterialTheme.colorScheme.surfaceVariant){
                Row(Modifier.fillMaxWidth().padding(10.dp),horizontalArrangement=Arrangement.spacedBy(9.dp),
                    verticalAlignment=Alignment.CenterVertically){
                    Icon(listOf(Icons.Default.TipsAndUpdates,Icons.Default.Schedule,Icons.Default.Bolt)[index%3],
                        null,tint=resultAmber,modifier=Modifier.size(18.dp))
                    Text(text,color=resultNavy,fontSize=10.sp,lineHeight=14.sp)
                }
            }
        }
    }
}

@Composable private fun RecommendedResultActions(summary:JSONObject,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val mockId=summary.long("mock_test_id")
    val retryEnabled=mockId>0 && s.examSlug.isNotBlank() && summary.long("exam_id")==s.examId
    ResultSurface{
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.TrackChanges,null,tint=resultBlue,modifier=Modifier.size(20.dp))
            Text("Recommended Next Actions",color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        }
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
            ResultActionTile("Weak Areas","Practice",Icons.Default.AssignmentTurnedIn,resultBlue,
                Modifier.weight(1f)){go(Page.PRACTICE)}
            ResultActionTile("Review","Solutions",Icons.Default.FactCheck,resultGreen,
                Modifier.weight(1f)){go(Page.REVIEW)}
            ResultActionTile("Retry","Mock",Icons.Default.Replay,resultAmber,Modifier.weight(1f),retryEnabled){
                vm.retryMock(mockId){go(Page.PLAYER)}
            }
        }
        if(!retryEnabled)Text("Retry is available when this result belongs to the currently selected exam.",
            color=resultMuted,fontSize=9.sp)
    }
}

@Composable private fun ResultActionTile(title:String,subtitle:String,icon:androidx.compose.ui.graphics.vector.ImageVector,
    tint:Color,modifier:Modifier=Modifier,enabled:Boolean=true,onClick:()->Unit){
    Surface(modifier=modifier,shape=RoundedCornerShape(14.dp),color=tint.copy(alpha=.06f),
        border=BorderStroke(1.dp,tint.copy(alpha=.16f))){
        Column(Modifier.clickable(enabled=enabled,onClick=onClick).padding(horizontal=8.dp,vertical=11.dp),
            horizontalAlignment=Alignment.CenterHorizontally,verticalArrangement=Arrangement.spacedBy(4.dp)){
            Icon(icon,null,tint=if(enabled)tint else resultMuted,modifier=Modifier.size(21.dp))
            Text(title,color=if(enabled)resultNavy else resultMuted,fontSize=10.sp,fontWeight=FontWeight.Bold,
                textAlign=TextAlign.Center,maxLines=1)
            Text(subtitle,color=resultMuted,fontSize=9.sp,textAlign=TextAlign.Center,maxLines=1)
        }
    }
}

@Composable private fun MockResultButtons(summary:JSONObject,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val mockId=summary.long("mock_test_id")
    val retryEnabled=mockId>0 && s.examSlug.isNotBlank() && summary.long("exam_id")==s.examId
    Primary("Practice Weak Areas"){go(Page.PRACTICE)}
    Row(horizontalArrangement=Arrangement.spacedBy(9.dp)){
        Box(Modifier.weight(1f)){Outline("View Solutions"){go(Page.REVIEW)}}
        Box(Modifier.weight(1f)){Outline("Retry Mock",retryEnabled){vm.retryMock(mockId){go(Page.PLAYER)}}}
    }
    Outline("Go to Tests"){go(Page.CENTER)}
}
@Composable internal fun ReviewScreen(s:NativeUiState,vm:NativeViewModel){
    val review=s.review
    val item=review.obj("question").takeIf{it.length()>0}
        ?: review.array("questions").optJSONObject(0)
        ?: review
    ScrollPage {
        Hero("Answer Review","Question ${s.reviewPosition} • Result release policy applies")
        if(item.length()==0)EmptyState("Answer Review इस समय उपलब्ध नहीं है",{vm.reviewAt(s.reviewPosition)})
        else Panel("Question ${s.reviewPosition}") {
            Text(item.optHuman("stem_hi","stem_en").ifBlank{"Review details"},color=textInk)
            item.array("media").objects().forEach {media->
                PrivateQuestionMedia(s.reviewImages[media.long("media_asset_id")],
                    media.optHuman("alt_hi","alt_en").ifBlank{"Question diagram"})
            }
            item.array("options").objects().forEach {o->
                val isDecline=o.string("role")=="decline_to_attempt"
                Text("${o.string("label")}. ${if(isDecline)"प्रश्न नहीं करना चाहता" else o.optHuman("text_hi","text_en")}",
                    color=if(isDecline)orange else inkMuted)
                PrivateQuestionMedia(s.reviewImages[o.long("media_asset_id")],"Option ${o.string("label")} diagram")
            }
            listOf("selected_label" to "Your Answer","correct_label" to "Correct Answer",
                "classification" to "Result","explanation_hi" to "Explanation",
                "explanation_en" to "Explanation").forEach{(k,label)->
                item.string(k).ifBlank{review.string(k)}.takeIf{it.isNotBlank()}?.let{Text("$label: $it",color=textInk)}
            }
        }
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
            Box(Modifier.weight(1f)){Outline("Previous",s.reviewPosition>1){vm.reviewAt(s.reviewPosition-1)}}
            val maxCount=if(s.session.array("palette").length()>0)s.session.array("palette").length()
                else s.payload.obj("summary").optInt("total_questions",0)
            Box(Modifier.weight(1f)){Outline("Next",maxCount==0 || s.reviewPosition<maxCount){vm.reviewAt(s.reviewPosition+1)}}
        }
    }
}

@Composable internal fun LeaderboardScreen(s:NativeUiState,vm:NativeViewModel,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val data=s.payload;val entries=s.leaderboardRows
    ScrollPage {
        Hero("Live Test Leaderboard","Rankings केवल server द्वारा publish होने के बाद",R.drawable.feature_live_test)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("rank") {
                if(entries.isEmpty())EmptyState("Leaderboard अभी publish नहीं हुआ है, या आप eligible participant नहीं हैं",{vm.load(Page.LEADERBOARD)})
                else Panel("Your Rank") {
                    data.opt("your_rank")?.takeIf{it!=JSONObject.NULL}?.let{Badge("#${it}",brightBlue)}
                    if(data.has("your_percentile_pct"))Text("Percentile: ${data.opt("your_percentile_pct")}",color=inkMuted)
                }
            },
            NativeFunctionalSlot("leaders") {
                if(entries.isNotEmpty())Panel("Rankings") {
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        entries.take(3).forEach {person ->
                            Box(Modifier.weight(1f)) {ValueCard("Rank #${person.optInt("rank")}",
                                person.string("student_label"),if(person.optBoolean("is_you"))green else brightBlue)}
                        }
                    }
                    entries.forEach {person ->
                        Row(Modifier.fillMaxWidth().padding(vertical=6.dp),verticalAlignment=Alignment.CenterVertically) {
                            Badge("#${person.optInt("rank")}",if(person.optBoolean("is_you"))green else orange)
                            Spacer(Modifier.width(10.dp))
                            Text(person.string("student_label"),Modifier.weight(1f),color=textInk)
                            Text(person.opt("score")?.toString() ?: "—",fontWeight=FontWeight.Bold,color=brightBlue)
                        }
                        HorizontalDivider(color=fadeBlue)
                    }
                }
            },
            NativeFunctionalSlot("filters") {
                if(s.nextLeaderboardPage!=null)Primary("More rankings",!s.busy){vm.loadMoreLeaderboard()}
            }
        ))
    }
}
@Composable internal fun HistoryScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val rows=s.historyRows
    var type by remember {mutableStateOf("all")}
    val filtered=if(type=="all")rows else rows.filter{it.string("status")==type}
    ScrollPage {
        Hero("Test History","अपने पिछले attempts और results देखें",R.drawable.feature_analytics)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("filters") {
                Outline("View Server Results"){vm.loadResults()}
                Row(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                    listOf("all","active","submitted").forEach{value ->
                        FilterChip(selected=type==value,onClick={type=value},label={Text(value)})
                    }
                }
                if(s.showResultHistory)Panel("Official published results") {
                    if(s.resultRows.isEmpty())Text("कोई released result उपलब्ध नहीं है",color=inkMuted)
                    s.resultRows.forEach{row ->
                        Text("${mockResultTitle(row,s.locale)} • ${row.opt("score")?.toString() ?: row.string("status")}",color=textInk)
                    }
                }
            },
            NativeFunctionalSlot("empty_state") {
                if(filtered.isEmpty())EmptyState("इस Filter में कोई Test Attempt नहीं है",{vm.load(Page.HISTORY)})
            },
            NativeFunctionalSlot("attempts") {
                filtered.forEach{item ->
                    val attempt=item.long("attempt_id").takeIf{it>0} ?: item.long("id")
                    val status=item.string("status")
                    Panel(mockResultTitle(item,s.locale)) {
                        Badge(status.ifBlank{"Recorded"},if(status=="active")orange else green)
                        item.opt("score")?.takeIf{it!=JSONObject.NULL}?.let{Text("Score: $it",color=brightBlue)}
                        item.string("started_at").takeIf{it.isNotBlank()}?.let{Text("Started: ${displayDateTime(it)}",color=inkMuted)}
                        Primary(if(status=="active")"Resume Test" else "View Result",!s.busy && attempt>0) {
                            if(status=="active")vm.resume(SessionKind.MOCK,attempt){go(Page.PLAYER)}
                            else vm.openFinishedAttempt(attempt){go(Page.RESULT)}
                        }
                    }
                }
                if(s.nextHistoryPage!=null)Primary("Load more attempts",!s.busy){vm.loadMoreHistory()}
            }
        ))
    }
}
