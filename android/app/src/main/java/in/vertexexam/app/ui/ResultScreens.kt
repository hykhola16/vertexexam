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
import androidx.compose.material.icons.automirrored.filled.*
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
    "smart_mixed","smart_practice","practice"->resultLabel(locale,L("Smart Practice"),"स्मार्ट अभ्यास")
    "recovery"->resultLabel(locale,"Recovery Verification","रिकवरी सत्यापन")
    "revision"->resultLabel(locale,L("Revision"),"दोहराव")
    "mock"->resultLabel(locale,L("Mock Test"),"मॉक टेस्ट")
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
                else Panel(L("Score")) {
                    if(s.sessionKind==SessionKind.RECOVERY){
                        val grade=summary.obj("score")
                        Badge(if(grade.optBoolean("passed"))"Recovery Verified" else "Keep Practicing",
                            if(grade.optBoolean("passed"))green else orange)
                        Text("${resultLabel(s.locale,"Recovery status","रिकवरी स्थिति")}: ${resultRecoveryLabel(summary.string("recovery_status"),s.locale)}",color=textInk)
                    } else if(s.sessionKind==SessionKind.PRACTICE){
                        Text("${resultLabel(s.locale,L("Practice session"),"अभ्यास सत्र")} • ${resultModeLabel(summary.string("mode"),s.locale)}",color=brightBlue,
                            fontWeight=FontWeight.Bold)
                        if(summary.has("accuracy_bps") && !summary.isNull("accuracy_bps"))
                            Badge("Accuracy: ${summary.optInt("accuracy_bps")/100}%",green)
                    }
                    if(summary.has("accuracy_pct"))Badge("Accuracy ${summary.opt("accuracy_pct")}%",green)
                    val countSource=if(s.sessionKind==SessionKind.RECOVERY)summary.obj("score")
                        else if(s.sessionKind==SessionKind.PRACTICE)summary.obj("counts") else summary
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        ValueCard(L("Correct"),countSource.opt("correct")?.toString() ?: "—",green,Modifier.weight(1f))
                        ValueCard(L("Wrong"),countSource.opt("wrong")?.toString() ?: "—",red,Modifier.weight(1f))
                        ValueCard(L("Explicit Skip"),countSource.opt("explicit_skip")?.toString() ?: "—",purple,Modifier.weight(1f))
                    }
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        ValueCard(L("Visited Blank"),countSource.opt("visited_blank")?.toString() ?: "—",orange,Modifier.weight(1f))
                        ValueCard(L("Not Visited"),countSource.opt("not_visited")?.toString() ?: "—",inkMuted,Modifier.weight(1f))
                    }
                }
            },
            NativeFunctionalSlot("chart") {
                if(released && s.sessionKind==SessionKind.MOCK)Panel(L("Verified Score")) {
                    VerifiedScoreRing(summary.opt("score")?.toString() ?: "",
                        summary.opt("maximum_score")?.toString() ?: "")
                }
            },
            NativeFunctionalSlot("analysis") {
                if(released)s.payload.obj("breakdown").let{breakdown ->
                    if(breakdown.length()>0)Panel(L("Performance Breakdown")) {
                        listOf("subjects","topics","difficulty").forEach{key ->
                            if(breakdown.array(key).length()>0)
                                Text("${key.replaceFirstChar{it.uppercase()}}: ${breakdown.array(key).length()} sections",color=textInk)
                        }
                    }
                }
            },
            NativeFunctionalSlot("actions") {
                Primary(L("Answer Review")){go(Page.REVIEW)}
                Outline(resultLabel(s.locale,"Detailed Result","विस्तृत परिणाम")){go(Page.RESULT_DETAILS)}
                if(s.sessionKind==SessionKind.MOCK && summary.string("test_type")=="live")
                    Outline(resultLabel(s.locale,"Published Leaderboard","प्रकाशित लीडरबोर्ड")){go(Page.LEADERBOARD)}
                Outline(L("Test History")){go(Page.HISTORY)}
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
            EmptyState(L("Result is not published yet.")){vm.load(Page.RESULT)}
            return@ScrollPage
        }
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("score") {
                MockResultOverview(summary,s.payload,s.locale){go(Page.LEADERBOARD)}
            },
            NativeFunctionalSlot("chart") {
                MockResultCounts(summary,s.locale)
                ResultTrendCard(s.payload.array("recent_progress").objects(),s.locale)
            },
            NativeFunctionalSlot("analysis") {
                val timing=s.payload.obj("timing").array("by_subject").objects()
                SubjectPerformanceCard(subjects,timing,s.locale)
                ResultTimeAccuracyCard(subjects,timing,s.locale)
                ResultFocusAndInsights(summary,s.payload.obj("score_breakdown"),subjects,topics,s.locale)
                ResultNextPlanCard(summary,topics,s.locale,go)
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
                    Column(Modifier.fillMaxWidth(),verticalArrangement=Arrangement.spacedBy(12.dp)){
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceEvenly){
                            ResultAccuracyRing(accuracy,locale);ResultScoreRing(summary,locale)
                        }
                        ResultHeadline(message,summary,locale,Modifier.fillMaxWidth())
                    }
                }else{
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                        horizontalArrangement=Arrangement.spacedBy(16.dp)){
                        ResultAccuracyRing(accuracy,locale)
                        ResultScoreRing(summary,locale)
                        ResultHeadline(message,summary,locale,Modifier.weight(1f))
                    }
                }
            }
            HorizontalDivider(color=MaterialTheme.colorScheme.outlineVariant.copy(alpha=.75f))
            if(rank!=null || percentile!=null)Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(10.dp)){
                rank?.let{ResultPublishedMetric(L("Rank"),"#$it",Icons.Default.Leaderboard,Modifier.weight(1f))}
                percentile?.let{ResultPublishedMetric(L("Percentile"),"$it%",Icons.Default.PieChart,Modifier.weight(1f))}
            }
            val cohort=payload.obj("cohort")
            when(cohort.string("status")){
                "ready"->Surface(shape=RoundedCornerShape(14.dp),color=MaterialTheme.colorScheme.surface.copy(alpha=.85f)){
                    Row(Modifier.fillMaxWidth().padding(11.dp),verticalAlignment=Alignment.CenterVertically,
                        horizontalArrangement=Arrangement.spacedBy(10.dp)){
                        Icon(Icons.Default.Groups,null,tint=resultBlue,modifier=Modifier.size(22.dp))
                        Column(Modifier.weight(1f)){
                            Text(resultLabel(locale,"Published mock cohort","प्रकाशित मॉक समूह"),color=resultNavy,fontWeight=FontWeight.Bold,fontSize=11.sp)
                            Text(resultLabel(locale,"${cohort.optInt("cohort_size")} students compared","${cohort.optInt("cohort_size")} विद्यार्थियों से तुलना"),color=resultMuted,fontSize=10.sp)
                        }
                        Text(resultLabel(locale,"#${cohort.optInt("your_rank")} · ${cohort.optDouble("your_percentile_pct").toInt()}th percentile",
                            "रैंक #${cohort.optInt("your_rank")} · ${cohort.optDouble("your_percentile_pct").toInt()}वाँ प्रतिशतक"),
                            color=resultBlue,fontWeight=FontWeight.ExtraBold,fontSize=11.sp)
                    }
                }
                "insufficient_sample"->Text(resultLabel(locale,
                    "Cohort comparison appears after at least ${cohort.optInt("minimum_sample",5)} released results.",
                    "समूह तुलना कम से कम ${cohort.optInt("minimum_sample",5)} जारी परिणामों के बाद दिखेगी।"),color=resultMuted,fontSize=10.sp)
            }
            if(summary.string("test_type")=="live")TextButton(onClick=onLeaderboard,modifier=Modifier.align(Alignment.End)){
                Text(resultLabel(locale,"Open leaderboard","लीडरबोर्ड खोलें"),color=resultBlue,fontWeight=FontWeight.Bold,fontSize=12.sp)
                Spacer(Modifier.width(4.dp));Icon(Icons.Default.ChevronRight,null,tint=resultBlue,
                    modifier=Modifier.size(18.dp))
            }
        }
    }
}

@Composable private fun ResultAccuracyRing(accuracy:Float?,locale:String){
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
            Text(accuracy?.let{"${"%.1f".format(java.util.Locale.US,it)}%"} ?: "—",color=resultNavy,fontSize=27.sp,
                fontWeight=FontWeight.ExtraBold)
            Text(resultLabel(locale,"Accuracy","सटीकता"),color=resultMuted,fontSize=10.sp,textAlign=TextAlign.Center)
        }
    }
}

@Composable private fun ResultScoreRing(summary:JSONObject,locale:String){
    val score=summary.optDouble("score",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
    val maximum=summary.optDouble("maximum_score",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
    val percent=if(score!=null&&maximum!=null&&maximum>0f)(score/maximum*100f).coerceIn(0f,100f) else null
    val ringTrack=MaterialTheme.colorScheme.outlineVariant.copy(alpha=.75f)
    val ringBlue=resultBlue
    Box(Modifier.size(112.dp),contentAlignment=Alignment.Center){
        Canvas(Modifier.fillMaxSize()){
            drawArc(ringTrack,-90f,360f,false,style=Stroke(11.dp.toPx(),cap=StrokeCap.Round))
            if(percent!=null)drawArc(ringBlue,-90f,360f*percent/100f,false,style=Stroke(11.dp.toPx(),cap=StrokeCap.Round))
        }
        Column(horizontalAlignment=Alignment.CenterHorizontally){
            Text(if(score!=null)"${"%.0f".format(java.util.Locale.US,score)}/${maximum?.let{"%.0f".format(java.util.Locale.US,it)}?:"—"}" else "—",
                color=resultNavy,fontSize=17.sp,fontWeight=FontWeight.ExtraBold)
            Text(resultLabel(locale,"Score","स्कोर"),color=resultMuted,fontSize=10.sp)
        }
    }
}

@Composable private fun ResultHeadline(message:String,summary:JSONObject,locale:String,modifier:Modifier=Modifier){
    Column(modifier,verticalArrangement=Arrangement.spacedBy(6.dp)){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.WarningAmber,null,tint=resultAmber,modifier=Modifier.size(21.dp))
            Text(message,color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,lineHeight=19.sp)
        }
        Text(resultLabel(locale,"Keep practising the areas that need attention.","जिन क्षेत्रों में सुधार चाहिए, उनका अभ्यास जारी रखें।"),color=resultMuted,fontSize=11.sp)
        Text("${summary.opt("score") ?: "—"} / ${summary.opt("maximum_score") ?: "—"}",
            color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=24.sp)
        Text(resultLabel(locale,"Verified score","सत्यापित अंक"),color=resultMuted,fontSize=11.sp)
        val correct=summary.optInt("correct")
        val attempted=summary.optInt("attempted",correct+summary.optInt("wrong"))
        val total=summary.optInt("question_count")
        if(total>0)Text("${resultLabel(locale,"Overall correct rate","कुल प्रश्नों में सही")}: ${"%.1f".format(java.util.Locale.US,correct*100f/total)}% · $correct/$total",
            color=resultMuted,fontSize=10.sp)
        if(total>0)Text("${resultLabel(locale,"Attempted","हल किए")}: $attempted/$total",color=resultMuted,fontSize=10.sp)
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

@Composable private fun MockResultCounts(summary:JSONObject,locale:String){
    val attempted=summary.optInt("attempted",summary.optInt("correct")+summary.optInt("wrong"))
    val correct=summary.optInt("correct")
    val wrong=summary.optInt("wrong")
    val skipped=summary.optInt("explicit_skip")
    val blank=summary.optInt("visited_blank")
    val untouched=summary.optInt("not_visited")
    val unattempted=skipped+blank+untouched
    ResultSurface{
        Row(Modifier.fillMaxWidth()){
            ResultCountCell(L("Attempted"),attempted,Icons.AutoMirrored.Filled.Assignment,resultBlue,Modifier.weight(1f))
            ResultCountCell(L("Correct"),correct,Icons.Default.CheckCircle,resultGreen,Modifier.weight(1f))
            ResultCountCell(L("Incorrect"),wrong,Icons.Default.Cancel,resultRed,Modifier.weight(1f))
            ResultCountCell(L("Unattempted"),unattempted,Icons.Default.RemoveCircle,resultMuted,Modifier.weight(1f))
        }
        Text(resultLabel(locale,"Unattempted: $skipped skipped · $blank viewed blank · $untouched not visited",
            "उत्तर नहीं दिए: $skipped छोड़े · $blank देखे, खाली छोड़े · $untouched नहीं देखे"),
            color=resultMuted,fontSize=10.sp,lineHeight=14.sp)
    }
}

@Composable private fun ResultTrendCard(rows:List<JSONObject>,locale:String){
    val recent=rows.sortedBy{it.long("attempt_id")}.takeLast(5)
    ResultSurface {
        Text(resultLabel(locale,"Recent mock score and accuracy","हाल के मॉक के अंक और सटीकता"),
            color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        if(recent.isEmpty())Text(resultLabel(locale,"Your released mock trend will appear after more results are available.",
            "और परिणाम उपलब्ध होने पर आपके मॉक का रुझान यहाँ दिखेगा।"),color=resultMuted,fontSize=11.sp)
        recent.forEachIndexed{index,row->
            val accuracy=row.optDouble("accuracy_pct",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
            val score=row.optDouble("score",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
            val maximum=row.optDouble("maximum_score",Double.NaN).takeUnless{it.isNaN()}?.toFloat()
            val scorePct=if(score!=null&&maximum!=null&&maximum>0f)(score/maximum).coerceIn(0f,1f) else 0f
            Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(9.dp)) {
                Text(resultLabel(locale,"Mock ${index+1}","मॉक ${index+1}"),color=resultMuted,fontSize=10.sp,
                    modifier=Modifier.width(52.dp))
                Box(Modifier.weight(1f).height(7.dp).clip(RoundedCornerShape(8.dp))
                    .background(MaterialTheme.colorScheme.surfaceVariant)) {
                    if(maximum!=null)Box(Modifier.fillMaxWidth(scorePct).fillMaxHeight().background(resultBlue))
                }
                Text(score?.let{"${"%.0f".format(java.util.Locale.US,it)}"}?:"—",
                    color=resultNavy,fontWeight=FontWeight.Bold,fontSize=11.sp,modifier=Modifier.width(43.dp),textAlign=TextAlign.End)
            }
            Text(resultLabel(locale,"Accuracy ${accuracy?.let{"${"%.1f".format(java.util.Locale.US,it)}%"}?:"—"}",
                "सटीकता ${accuracy?.let{"${"%.1f".format(java.util.Locale.US,it)}%"}?:"—"}"),color=resultMuted,fontSize=9.sp)
        }
        if(recent.size<2)Text(resultLabel(locale,"Trend comparison needs at least two released mocks.",
            "रुझान की तुलना के लिए कम से कम दो जारी मॉक चाहिए।"),color=resultMuted,fontSize=10.sp)
    }
}

@Composable private fun ResultNextPlanCard(summary:JSONObject,topics:List<JSONObject>,locale:String,go:(Page)->Unit){
    val wrong=summary.optInt("wrong")
    val nextTopic=topics.filter{it.optInt("correct")+it.optInt("wrong")>=5}.minByOrNull{
        it.optInt("correct").toFloat()/(it.optInt("correct")+it.optInt("wrong")).coerceAtLeast(1)
    }
    ResultSurface {
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)) {
            Icon(Icons.Default.TrackChanges,null,tint=resultBlue,modifier=Modifier.size(21.dp))
            Text(resultLabel(locale,"Your next practice plan","आपकी अगली अभ्यास योजना"),
                color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        }
        if(wrong>0)ResultPlanStep("1",resultLabel(locale,"Review $wrong wrong answers","$wrong गलत उत्तरों की समीक्षा करें"),
            resultLabel(locale,"Check the correct option and explanation for each.","हर प्रश्न का सही विकल्प और समाधान देखें।"))
        nextTopic?.let{topic->
            val tried=topic.optInt("correct")+topic.optInt("wrong")
            ResultPlanStep(if(wrong>0)"2" else "1",
                resultLabel(locale,"Practise ${topic.localizedName(locale).ifBlank{"the priority topic"}}",
                    "${topic.localizedName(locale).ifBlank{"प्राथमिक टॉपिक"}} का अभ्यास करें"),
                resultLabel(locale,"Based on $tried attempted questions in this mock.","इस मॉक में $tried प्रयास किए प्रश्नों के आधार पर।"))
        }
        ResultPlanStep(if(wrong>0&&nextTopic!=null)"3" else if(wrong>0||nextTopic!=null)"2" else "1",
            resultLabel(locale,"Take another timed mock","एक और समयबद्ध मॉक दें"),
            resultLabel(locale,"Compare the next result with this one.","अगले परिणाम की इस मॉक से तुलना करें।"))
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
            if(wrong>0)Box(Modifier.weight(1f)){Primary(resultLabel(locale,"Review wrong answers","गलत उत्तर देखें")){go(Page.REVIEW)}}
            Box(Modifier.weight(1f)){Outline(resultLabel(locale,"Practise weak areas","कमजोर टॉपिक का अभ्यास")){go(Page.PRACTICE)}}
        }
    }
}

@Composable private fun ResultPlanStep(number:String,title:String,detail:String){
    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.Top,horizontalArrangement=Arrangement.spacedBy(9.dp)) {
        Surface(shape=CircleShape,color=resultBlue.copy(alpha=.10f)) {
            Text(number,color=resultBlue,fontWeight=FontWeight.ExtraBold,fontSize=11.sp,
                modifier=Modifier.padding(horizontal=9.dp,vertical=6.dp))
        }
        Column(Modifier.weight(1f)) {
            Text(title,color=resultNavy,fontWeight=FontWeight.Bold,fontSize=12.sp)
            Text(detail,color=resultMuted,fontSize=10.sp,lineHeight=14.sp)
        }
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

@Composable private fun SubjectPerformanceCard(subjects:List<JSONObject>,timing:List<JSONObject>,locale:String){
    val timeBySubject=timing.associate{it.optInt("subject_id") to it.optDouble("average_time_seconds",Double.NaN)}
    ResultSurface{
        Row(verticalAlignment=Alignment.CenterVertically){
            Text(L("Subject Performance"),color=resultNavy,fontSize=16.sp,fontWeight=FontWeight.ExtraBold,
                modifier=Modifier.weight(1f))
            Text(resultLabel(locale,"${subjects.size} subjects","${subjects.size} विषय"),color=resultBlue,fontSize=11.sp,fontWeight=FontWeight.Bold)
        }
        if(subjects.isEmpty())Text(resultLabel(locale,"Subject-wise performance is not available for this result.",
            "इस परिणाम के लिए विषयवार प्रदर्शन उपलब्ध नहीं है।"),
            color=resultMuted,fontSize=12.sp)
        subjects.forEachIndexed{index,row->SubjectPerformanceRow(row,locale,index,timeBySubject[row.optInt("id")])}
    }
}

@Composable private fun SubjectPerformanceRow(row:JSONObject,locale:String,index:Int,timeSeconds:Double?=null){
    val total=row.optInt("questions")
    val correct=row.optInt("correct")
    val wrong=row.optInt("wrong")
    val remaining=(row.optInt("explicit_skip")+row.optInt("visited_blank")+row.optInt("not_visited"))
        .coerceAtLeast((total-correct-wrong).coerceAtLeast(0))
    val attempted=correct+wrong
    val accuracy=if(attempted>0)correct*100f/attempted else null
    val subjectName=row.localizedName(locale).ifBlank{resultLabel(locale,"Subject ${index+1}","विषय ${index+1}")}
    Column(verticalArrangement=Arrangement.spacedBy(6.dp)){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
            Surface(shape=CircleShape,color=resultBlue.copy(alpha=.08f)){
                Icon(listOf(Icons.AutoMirrored.Filled.MenuBook,Icons.Default.Public,Icons.Default.Science,
                    Icons.Default.Calculate,Icons.Default.Psychology)[index%5],null,tint=resultBlue,
                    modifier=Modifier.padding(7.dp).size(17.dp))
            }
            Text(subjectName,color=resultNavy,fontWeight=FontWeight.Bold,fontSize=12.sp,
                maxLines=1,overflow=TextOverflow.Ellipsis,modifier=Modifier.weight(1f))
            Text(resultLabel(locale,"$correct correct · $wrong wrong · $remaining left",
                "$correct सही · $wrong गलत · $remaining बाकी"),color=resultMuted,fontSize=9.sp,
                maxLines=1,overflow=TextOverflow.Ellipsis)
            timeSeconds?.takeUnless{it.isNaN()}?.let{Text("${it.toInt()}s",color=resultBlue,fontWeight=FontWeight.Bold,fontSize=10.sp)}
            Text(accuracy?.let{"${"%.1f".format(java.util.Locale.US,it)}%"} ?: "—",color=when{
                accuracy==null->resultMuted;accuracy>=60f->resultGreen;else->resultRed},
                fontWeight=FontWeight.ExtraBold,fontSize=11.sp)
        }
        ResultSegmentedBar(correct,wrong,remaining,total)
    }
}

@Composable private fun ResultTimeAccuracyCard(subjects:List<JSONObject>,timing:List<JSONObject>,locale:String){
    val timeBySubject=timing.associate{it.optInt("subject_id") to it.optDouble("average_time_seconds",Double.NaN)}
    val rows=subjects.mapNotNull{row->
        val tried=row.optInt("correct")+row.optInt("wrong")
        val time=timeBySubject[row.optInt("id")]
        if(tried<1||time==null||time.isNaN())null else Triple(row,row.optInt("correct")*100f/tried,time)
    }
    ResultSurface{
        Text(resultLabel(locale,"Time vs accuracy","समय और सटीकता"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        when{
            rows.isEmpty()->Text(resultLabel(locale,"Question timing will appear after it is captured during a mock.",
                "मॉक के दौरान प्रश्न समय दर्ज होने के बाद यह विश्लेषण दिखेगा।"),color=resultMuted,fontSize=11.sp)
            rows.size==1->Text(resultLabel(locale,"More subject samples are needed to compare time with accuracy.",
                "समय और सटीकता की तुलना के लिए और विषय नमूने चाहिए।"),color=resultMuted,fontSize=11.sp)
            else->{
                val minTime=rows.minOf{it.third};val maxTime=rows.maxOf{it.third}
                val chartEdge=resultEdge
                val chartBlue=resultBlue
                val chartSurface=MaterialTheme.colorScheme.surface
                Canvas(Modifier.fillMaxWidth().height(132.dp)){
                    val left=22.dp.toPx();val right=size.width-8.dp.toPx();val top=10.dp.toPx();val bottom=size.height-12.dp.toPx()
                    drawLine(chartEdge,androidx.compose.ui.geometry.Offset(left,top),androidx.compose.ui.geometry.Offset(left,bottom),2.dp.toPx())
                    drawLine(chartEdge,androidx.compose.ui.geometry.Offset(left,bottom),androidx.compose.ui.geometry.Offset(right,bottom),2.dp.toPx())
                    val xRange=(maxTime-minTime).coerceAtLeast(1.0)
                    rows.forEach{(_,accuracy,time)->
                        val x=left+(right-left)*((time-minTime)/xRange).toFloat()
                        val y=bottom-(bottom-top)*(accuracy/100f).coerceIn(0f,1f)
                        drawCircle(chartBlue,7.dp.toPx(),androidx.compose.ui.geometry.Offset(x,y))
                        drawCircle(chartSurface,3.dp.toPx(),androidx.compose.ui.geometry.Offset(x,y))
                    }
                }
                rows.forEach{(subject,accuracy,time)->
                    Text("${subject.localizedName(locale).ifBlank{resultLabel(locale,"Subject","विषय")}} · ${"%.0f".format(java.util.Locale.US,accuracy)}% · ${time.toInt()}s",
                        color=resultMuted,fontSize=10.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                }
            }
        }
        Text(resultLabel(locale,"Times are observed active time and do not affect your score.",
            "समय दर्ज सक्रिय समय है; इससे आपका स्कोर नहीं बदलता।"),color=resultMuted,fontSize=9.sp)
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

@Composable private fun ResultFocusAndInsights(summary:JSONObject,scoreBreakdown:JSONObject,subjects:List<JSONObject>,topics:List<JSONObject>,locale:String){
    val focus=topics.filter{it.optInt("correct")+it.optInt("wrong")>=5}
        .sortedWith(compareBy<JSONObject>{row->
            val attempted=row.optInt("correct")+row.optInt("wrong")
            if(attempted<5)101f else row.optInt("correct")*100f/attempted
        }.thenByDescending{it.optInt("wrong")}).take(3)
    BoxWithConstraints(Modifier.fillMaxWidth()){
        if(maxWidth>=620.dp){
            Row(horizontalArrangement=Arrangement.spacedBy(12.dp)){
                FocusTopicsCard(focus,locale,Modifier.weight(1f))
                ResultInsightsCard(summary,scoreBreakdown,subjects,locale,Modifier.weight(1f))
            }
        }else{
            Column(verticalArrangement=Arrangement.spacedBy(12.dp)){
                FocusTopicsCard(focus,locale)
                ResultInsightsCard(summary,scoreBreakdown,subjects,locale)
            }
        }
    }
}

@Composable private fun FocusTopicsCard(topics:List<JSONObject>,locale:String,modifier:Modifier=Modifier){
    ResultSurface(modifier){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.WarningAmber,null,tint=resultRed,modifier=Modifier.size(20.dp))
            Text(L("Focus Topics"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
        }
        if(topics.isEmpty())Text(resultLabel(locale,"There is not enough attempted evidence to identify weak topics yet.",
            "कमजोर टॉपिक पहचानने के लिए अभी पर्याप्त प्रयास-आधारित प्रमाण नहीं है।"),color=resultMuted,fontSize=11.sp)
        topics.forEach{topic->
            val correct=topic.optInt("correct");val wrong=topic.optInt("wrong")
            Surface(shape=RoundedCornerShape(13.dp),color=resultRed.copy(alpha=.055f)){
                Row(Modifier.fillMaxWidth().padding(10.dp),verticalAlignment=Alignment.CenterVertically){
                    Column(Modifier.weight(1f)){
                        Text(topic.localizedName(locale).ifBlank{L("Topic")},color=resultNavy,
                            fontWeight=FontWeight.Bold,fontSize=11.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                        val attempts=correct+wrong
                        Text(resultLabel(locale,"$correct correct · $wrong wrong · $attempts attempted",
                            "$correct सही · $wrong गलत · $attempts प्रयास"),color=resultMuted,fontSize=9.sp)
                    }
                    Icon(Icons.Default.Close,null,tint=resultRed,modifier=Modifier.size(15.dp))
                }
            }
        }
    }
}

@Composable private fun ResultInsightsCard(summary:JSONObject,scoreBreakdown:JSONObject,subjects:List<JSONObject>,locale:String,
    modifier:Modifier=Modifier){
    val correct=summary.optInt("correct");val wrong=summary.optInt("wrong")
    val unattempted=summary.optInt("explicit_skip")+summary.optInt("visited_blank")+summary.optInt("not_visited")
    val weakest=subjects.filter{it.optInt("correct")+it.optInt("wrong")>=5}.minByOrNull{
        val attempts=it.optInt("correct")+it.optInt("wrong")
        it.optInt("correct")*100f/attempts
    }
    val wrongImpact=scoreBreakdown.obj("wrong").optString("score").toDoubleOrNull()
    val insights=buildList{
        wrongImpact?.takeIf{it<0}?.let{add(resultLabel(locale,
            "Wrong answers reduced your score by ${"%.3f".format(java.util.Locale.US,-it)} marks.",
            "गलत उत्तरों से आपका स्कोर ${"%.3f".format(java.util.Locale.US,-it)} अंक घटा।"))}
        if(wrong>0)add(resultLabel(locale,"Review $wrong wrong answers and their explanations.","$wrong गलत उत्तर और उनके समाधान दोबारा देखें।"))
        if(unattempted>0)add(resultLabel(locale,"$unattempted questions were left unanswered.","$unattempted प्रश्नों के उत्तर नहीं दिए गए।"))
        weakest?.let{val tried=it.optInt("correct")+it.optInt("wrong");add(resultLabel(locale,
            "${it.localizedName(locale).ifBlank{"One subject"}} had the lowest accuracy ($tried attempts).",
            "${it.localizedName(locale).ifBlank{"एक विषय"}} की सटीकता सबसे कम रही ($tried प्रयास)।"))}
    }.take(3)
    ResultSurface(modifier){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(Icons.Default.AutoAwesome,null,tint=purple,modifier=Modifier.size(20.dp))
            Text(resultLabel(locale,"Result insights","परिणाम से मिली जानकारी"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,
                modifier=Modifier.weight(1f))
            Badge(resultLabel(locale,"Verified result signals","सत्यापित परिणाम संकेत"),purple)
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

@Composable private fun MockResultButtons(summary:JSONObject,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val mockId=summary.long("mock_test_id")
    val retryEnabled=mockId>0 && s.examSlug.isNotBlank() && summary.long("exam_id")==s.examId
    Primary(L("Detailed Result")){go(Page.RESULT_DETAILS)}
    Row(horizontalArrangement=Arrangement.spacedBy(9.dp)){
        Box(Modifier.weight(1f)){Outline(L("View Solutions")){go(Page.REVIEW)}}
        Box(Modifier.weight(1f)){Outline(L("Retry Mock"),retryEnabled){vm.retryMock(mockId){go(Page.PLAYER)}}}
    }
    Outline(L("Practice Weak Areas")){go(Page.PRACTICE)}
    Outline(L("Go to Tests")){go(Page.CENTER)}
}

@Composable internal fun DetailedResultScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val payload=s.payload
    val summary=payload.obj("summary").takeIf{it.length()>0}?:payload
    val released=summary.length()>0&&summary.string("status")!="result_pending_release"
    val breakdown=payload.obj("breakdown")
    val subjects=breakdown.array("subjects").objects()
    val topics=breakdown.array("topics").objects()
    val concepts=breakdown.array("concepts").objects()
    ScrollPage {
        PageTitle(resultLabel(s.locale,"Detailed Result","विस्तृत परिणाम"),
            resultLabel(s.locale,"Verified score, subject and topic evidence","सत्यापित अंक, विषय और टॉपिक का विवरण"))
        if(!released){
            EmptyState(resultLabel(s.locale,"Result is not published yet.","परिणाम अभी जारी नहीं हुआ है।")){vm.load(Page.RESULT_DETAILS)}
            return@ScrollPage
        }
        if(s.sessionKind==SessionKind.MOCK){
            ResultSurface {
                Text(resultLabel(s.locale,"Score breakdown","अंकों का विवरण"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
                val marks=payload.obj("score_breakdown")
                listOf("correct","wrong","explicit_skip","visited_blank","not_visited").forEach{key->
                    val row=marks.obj(key)
                    if(row.length()>0){
                        val label=when(key){
                            "correct"->resultLabel(s.locale,"Correct answers","सही उत्तर")
                            "wrong"->resultLabel(s.locale,"Wrong answers","गलत उत्तर")
                            "explicit_skip"->resultLabel(s.locale,"Explicit skips","जानबूझकर छोड़े")
                            "visited_blank"->resultLabel(s.locale,"Visited blank","देखे, पर उत्तर नहीं दिया")
                            else->resultLabel(s.locale,"Not visited","नहीं देखे")
                        }
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceBetween){
                            Text("$label · ${row.optInt("question_count")}",color=textInk)
                            Text(row.string("score").ifBlank{"0.000"},color=if(key=="wrong")red else brightBlue,fontWeight=FontWeight.Bold)
                        }
                    }
                }
                Text("${resultLabel(s.locale,"Final score","अंतिम अंक")}: ${summary.opt("score")?:"—"} / ${summary.opt("maximum_score")?:"—"}",color=textInk,fontWeight=FontWeight.ExtraBold)
            }
            val previous=payload.obj("previous_attempt")
            if(previous.length()>0)ResultSurface {
                val oldScore=previous.optString("score").toDoubleOrNull()
                val newScore=summary.optString("score").toDoubleOrNull()
                Text(resultLabel(s.locale,"Previous attempt comparison","पिछले प्रयास से तुलना"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
                Text("${resultLabel(s.locale,"Previous score","पिछले अंक")}: ${previous.optString("score","—")} · ${resultLabel(s.locale,"Accuracy","सटीकता")}: ${previous.opt("accuracy_pct")?:"—"}%",color=textInk)
                if(oldScore!=null&&newScore!=null)Text("${resultLabel(s.locale,"Score change","अंकों में बदलाव")}: ${if(newScore-oldScore>=0)"+" else ""}${"%.3f".format(java.util.Locale.US,newScore-oldScore)}",color=if(newScore>=oldScore)resultGreen else resultRed,fontWeight=FontWeight.Bold)
            }
        }else{
            ResultSurface {
                Text(resultLabel(s.locale,"Session outcome","सत्र का परिणाम"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
                Text(resultLabel(s.locale,"Verified counts and completion state for this session.","इस सत्र की सत्यापित गणना और पूर्णता स्थिति।"),color=resultMuted)
                Text("${resultLabel(s.locale,"Correct","सही")}: ${summary.optInt("correct",summary.obj("counts").optInt("correct"))} · ${resultLabel(s.locale,"Wrong","गलत")}: ${summary.optInt("wrong",summary.obj("counts").optInt("wrong"))}",color=textInk)
                if(summary.has("recovery_status"))Text("${resultLabel(s.locale,"Recovery state","रिकवरी स्थिति")}: ${resultRecoveryLabel(summary.string("recovery_status"),s.locale)}",color=textInk)
            }
        }
        if(subjects.isNotEmpty())ResultSurface {
            Text(resultLabel(s.locale,"Subject detail","विषयवार विवरण"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
            subjects.forEachIndexed{index,row->SubjectPerformanceRow(row,s.locale,index)}
        }
        if(topics.isNotEmpty())ResultSurface {
            Text(resultLabel(s.locale,"Topic detail","टॉपिकवार विवरण"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
            topics.forEachIndexed{index,row->SubjectPerformanceRow(row,s.locale,index)}
        }
        if(concepts.isNotEmpty())ResultSurface {
            Text(resultLabel(s.locale,"Concept practice","कॉन्सेप्ट अभ्यास"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
            concepts.sortedBy{row->val n=row.optInt("correct")+row.optInt("wrong");if(n>0)row.optInt("correct").toDouble()/n else 2.0}.take(12).forEach{row->
                val attempts=row.optInt("correct")+row.optInt("wrong")
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                    horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    Column(Modifier.weight(1f)){
                        Text(row.localizedName(s.locale).ifBlank{resultLabel(s.locale,"Topic","टॉपिक")},color=textInk,fontWeight=FontWeight.Bold)
                        val acc=if(attempts>0)row.optInt("correct")*100.0/attempts else null
                        Text("${row.optInt("correct")} / $attempts · ${acc?.let{"%.1f".format(java.util.Locale.US,it)}?:"—"}%",color=resultMuted,fontSize=11.sp)
                    }
                    if(attempts>=5)TextButton(onClick={vm.preparePractice("weakness",row.long("id"));go(Page.PRACTICE)}){Text(resultLabel(s.locale,"Practice","अभ्यास"))}
                }
            }
            Text(resultLabel(s.locale,"Topics with fewer than five attempted questions need more evidence before they are marked weak.",
                "पाँच से कम प्रयास वाले टॉपिक को कमजोर मानने से पहले और प्रमाण चाहिए।"),color=resultMuted,fontSize=11.sp)
        }
        val difficulty=breakdown.array("difficulty").objects()
        if(difficulty.isNotEmpty())ResultSurface {
            Text(resultLabel(s.locale,"Difficulty detail","कठिनाई के अनुसार"),color=resultNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp)
            difficulty.forEach{row->Text("${row.localizedName(s.locale).ifBlank{row.string("id")}} · ${row.optInt("correct")} / ${row.optInt("questions")}",color=textInk)}
        }
        Primary(resultLabel(s.locale,"Review answers","उत्तर देखें")){go(Page.REVIEW)}
        Outline(resultLabel(s.locale,"Back to result","परिणाम पर वापस")){go(Page.RESULT)}
    }
}

@Composable internal fun ReviewScreen(s:NativeUiState,vm:NativeViewModel){
    val review=s.review
    val item=review.obj("question").takeIf{it.length()>0}
        ?: review.array("questions").optJSONObject(0)
        ?: review
    ScrollPage {
        Hero(L("Answer Review"),"Question ${s.reviewPosition} • Result release policy applies")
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
            listOf("selected_label" to L("Your Answer"),"correct_label" to L("Correct Answer"),
                "classification" to L("Result"),"explanation_hi" to L("Explanation"),
                "explanation_en" to L("Explanation")).forEach{(k,label)->
                item.string(k).ifBlank{review.string(k)}.takeIf{it.isNotBlank()}?.let{Text("$label: $it",color=textInk)}
            }
        }
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
            Box(Modifier.weight(1f)){Outline(L("Previous"),s.reviewPosition>1){vm.reviewAt(s.reviewPosition-1)}}
            val maxCount=if(s.session.array("palette").length()>0)s.session.array("palette").length()
                else s.payload.obj("summary").optInt("total_questions",0)
            Box(Modifier.weight(1f)){Outline(L("Next"),maxCount==0 || s.reviewPosition<maxCount){vm.reviewAt(s.reviewPosition+1)}}
        }
    }
}

@Composable internal fun LeaderboardScreen(s:NativeUiState,vm:NativeViewModel,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val data=s.payload;val entries=s.leaderboardRows
    ScrollPage {
        Hero(resultLabel(s.locale,"Live Test Leaderboard","लाइव टेस्ट लीडरबोर्ड"),
            resultLabel(s.locale,"Rankings appear after the server publishes them.","रैंकिंग server द्वारा प्रकाशित होने के बाद दिखेगी।"),R.drawable.feature_live_test)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("rank") {
                if(entries.isEmpty()){
                    val message=when(data.string("leaderboard_state")){
                        "result_pending"->resultLabel(s.locale,"Leaderboard opens after your result is released.","परिणाम जारी होने के बाद लीडरबोर्ड खुलेगा।")
                        "republish_required"->resultLabel(s.locale,"The ranking is being updated. Please check again shortly.","रैंकिंग अपडेट हो रही है। थोड़ी देर बाद फिर देखें।")
                        "not_eligible"->resultLabel(s.locale,"This attempt is not included in the published leaderboard.","यह प्रयास प्रकाशित लीडरबोर्ड में शामिल नहीं है।")
                        "not_live"->resultLabel(s.locale,"Leaderboard is available only for Live Tests.","लीडरबोर्ड केवल Live Test के लिए उपलब्ध है।")
                        else->resultLabel(s.locale,"Leaderboard has not been published yet.","लीडरबोर्ड अभी प्रकाशित नहीं हुआ है।")
                    }
                    EmptyState(message,{vm.load(Page.LEADERBOARD)})
                }
                else Panel(L("Your Rank")) {
                    data.opt("your_rank")?.takeIf{it!=JSONObject.NULL}?.let{Badge("#${it}",brightBlue)}
                    if(data.has("your_percentile_pct"))Text("${resultLabel(s.locale,"Percentile","प्रतिशतक")}: ${data.opt("your_percentile_pct")}",color=inkMuted)
                }
            },
            NativeFunctionalSlot("leaders") {
                if(entries.isNotEmpty())Panel(L("Rankings")) {
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        entries.take(3).forEach {person ->
                            Box(Modifier.weight(1f)) {ValueCard("${resultLabel(s.locale,"Rank","रैंक")} #${person.optInt("rank")}",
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
                if(s.nextLeaderboardPage!=null)Primary(resultLabel(s.locale,"More rankings","और रैंकिंग देखें"),!s.busy){vm.loadMoreLeaderboard()}
            }
        ))
    }
}
@Composable internal fun HistoryScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val rows=s.historyRows
    val released=rows.filter{it.string("result_status")=="released"}
    val latestAccuracy=released.firstOrNull()?.obj("result_summary")?.optDouble("accuracy_pct",Double.NaN)
        ?.takeUnless{it.isNaN()}?.let{"%.1f%%".format(java.util.Locale.US,it)}?:"—"
    ScrollPage {
        Hero(resultLabel(s.locale,"Test History","टेस्ट इतिहास"),
            resultLabel(s.locale,"Resume attempts and open released results.","टेस्ट फिर शुरू करें और जारी परिणाम खोलें।"),R.drawable.feature_analytics)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("summary") {
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    ValueCard(resultLabel(s.locale,"Total attempts","कुल प्रयास"),s.historyTotal.toString(),brightBlue,Modifier.weight(1f))
                    ValueCard(resultLabel(s.locale,"Released on page","इस पेज पर जारी"),released.size.toString(),green,Modifier.weight(1f))
                    ValueCard(resultLabel(s.locale,"Latest accuracy","नवीनतम सटीकता"),latestAccuracy,brightBlue,Modifier.weight(1f))
                }
            },
            NativeFunctionalSlot("accuracy_trend") {
                if(released.isNotEmpty())Panel(resultLabel(s.locale,"Accuracy Progress","सटीकता में प्रगति")) {
                    Row(Modifier.fillMaxWidth().height(78.dp),horizontalArrangement=Arrangement.spacedBy(5.dp),
                        verticalAlignment=Alignment.Bottom){
                        released.take(9).reversed().forEach{attempt->
                            val summary=attempt.obj("result_summary")
                            val pct=summary.optDouble("accuracy_pct",0.0).coerceIn(0.0,100.0).toFloat()
                            Column(Modifier.weight(1f),horizontalAlignment=Alignment.CenterHorizontally,
                                verticalArrangement=Arrangement.spacedBy(3.dp)){
                                Box(Modifier.fillMaxWidth().height(58.dp),contentAlignment=Alignment.BottomCenter){
                                    Box(Modifier.fillMaxWidth(.62f).fillMaxHeight((pct/100f).coerceAtLeast(.04f))
                                        .background(if(pct>=60f)resultGreen else resultRed,RoundedCornerShape(topStart=4.dp,topEnd=4.dp)))
                                }
                                Text("#${summary.optInt("mock_attempt_number",1)}",color=resultMuted,fontSize=9.sp,maxLines=1)
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("filters") {
                Row(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                    listOf("all","in_progress","completed").forEach{value ->
                        val label=when(value){
                            "in_progress"->resultLabel(s.locale,"In progress","जारी")
                            "completed"->resultLabel(s.locale,"Completed","पूरे हुए")
                            else->resultLabel(s.locale,"All","सभी")
                        }
                        FilterChip(selected=s.historyFilter==value,onClick={vm.filterHistory(value)},enabled=!s.busy,label={Text(label)})
                    }
                }
                Outline(resultLabel(s.locale,"Refresh history","इतिहास refresh करें"),!s.busy){vm.load(Page.HISTORY)}
            },
            NativeFunctionalSlot("empty_state") {
                if(rows.isEmpty())EmptyState(resultLabel(s.locale,"No test attempts found for this filter.","इस filter में कोई टेस्ट प्रयास नहीं मिला।")){vm.load(Page.HISTORY)}
            },
            NativeFunctionalSlot("attempts") {
                rows.forEach{item ->
                    val attempt=item.long("attempt_id").takeIf{it>0} ?: item.long("id")
                    val status=item.string("status")
                    val resumable=status in setOf("active","paused")
                    val resultStatus=item.string("result_status")
                    val result=item.obj("result_summary")
                    Panel(mockResultTitle(item,s.locale)) {
                        val statusText=when(status){
                            "active"->resultLabel(s.locale,"In progress","जारी")
                            "paused"->resultLabel(s.locale,"Paused","रुका हुआ")
                            "auto_submitted","submitted"->resultLabel(s.locale,"Completed","पूरा हुआ")
                            else->resultLabel(s.locale,"Recorded","दर्ज")
                        }
                        Badge(statusText,if(resumable)orange else green)
                        Text(resultLabel(s.locale,if(item.string("test_type")=="live")"Live Test" else "Mock Test",
                            if(item.string("test_type")=="live")"लाइव टेस्ट" else "मॉक टेस्ट"),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                        if(resultStatus=="released"){
                            Text("${resultLabel(s.locale,"Score","अंक")}: ${result.string("score")} / ${result.string("maximum_score")} · ${resultLabel(s.locale,"Accuracy","सटीकता")}: ${result.opt("accuracy_pct")}%",color=brightBlue)
                        }else if(!resumable){
                            val resultLabelText=when(resultStatus){
                                "pending_release"->resultLabel(s.locale,"Result pending release","परिणाम जारी होना बाकी है")
                                else->resultLabel(s.locale,"Result is being prepared","परिणाम तैयार हो रहा है")
                            }
                            Text(resultLabelText,color=inkMuted)
                        }
                        item.string("started_at").takeIf{it.isNotBlank()}?.let{Text("${resultLabel(s.locale,"Started","शुरू हुआ")}: ${displayDateTime(it)}",color=inkMuted)}
                        if(resumable)Primary(resultLabel(s.locale,"Resume Test","टेस्ट फिर शुरू करें"),!s.busy && attempt>0) {
                            vm.resume(SessionKind.MOCK,attempt){go(Page.PLAYER)}
                        }else if(resultStatus=="released")Primary(resultLabel(s.locale,"View Result","परिणाम देखें"),!s.busy && attempt>0){
                            vm.openFinishedAttempt(attempt){go(Page.RESULT)}
                        }
                    }
                }
                if(s.nextHistoryPage!=null)Primary(L("Load more attempts"),!s.busy){vm.loadMoreHistory()}
            }
        ))
    }
}
