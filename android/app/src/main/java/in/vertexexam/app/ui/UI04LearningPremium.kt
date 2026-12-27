package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.sdui.ScreenPresentation
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.*
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject
import kotlin.math.roundToInt

/** UI04 premium presentation of screens 13,14,15,16,18,19,20.
 * No backend writes, scoring, mock player, result, review, or practice-player code is changed.
 * All numerical values are server-backed or calculated ONLY from loaded verified rows.
 * All actions delegate to the same existing ViewModel and Page callbacks.
 */
private val uNavy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val uBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val uPale:Color @Composable get()=MaterialTheme.colorScheme.surfaceVariant
private val uEdge:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
private val uMuted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val uGreen=Color(0xFF119747)
private val uRed=Color(0xFFE92C3C)
private val uOrange=Color(0xFFE98516)
private val uPurple=Color(0xFF7531E7)
private val uGrad:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))
private val uHeader:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primaryContainer,MaterialTheme.colorScheme.primary))
private val premiumPages=setOf(Page.LEADERBOARD,Page.HISTORY,Page.WEAKNESS,Page.CONCEPT,
    Page.RECOVERY,Page.REVISION,Page.ANALYTICS)

internal fun isUI04PremiumPage(page:Page):Boolean=page in premiumPages

/** Distinct approved blue title bar for UI04 only; other 21 screen headers remain untouched. */
@Composable internal fun UI04PremiumHeader(page:Page,locale:String,go:(Page)->Unit){
    val (hi,en)=when(page){
        Page.LEADERBOARD->"लाइव टेस्ट लीडरबोर्ड" to "Live Test Leaderboard"
        Page.HISTORY->"टेस्ट प्रयास इतिहास" to L("Test History")
        Page.WEAKNESS->"कमज़ोरी विश्लेषण डैशबोर्ड" to "Practice According to Weakness"
        Page.CONCEPT->"कमज़ोर विषय का विस्तृत विश्लेषण" to "Weak Concept Details & Analysis"
        Page.RECOVERY->"रिकवरी वेरिफिकेशन" to "Recovery Verification"
        Page.REVISION->"स्मार्ट रिवीजन" to L("Smart Revision")
        else->"प्रदर्शन विश्लेषण" to L("Performance Analytics")
    }
    val back=when(page){
        Page.LEADERBOARD->Page.RESULT
        Page.CONCEPT,Page.RECOVERY->Page.WEAKNESS
        Page.ANALYTICS->Page.HISTORY
        else->Page.HOME
    }
    val subtitle=when(page){
        Page.HISTORY->if(locale=="hi")"आपके सभी Mock Test और Live Test का रिकॉर्ड" else "All your Mock Test and Live Test records"
        Page.WEAKNESS->if(locale=="hi")"Practice According to Weakness" else "Practice using your verified evidence"
        else->null
    }
    Surface(color=Color.Transparent,shadowElevation=3.dp){
        Row(Modifier.fillMaxWidth().background(uHeader).heightIn(min=70.dp)
            .padding(horizontal=12.dp,vertical=8.dp),verticalAlignment=Alignment.CenterVertically){
            Box(Modifier.size(40.dp).clip(CircleShape).background(Color.White),contentAlignment=Alignment.Center){
                IconButton(onClick={go(back)}){Icon(Icons.AutoMirrored.Filled.ArrowBack,L("Back"),tint=uNavy)}
            }
            Spacer(Modifier.width(12.dp))
            Box(Modifier.width(1.dp).height(40.dp).background(Color.White.copy(alpha=.7f)))
            Column(Modifier.weight(1f).padding(start=12.dp)){
                Text(if(locale=="hi")hi else en,color=Color.White,fontSize=17.sp,fontWeight=FontWeight.ExtraBold,
                    maxLines=2,lineHeight=21.sp,overflow=TextOverflow.Ellipsis)
                subtitle?.let{Text(it,color=Color.White.copy(alpha=.9f),
                    fontSize=10.sp,lineHeight=13.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
                }
            }
            if(page==Page.HISTORY)Row(horizontalArrangement=Arrangement.spacedBy(3.dp),
                verticalAlignment=Alignment.CenterVertically){
                Icon(Icons.Default.History,null,tint=Color.White,modifier=Modifier.size(30.dp))
                Icon(Icons.AutoMirrored.Filled.Assignment,null,tint=Color(0xFFBDE4FF),modifier=Modifier.size(29.dp))
            }else Icon(when(page){Page.LEADERBOARD->Icons.Default.EmojiEvents
                Page.WEAKNESS,Page.CONCEPT->Icons.Default.TrackChanges
                Page.RECOVERY->Icons.Default.VerifiedUser
                Page.REVISION->Icons.Default.EventAvailable
                else->Icons.Default.BarChart},null,tint=Color.White,modifier=Modifier.size(33.dp))
        }
    }
}

@Composable private fun Frame04(content:@Composable ColumnScope.()->Unit){
    BoxWithConstraints(Modifier.fillMaxSize().background(
        Brush.verticalGradient(listOf(MaterialTheme.colorScheme.background,uPale,MaterialTheme.colorScheme.background)))) {
        val h=if(maxWidth<370.dp)12.dp else if(maxWidth>=600.dp)28.dp else 16.dp
        Column(Modifier.widthIn(max=900.dp).fillMaxWidth().align(Alignment.TopCenter)
            .verticalScroll(rememberScrollState()).padding(horizontal=h,vertical=15.dp),
            verticalArrangement=Arrangement.spacedBy(14.dp),content=content)
    }
}
@Composable private fun Card04(modifier:Modifier=Modifier,content:@Composable ColumnScope.()->Unit){
    Surface(modifier=modifier.fillMaxWidth(),color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(22.dp),
        border=BorderStroke(1.dp,uEdge),shadowElevation=4.dp){
        Column(Modifier.padding(14.dp),verticalArrangement=Arrangement.spacedBy(12.dp),content=content)
    }
}
@Composable private fun Heading04(title:String,icon:ImageVector=Icons.Default.Assessment,
                                  detail:String?=null){
    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
        Icon(icon,null,tint=uBlue,modifier=Modifier.size(23.dp))
        Column(Modifier.weight(1f)){
            Text(title,color=uNavy,fontWeight=FontWeight.ExtraBold,fontSize=16.sp,lineHeight=21.sp)
            if(!detail.isNullOrBlank())Text(detail,color=uMuted,fontSize=11.sp)
        }
    }
}
@Composable private fun Tag04(value:String,tint:Color=uBlue){
    Surface(color=tint.copy(alpha=.10f),shape=RoundedCornerShape(50),border=BorderStroke(0.6.dp,tint.copy(alpha=.22f))){
        Text(value,color=tint,fontWeight=FontWeight.Bold,fontSize=11.sp,
            modifier=Modifier.padding(horizontal=10.dp,vertical=6.dp),maxLines=2)
    }
}
@Composable private fun Metric04(label:String,value:String,icon:ImageVector,
                               tint:Color,modifier:Modifier=Modifier){
    Surface(modifier=modifier.heightIn(min=108.dp),color=tint.copy(alpha=.075f),
        shape=RoundedCornerShape(19.dp),border=BorderStroke(1.dp,tint.copy(alpha=.20f)),shadowElevation=1.dp){
        Column(Modifier.fillMaxSize().padding(horizontal=7.dp,vertical=10.dp),
            verticalArrangement=Arrangement.Center,horizontalAlignment=Alignment.CenterHorizontally){
            Icon(icon,null,tint=tint,modifier=Modifier.size(22.dp))
            Spacer(Modifier.height(4.dp))
            Text(value,fontSize=22.sp,fontWeight=FontWeight.ExtraBold,color=uNavy,maxLines=1,
                textAlign=TextAlign.Center)
            Text(label,color=uMuted,fontSize=10.sp,maxLines=2,lineHeight=12.sp,
                textAlign=TextAlign.Center,modifier=Modifier.fillMaxWidth())
        }
    }
}

private fun studentSeverity04(raw:String,locale:String):String=when(raw){
    "critical"->if(locale=="hi")"बहुत अधिक ध्यान" else "Critical"
    "high"->if(locale=="hi")"अधिक ध्यान" else "High"
    "moderate"->if(locale=="hi")"अभ्यास ज़रूरी" else "Needs Practice"
    "strong"->if(locale=="hi")"अच्छी तैयारी" else "Strong"
    else->if(locale=="hi")"आकलन बाकी" else "Assessment Needed"
}
private fun studentEvidence04(raw:String,locale:String):String=if(raw=="sufficient")
    if(locale=="hi")"पर्याप्त प्रमाण" else "Evidence Ready"
else if(locale=="hi")"और उत्तर चाहिए" else "More Answers Needed"
private fun studentRecovery04(raw:String,locale:String):String=when(raw){
    "ready"->if(locale=="hi")"वेरिफिकेशन के लिए तैयार" else "Ready for Verification"
    "provisional"->if(locale=="hi")"पहला चरण पूरा" else "First Verification Passed"
    "verified"->if(locale=="hi")"रिकवरी पूरी" else "Recovery Verified"
    "needs_practice"->if(locale=="hi")"और अभ्यास करें" else "More Practice Needed"
    "reassessment_required"->if(locale=="hi")"दोबारा जाँच ज़रूरी" else "Recheck Required"
    else->if(locale=="hi")"पहले अभ्यास करें" else L("Practice Needed")
}
private fun recoveryEligibilityLabel04(c:JSONObject,locale:String,requiredCorrect:Int,delayHours:Int):String=when(c.string("eligibility_reason")){
    "ready"->learningLabel04(locale,"Ready to verify","सत्यापन के लिए तैयार")
    "verified"->learningLabel04(locale,"Recovery verified","रिकवरी सत्यापित")
    "revision_schedule"->learningLabel04(locale,"Continue with scheduled revisions","निर्धारित दोहराव जारी रखें")
    "verification_in_progress"->learningLabel04(locale,"Verification session is in progress","सत्यापन session चल रहा है")
    "reassessment_required"->learningLabel04(locale,"Official evidence changed; reassessment is required","आधिकारिक प्रमाण बदला है; दोबारा आकलन ज़रूरी है")
    "delay_pending"->learningLabel04(locale,"Practice is complete; wait $delayHours hours after the latest correct answer","अभ्यास पूरा है; अंतिम सही उत्तर के बाद $delayHours घंटे प्रतीक्षा करें")
    "new_practice_needed"->learningLabel04(locale,"Complete $requiredCorrect new correct practice answers","$requiredCorrect नए सही अभ्यास उत्तर पूरे करें")
    "practice_needed"->learningLabel04(locale,"${c.optInt("practice_remaining").coerceAtLeast(0)} more correct practice answers needed","${c.optInt("practice_remaining").coerceAtLeast(0)} और सही अभ्यास उत्तर चाहिए")
    "not_eligible"->learningLabel04(locale,"Needs sufficient verified weakness evidence","पर्याप्त सत्यापित कमजोरी प्रमाण चाहिए")
    else->learningLabel04(locale,"Recovery requirements are not met yet","Recovery की शर्तें अभी पूरी नहीं हुई हैं")
}
private fun recoveryDisplayStatus04(c:JSONObject,locale:String):String=when(c.string("eligibility_reason")){
    "ready"->learningLabel04(locale,"Ready to verify","सत्यापन के लिए तैयार")
    "practice_needed","new_practice_needed"->learningLabel04(locale,"Practice needed","अभ्यास बाकी")
    "delay_pending"->learningLabel04(locale,"Waiting period","प्रतीक्षा अवधि")
    "not_eligible"->learningLabel04(locale,"Not eligible","अभी योग्य नहीं")
    "verification_in_progress"->learningLabel04(locale,"In progress","जारी है")
    else->studentRecovery04(c.string("recovery_status"),locale)
}
private fun learningLabel04(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun attemptStatus04(raw:String,locale:String):String=when(raw.lowercase()){
    "active"->learningLabel04(locale,L("In progress"),"जारी है")
    "submitted","auto_submitted","completed"->learningLabel04(locale,L("Completed"),"पूरा हुआ")
    "result_pending_release"->learningLabel04(locale,L("Result pending"),"परिणाम बाकी है")
    else->learningLabel04(locale,"Status update","स्थिति अपडेट")
}
private fun practiceMode04(raw:String,locale:String):String=when(raw.lowercase()){
    "smart_mixed","smart_practice","practice"->learningLabel04(locale,L("Smart Practice"),"स्मार्ट अभ्यास")
    "recovery"->learningLabel04(locale,"Recovery Verification","रिकवरी सत्यापन")
    "revision"->learningLabel04(locale,L("Revision"),"दोहराव")
    "mock"->learningLabel04(locale,L("Mock Test"),"मॉक टेस्ट")
    else->learningLabel04(locale,"Practice","अभ्यास")
}
private fun studentEvidenceDetail04(key:String,raw:String,locale:String):String=when(key to raw){
    "evidence_status" to "sufficient"->studentEvidence04(raw,locale)
    "evidence_status" to "insufficient"->studentEvidence04(raw,locale)
    "trend" to "improving"->if(locale=="hi")"सुधार हो रहा है" else L("Improving")
    "trend" to "declining"->if(locale=="hi")"अधिक अभ्यास ज़रूरी" else "Needs more practice"
    "trend" to "stable"->if(locale=="hi")"स्थिर" else L("Stable")
    "trend" to "insufficient_evidence"->if(locale=="hi")"अभी पर्याप्त उत्तर नहीं" else "More answers needed"
    "recommendation" to "assessment"->if(locale=="hi")"पहले आकलन पूरा करें" else "Complete assessment first"
    "recommendation" to "targeted_practice"->if(locale=="hi")"लक्षित अभ्यास करें" else "Practise this topic"
    "recommendation" to "revision"->if(locale=="hi")"दोहराव करें" else "Revise this topic"
    else->learningLabel04(locale,"More information needed","अधिक जानकारी चाहिए")
}
@Composable private fun Primary04(label:String,enabled:Boolean=true,modifier:Modifier=Modifier,
                                 icon:ImageVector=Icons.AutoMirrored.Filled.ArrowForward,onClick:()->Unit){
    Row(modifier.clip(RoundedCornerShape(16.dp))
        .background(if(enabled)uGrad else Brush.horizontalGradient(listOf(uMuted,uMuted)))
        .clickable(enabled=enabled,role=Role.Button,onClick=onClick)
        .heightIn(min=52.dp).padding(horizontal=15.dp),horizontalArrangement=Arrangement.Center,
        verticalAlignment=Alignment.CenterVertically){
        Text(label,color=Color.White,fontSize=14.sp,fontWeight=FontWeight.Bold,
            maxLines=2,textAlign=TextAlign.Center,modifier=Modifier.weight(1f,fill=false))
        Spacer(Modifier.width(8.dp));Icon(icon,null,tint=Color.White,modifier=Modifier.size(19.dp))
    }
}
@Composable private fun Secondary04(label:String,modifier:Modifier=Modifier,onClick:()->Unit){
    Surface(modifier=modifier,shape=RoundedCornerShape(14.dp),color=MaterialTheme.colorScheme.surface,
        border=BorderStroke(1.dp,uBlue)){
        Box(Modifier.clickable(role=Role.Button,onClick=onClick).heightIn(min=48.dp)
            .padding(horizontal=12.dp),contentAlignment=Alignment.Center){
            Text(label,color=uBlue,fontSize=12.sp,fontWeight=FontWeight.Bold,maxLines=2,
                textAlign=TextAlign.Center)
        }
    }
}
@Composable private fun Track04(value:Float?,color:Color=uGreen,modifier:Modifier=Modifier){
    if(value==null){Text("डेटा उपलब्ध नहीं",color=uMuted,fontSize=11.sp);return}
    LinearProgressIndicator(progress={value.coerceIn(0f,100f)/100f},modifier=modifier
        .fillMaxWidth().height(10.dp).clip(RoundedCornerShape(10.dp)),
        color=color,trackColor=MaterialTheme.colorScheme.outlineVariant)
}
@Composable private fun Donut04(value:Float?,caption:String,tint:Color=uGreen,
                               modifier:Modifier=Modifier){
    val donutTrack=MaterialTheme.colorScheme.outlineVariant
    Box(modifier.size(132.dp),contentAlignment=Alignment.Center){
        Canvas(Modifier.fillMaxSize()){
            drawArc(donutTrack,-90f,360f,false,style=Stroke(width=15.dp.toPx(),cap=StrokeCap.Round))
            if(value!=null)drawArc(tint,-90f,360f*value.coerceIn(0f,100f)/100f,false,
                style=Stroke(width=15.dp.toPx(),cap=StrokeCap.Round))
        }
        Column(horizontalAlignment=Alignment.CenterHorizontally){
            Text(value?.let{"${it.roundToInt()}%"} ?: "—",fontSize=27.sp,
                color=tint,fontWeight=FontWeight.ExtraBold)
            Text(caption,fontSize=10.sp,color=uMuted,textAlign=TextAlign.Center,maxLines=2)
        }
    }
}
@Composable private fun Hero04(title:String,subtitle:String,icon:Int){
    Surface(shape=RoundedCornerShape(24.dp),color=Color.Transparent,shadowElevation=3.dp){
        Row(Modifier.fillMaxWidth().background(uGrad).heightIn(min=118.dp)
            .padding(horizontal=15.dp,vertical=12.dp),verticalAlignment=Alignment.CenterVertically){
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)){
                Text(title,color=Color.White,fontSize=20.sp,fontWeight=FontWeight.ExtraBold,
                    lineHeight=24.sp,maxLines=3)
                Text(subtitle,color=Color.White.copy(alpha=.90f),fontSize=11.sp,lineHeight=15.sp)
            }
            Image(painterResource(icon),null,Modifier.size(86.dp),contentScale=ContentScale.Fit)
        }
    }
}
@Composable private fun ExamPill04(s:NativeUiState){
    Surface(color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(28.dp),border=BorderStroke(1.dp,uEdge)){
        Row(Modifier.fillMaxWidth().padding(12.dp),verticalAlignment=Alignment.CenterVertically){
            Icon(Icons.Default.TrackChanges,null,tint=uBlue)
            Spacer(Modifier.width(7.dp))
            Text(L("Target Exam"),color=uNavy,fontSize=12.sp,fontWeight=FontWeight.SemiBold)
            Spacer(Modifier.weight(1f))
            Text(s.examName.ifBlank{L("Exam not selected")},color=uBlue,
                fontSize=12.sp,fontWeight=FontWeight.Bold,maxLines=1,
                overflow=TextOverflow.Ellipsis)
        }
    }
}
private fun number04(data:JSONObject,vararg keys:String):Float?{
    for(k in keys){if(data.has(k)&&!data.isNull(k)){
        val n=data.opt(k)?.toString()?.toFloatOrNull()
        if(n!=null && n.isFinite())return n
    }}
    return null
}
private fun value04(data:JSONObject,vararg keys:String):String? {
    for(k in keys)if(data.has(k)&&!data.isNull(k)){
        val v=data.opt(k)?.toString()?.trim().orEmpty();if(v.isNotEmpty())return v
    }
    return null
}
private fun pct04(data:JSONObject,vararg keys:String):Float?=number04(data,*keys)?.takeIf{it in 0f..100f}
private fun bps04(data:JSONObject,key:String):Float?=number04(data,key)?.div(100f)?.takeIf{it in 0f..100f}
private fun display04(data:JSONObject,vararg keys:String):String=value04(data,*keys) ?: "—"

/** Screen 13 — Published leaderboard only. Region scopes that backend does not supply are not invented. */
@Composable internal fun UI04Leaderboard(s:NativeUiState,vm:NativeViewModel,
                                       presentation:ScreenPresentation?=null){
    val rows=s.leaderboardRows
    val summary=s.payload
    var topOnly by remember{mutableStateOf(false)}
    Frame04 {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("rank") {
                Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                    Metric04(learningLabel04(s.locale,"My Rank","मेरी रैंक"),display04(summary,"your_rank"),Icons.Default.EmojiEvents,uBlue,Modifier.weight(1f))
                    Metric04(learningLabel04(s.locale,L("Percentile"),"प्रतिशतक"),value04(summary,"your_percentile_pct")?.plus("%") ?: "—",
                        Icons.AutoMirrored.Filled.TrendingUp,uGreen,Modifier.weight(1f))
                    Metric04(learningLabel04(s.locale,"Participants","प्रतिभागी"),display04(summary,"total_participants","participants","total"),
                        Icons.Default.Groups,uPurple,Modifier.weight(1f))
                }
            },
            NativeFunctionalSlot("leaders") {
                if(rows.isEmpty())Card04{
                    Heading04(learningLabel04(s.locale,"Official Rankings","आधिकारिक रैंकिंग"),Icons.Default.EmojiEvents)
                    Text("Leaderboard अभी प्रकाशित नहीं है या इस टेस्ट में कोई पात्र Entry उपलब्ध नहीं है।",
                        color=uMuted,fontSize=13.sp)
                    Secondary04("Refresh leaderboard"){vm.load(Page.LEADERBOARD)}
                } else {
                    val medal=rows.filter {it.optInt("rank",0) in 1..3}.sortedBy{it.optInt("rank")}
                    if(medal.isNotEmpty())Card04{
                        Heading04(learningLabel04(s.locale,"Top Performers","शीर्ष प्रदर्शन"),Icons.Default.EmojiEvents)
                        Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                            medal.forEach {p->
                                Column(Modifier.weight(1f).background(
                                    MaterialTheme.colorScheme.surfaceVariant,
                                    RoundedCornerShape(17.dp)).padding(9.dp),
                                    horizontalAlignment=Alignment.CenterHorizontally){
                                    Icon(Icons.Default.EmojiEvents,null,tint=when(p.optInt("rank")){
                                        1->Color(0xFFF0A400);2->Color(0xFF8292AE);else->Color(0xFFC88A53)},
                                        modifier=Modifier.size(29.dp))
                                    Text("#${p.optInt("rank")}",fontWeight=FontWeight.ExtraBold,fontSize=19.sp,color=uNavy)
                                    Text(p.string("student_label"),fontWeight=FontWeight.Bold,fontSize=11.sp,
                                        color=uNavy,maxLines=1,overflow=TextOverflow.Ellipsis)
                                    Text(display04(p,"score"),fontSize=12.sp,color=uBlue)
                                }
                            }
                        }
                    }
                    Card04{
                        Heading04(learningLabel04(s.locale,"Published Ranking List","प्रकाशित रैंकिंग सूची"),Icons.Default.Leaderboard)
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceBetween,
                            verticalAlignment=Alignment.CenterVertically){
                            Text("${rows.size} participants",color=uMuted,fontSize=12.sp)
                            FilterChip(selected=topOnly,onClick={topOnly=!topOnly},label={Text("Top 10")})
                        }
                        rows.filter{!topOnly || it.optInt("rank") in 1..10}.forEach{p->
                            Row(Modifier.fillMaxWidth().padding(vertical=7.dp),verticalAlignment=Alignment.CenterVertically,
                                horizontalArrangement=Arrangement.spacedBy(7.dp)){
                                Tag04("#${p.optInt("rank")}",if(p.optBoolean("is_you"))uGreen else uBlue)
                                Text(p.string("student_label"),Modifier.weight(1f),fontSize=13.sp,
                                    fontWeight=FontWeight.SemiBold,color=uNavy,maxLines=1)
                                Text(display04(p,"score"),color=uBlue,fontWeight=FontWeight.Bold,fontSize=13.sp)
                            }
                            HorizontalDivider(color=uEdge)
                        }
                    }
                }
            },
            NativeFunctionalSlot("filters"){
                if(s.nextLeaderboardPage!=null) Primary04("Load more published rankings",!s.busy,
                    modifier=Modifier.fillMaxWidth()){vm.loadMoreLeaderboard()}
            }
        ))
    }
}

/** Screen 14 — bilingual result history built only from the attempts/result APIs. */
private fun historyAccuracy04(record:JSONObject):Float?{
    val summary=record.obj("result_summary")
    val raw=summary.optDouble("accuracy_pct",record.optDouble("accuracy_pct",Double.NaN))
    if(raw.isFinite()&&raw in 0.0..100.0)return raw.toFloat()
    val score=summary.optDouble("score",record.optDouble("score",Double.NaN))
    val maximum=summary.optDouble("maximum_score",record.optDouble("maximum_score",Double.NaN))
    return if(score.isFinite()&&maximum.isFinite()&&maximum>0) (100.0*score/maximum).toFloat().coerceIn(0f,100f) else null
}
private fun historyScore04(record:JSONObject):Float?{
    val summary=record.obj("result_summary")
    val score=summary.optDouble("score",record.optDouble("score",Double.NaN))
    return score.takeIf{it.isFinite()}?.toFloat()
}
private fun historyEpoch04(raw:String):Long?{
    if(raw.isBlank())return null
    val normalized=raw.trim().replace(' ','T')
    return runCatching{java.time.Instant.parse(normalized).toEpochMilli()}.getOrNull()
        ?:runCatching{java.time.OffsetDateTime.parse(normalized).toInstant().toEpochMilli()}.getOrNull()
        ?:runCatching{java.time.LocalDateTime.parse(normalized).atZone(java.time.ZoneId.of("Asia/Kolkata")).toInstant().toEpochMilli()}.getOrNull()
}

@Composable private fun UI04HistoryMenu(label:String,value:String,options:List<Pair<String,String>>,modifier:Modifier=Modifier,onSelect:(String)->Unit){
    var expanded by remember{mutableStateOf(false)}
    Box(modifier){
        Surface(shape=RoundedCornerShape(18.dp),color=MaterialTheme.colorScheme.surface,
            border=BorderStroke(1.dp,uEdge),modifier=Modifier.fillMaxWidth().clickable{expanded=true}){
            Row(Modifier.heightIn(min=48.dp).padding(horizontal=9.dp,vertical=7.dp),
                verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(5.dp)){
                Text(label,color=uMuted,fontSize=10.sp,fontWeight=FontWeight.SemiBold,maxLines=1)
                Text(options.firstOrNull{it.first==value}?.second.orEmpty(),Modifier.weight(1f),
                    color=uNavy,fontSize=11.sp,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
                Icon(Icons.Default.ExpandMore,null,tint=uBlue,modifier=Modifier.size(18.dp))
            }
        }
        DropdownMenu(expanded=expanded,onDismissRequest={expanded=false}){
            options.forEach{(key,title)->DropdownMenuItem(text={Text(title)},onClick={expanded=false;onSelect(key)})}
        }
    }
}

@Composable private fun UI04HistoryTrend(values:List<Float>,locale:String,scoreChange:Float?){
    if(values.size<2)return
    val trendBlue=uBlue
    Card04{
        Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=Arrangement.spacedBy(8.dp)){
            Icon(Icons.Default.BarChart,null,tint=uBlue,modifier=Modifier.size(24.dp))
            Text(learningLabel04(locale,"Your Progress (Last 5 Tests)","आपकी प्रगति (पिछले 5 टेस्ट)"),
                Modifier.weight(1f),color=uNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp)
            val delta=scoreChange?:values.last()-values.first()
            Tag04("${if(delta>0)"+" else ""}${delta.roundToInt()} ${learningLabel04(locale,"pts","अंक")}",if(delta<0)uRed else uGreen)
        }
        Canvas(Modifier.fillMaxWidth().height(130.dp)){
            val left=18.dp.toPx();val right=size.width-8.dp.toPx();val top=12.dp.toPx();val bottom=size.height-10.dp.toPx()
            for(i in 0..4){val y=top+(bottom-top)*i/4f;drawLine(Color(0xFFDDE8FA),Offset(left,y),Offset(right,y),1.dp.toPx())}
            val pts=values.mapIndexed{index,value->Offset(left+(right-left)*index/(values.size-1),bottom-(bottom-top)*value.coerceIn(0f,100f)/100f)}
            val area=androidx.compose.ui.graphics.Path().apply{moveTo(pts.first().x,bottom);pts.forEach{lineTo(it.x,it.y)};lineTo(pts.last().x,bottom);close()}
            drawPath(area,trendBlue.copy(alpha=.13f))
            val line=androidx.compose.ui.graphics.Path().apply{pts.forEachIndexed{index,p->if(index==0)moveTo(p.x,p.y)else lineTo(p.x,p.y)}}
            drawPath(line,trendBlue,style=Stroke(width=3.dp.toPx(),cap=androidx.compose.ui.graphics.StrokeCap.Round))
            pts.forEach{drawCircle(Color.White,5.dp.toPx(),it);drawCircle(trendBlue,3.dp.toPx(),it)}
        }
        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceBetween){
            values.forEachIndexed{index,value->Column(horizontalAlignment=Alignment.CenterHorizontally){
                Text("${value.roundToInt()}%",color=uNavy,fontSize=10.sp,fontWeight=FontWeight.Bold)
                Text("${learningLabel04(locale,"Test","टेस्ट")} ${index+1}",color=uMuted,fontSize=9.sp)
            }}
        }
    }
}

@Composable internal fun UI04History(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                   presentation:ScreenPresentation?=null){
    val records=s.historyRows
    var type by remember{mutableStateOf("all")}
    var days by remember{mutableStateOf("30")}
    var newestFirst by remember{mutableStateOf(true)}
    val now=System.currentTimeMillis()
    val cutoff=if(days=="all")0L else now-(days.toLongOrNull()?:30L)*86_400_000L
    val typed=records.filter{type=="all"||(type=="live"&&it.string("test_type")=="live")||(type=="mock"&&it.string("test_type")!="live")}
    val selected=typed.filter{row->val epoch=historyEpoch04(row.string("started_at"));cutoff==0L||(epoch!=null&&epoch>=cutoff)}
        .sortedBy{historyEpoch04(it.string("started_at"))?:0L}
        .let{rows->if(newestFirst)rows.reversed() else rows}
    val summaryRows=s.historySummaryRows
    val periodSummary=summaryRows.orEmpty().filter{row->val epoch=historyEpoch04(row.string("started_at"));cutoff==0L||(epoch!=null&&epoch>=cutoff)}
    val summaryForType=periodSummary.filter{type=="all"||(type=="live"&&it.string("test_type")=="live")||(type=="mock"&&it.string("test_type")!="live")}
    val released=summaryForType.filter{it.string("result_status")=="released"}
    val allReleasedForType=summaryRows.orEmpty().filter{it.string("result_status")=="released"&&
        (type=="all"||(type=="live"&&it.string("test_type")=="live")||(type=="mock"&&it.string("test_type")!="live"))}
    val scored=released.mapNotNull{row->historyAccuracy04(row)?.let{row to it}}
    val average=scored.map{it.second}.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val best=scored.maxByOrNull{it.second}
    val trend=scored.sortedBy{historyEpoch04(it.first.string("started_at"))?:0L}.takeLast(5).map{it.second}
    val recentScores=scored.sortedBy{historyEpoch04(it.first.string("started_at"))?:0L}.takeLast(5).mapNotNull{historyScore04(it.first)}
    val accuracyChanges=trend.zipWithNext{a,b->b-a}
    val averageImprovement=accuracyChanges.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val totalScoreChange=recentScores.takeIf{it.size>=2}?.let{it.last()-it.first()}
    val totalLabel=if(s.historyExamScope=="all")learningLabel04(s.locale,"All exams","सभी परीक्षाएँ")
        else s.examName.ifBlank{learningLabel04(s.locale,"Target exam","लक्षित परीक्षा")}
    Frame04{
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("filters"){
                BoxWithConstraints(Modifier.fillMaxWidth()){
                    val columns=if(maxWidth<520.dp)2 else 4
                    val stats=listOf(
                        Triple(learningLabel04(s.locale,"Total Tests","कुल टेस्ट"),summaryRows?.let{summaryForType.size.toString()}?:"—",Icons.AutoMirrored.Filled.Assignment to uBlue),
                        Triple(learningLabel04(s.locale,"Average Score","औसत स्कोर"),average?.let{"${it.roundToInt()}%"}?:"—",Icons.Default.TrackChanges to uGreen),
                        Triple(learningLabel04(s.locale,"Best Score","सर्वश्रेष्ठ स्कोर"),best?.first?.obj("result_summary")?.let{summary->
                            val score=value04(summary,"score");val max=value04(summary,"maximum_score");if(score!=null&&max!=null)"$score/$max" else "${best.second.roundToInt()}%"
                        }?:"—",Icons.Default.EmojiEvents to uOrange),
                        Triple(learningLabel04(s.locale,"Average Improvement","औसत सुधार"),averageImprovement?.let{"${if(it>0)"+" else ""}${it.roundToInt()}%"}?:"—",Icons.AutoMirrored.Filled.TrendingUp to uPurple))
                    Column(verticalArrangement=Arrangement.spacedBy(8.dp)){
                        stats.chunked(columns).forEach{row->Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                            row.forEach{(label,value,style)->Metric04(label,value,style.first,style.second,Modifier.weight(1f))}
                            repeat(columns-row.size){Spacer(Modifier.weight(1f))}
                        }}
                    }
                }
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),horizontalArrangement=Arrangement.spacedBy(6.dp)){
                    listOf(Triple("all",learningLabel04(s.locale,"All Tests","सभी टेस्ट"),periodSummary.size),
                        Triple("mock",learningLabel04(s.locale,"Mock Test","मॉक टेस्ट"),periodSummary.count{it.string("test_type")!="live"}),
                        Triple("live",learningLabel04(s.locale,"Live Test","लाइव टेस्ट"),periodSummary.count{it.string("test_type")=="live"})).forEach{(key,label,count)->
                        FilterChip(selected=type==key,onClick={type=key},label={Text(if(summaryRows==null)label else "$label ($count)",maxLines=1)})
                    }
                }
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    UI04HistoryMenu(learningLabel04(s.locale,"Exam","परीक्षा"),s.historyExamScope,
                        listOf("current" to totalLabel,"all" to learningLabel04(s.locale,"All exams","सभी परीक्षाएँ")),Modifier.weight(1f),vm::filterHistoryExamScope)
                    UI04HistoryMenu(learningLabel04(s.locale,"Period","अवधि"),days,
                        listOf("7" to learningLabel04(s.locale,"Last 7 days","पिछले 7 दिन"),
                            "30" to learningLabel04(s.locale,"Last 30 days","पिछले 30 दिन"),
                            "90" to learningLabel04(s.locale,"Last 90 days","पिछले 90 दिन"),
                            "all" to learningLabel04(s.locale,"All time","सभी समय"))){days=it}
                }
                if(trend.size>=2)UI04HistoryTrend(trend,s.locale,totalScoreChange) else Card04{
                    Heading04(learningLabel04(s.locale,"Your Progress","आपकी प्रगति"),Icons.Default.BarChart)
                    Text(learningLabel04(s.locale,"At least two released results are needed to show a trend.",
                        "प्रगति दिखाने के लिए कम से कम दो जारी परिणाम चाहिए।"),color=uMuted,fontSize=12.sp)
                }
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){
                    Heading04(learningLabel04(s.locale,"Test Attempt List","टेस्ट प्रयास सूची"),Icons.AutoMirrored.Filled.Assignment)
                    Spacer(Modifier.weight(1f))
                    TextButton(onClick={newestFirst=!newestFirst}){
                        Icon(if(newestFirst)Icons.Default.ArrowDownward else Icons.Default.ArrowUpward,null,modifier=Modifier.size(17.dp))
                        Text(learningLabel04(s.locale,if(newestFirst)"Newest first" else "Oldest first",
                            if(newestFirst)"नवीनतम पहले" else "पुराने पहले"),fontSize=10.sp,maxLines=1)
                    }
                }
                Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),horizontalArrangement=Arrangement.spacedBy(6.dp),
                    verticalAlignment=Alignment.CenterVertically){
                    listOf("all" to learningLabel04(s.locale,"All status","सभी स्थिति"),
                        "in_progress" to learningLabel04(s.locale,"In progress","जारी"),
                        "completed" to learningLabel04(s.locale,"Completed","पूरे हुए")).forEach{(key,label)->
                        FilterChip(selected=s.historyFilter==key,onClick={vm.filterHistory(key)},enabled=!s.busy,label={Text(label)})
                    }
                    Secondary04(learningLabel04(s.locale,"Refresh","रीफ्रेश")){vm.load(Page.HISTORY)}
                }
            },
            NativeFunctionalSlot("empty_state"){
                if(selected.isEmpty())Card04{
                    Text(learningLabel04(s.locale,"No test attempts match these filters.",
                        "इन फ़िल्टर में कोई टेस्ट प्रयास नहीं मिला।"),color=uMuted,fontSize=13.sp)
                    Secondary04(learningLabel04(s.locale,"Refresh history","इतिहास रीफ्रेश करें")){vm.load(Page.HISTORY)}
                }
            },
            NativeFunctionalSlot("attempts"){
                selected.forEach{item->
                    val id=item.long("attempt_id").takeIf{it>0}?:item.long("id")
                    val status=item.string("status");val resumable=status in setOf("active","paused")
                    val live=item.string("test_type")=="live";val summary=item.obj("result_summary")
                    val pct=historyAccuracy04(item)
                    val currentTime=historyEpoch04(item.string("started_at"))
                    val prev=allReleasedForType.filter{it.long("attempt_id")!=id&&currentTime!=null&&
                        (historyEpoch04(it.string("started_at"))?:Long.MAX_VALUE)<currentTime}
                        .maxByOrNull{historyEpoch04(it.string("started_at"))?:Long.MIN_VALUE}
                    val currentScore=historyScore04(item)
                    val delta=if(currentScore!=null&&prev!=null)currentScore-(historyScore04(prev)?:currentScore) else null
                    val state=when(status){"active"->learningLabel04(s.locale,"In progress","जारी");"paused"->learningLabel04(s.locale,"Paused","रुका हुआ");
                        "submitted","auto_submitted"->learningLabel04(s.locale,"Completed","पूरा हुआ");else->learningLabel04(s.locale,"Recorded","दर्ज")}
                    Card04{
                        Row(verticalAlignment=Alignment.Top,horizontalArrangement=Arrangement.spacedBy(10.dp)){
                            Surface(shape=RoundedCornerShape(14.dp),color=if(live)uPurple.copy(alpha=.1f) else uOrange.copy(alpha=.1f)){
                                Icon(if(live)Icons.Default.WifiTethering else Icons.Default.Layers,null,
                                    tint=if(live)uPurple else uOrange,modifier=Modifier.padding(10.dp).size(24.dp))
                            }
                            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)){
                                Text(item.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Test attempt #$id","टेस्ट प्रयास #$id")},
                                    color=uNavy,fontWeight=FontWeight.ExtraBold,fontSize=14.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
                                Row(horizontalArrangement=Arrangement.spacedBy(6.dp),verticalAlignment=Alignment.CenterVertically){
                                    Tag04(if(live)learningLabel04(s.locale,"LIVE","लाइव") else learningLabel04(s.locale,"MOCK","मॉक"),if(live)uPurple else uBlue)
                                    Text(item.string(if(s.locale=="en")"exam_name_en" else "exam_name_hi").ifBlank{item.string("exam_name").ifBlank{totalLabel}},color=uMuted,fontSize=10.sp,
                                        maxLines=1,overflow=TextOverflow.Ellipsis)
                                }
                                Text(displayDateTime(item.string("started_at"),learningLabel04(s.locale,"Date unavailable","तारीख उपलब्ध नहीं")),
                                    color=uMuted,fontSize=10.sp)
                                Row(horizontalArrangement=Arrangement.spacedBy(12.dp),verticalAlignment=Alignment.CenterVertically){
                                    Text(if(pct==null)learningLabel04(s.locale,"Score unavailable","स्कोर उपलब्ध नहीं") else
                                        "${value04(summary,"score")?:"—"}/${value04(summary,"maximum_score")?:"—"}",
                                        color=uNavy,fontSize=17.sp,fontWeight=FontWeight.ExtraBold)
                                    Text("${learningLabel04(s.locale,"Accuracy","सटीकता")} ${pct?.let{"${it.roundToInt()}%"}?:"—"}",
                                        color=uMuted,fontSize=11.sp)
                                    if(delta!=null)Tag04("${if(delta>0)"+" else ""}${delta.roundToInt()} ${learningLabel04(s.locale,"pts","अंक")}",if(delta<0)uRed else uGreen)
                                }
                                Tag04(state,if(resumable)uOrange else uGreen)
                            }
                        }
                        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                            if(resumable)Primary04(learningLabel04(s.locale,"Resume Test","टेस्ट फिर शुरू करें"),
                                enabled=!s.busy&&id>0,modifier=Modifier.weight(1f)){vm.resume(SessionKind.MOCK,id){go(Page.PLAYER)}}
                            else if(item.string("result_status")=="released"){
                                Primary04(learningLabel04(s.locale,"View Result","परिणाम देखें"),enabled=!s.busy&&id>0,
                                    modifier=Modifier.weight(1f)){vm.openFinishedAttempt(id){go(Page.RESULT)}}
                                Secondary04(learningLabel04(s.locale,"Answer Review","उत्तर समीक्षा"),modifier=Modifier.weight(1f)){
                                    vm.openFinishedAttempt(id){go(Page.REVIEW)}
                                }
                            }
                        }
                    }
                }
                if(s.nextHistoryPage!=null)Primary04(learningLabel04(s.locale,"Load more attempts","और टेस्ट देखें"),!s.busy,Modifier.fillMaxWidth()){
                    vm.loadMoreHistory()
                }
            }
        ))
    }
}

/** Screen 15 — classifications depend solely on server evidence; never infer verified weakness. */
@Composable internal fun UI04Weakness(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                    presentation:ScreenPresentation?=null){
    val data=s.payload.obj("data")
    val profiles=data.array("profiles").objects()
    val requirements=data.obj("evidence_requirements")
    val minimumQuestions=requirements.optInt("independent_questions",6).coerceAtLeast(1)
    val minimumTests=requirements.optInt("distinct_tests",2).coerceAtLeast(1)
    val extrasVm:UI04WeaknessDashboardDataViewModel=androidx.hilt.navigation.compose.hiltViewModel()
    val extras by extrasVm.data.collectAsState()
    val verifiedWeak=profiles.filter{it.string("evidence_status")=="sufficient" &&
        it.string("severity") in setOf("critical","high","moderate")}
    val status=s.payload.string("status")
    val locked=data.optBoolean("upgrade_required",false)
    LaunchedEffect(s.examSlug,s.me.string("id"),status,locked){
        if(status=="ready"&&!locked)extrasVm.refresh(s.examSlug,s.me.string("id").ifBlank{s.me.string("mobile")},force=true)
        else extrasVm.invalidate()
    }
    var selectedTab by remember(s.examId){mutableStateOf("subjects")}
    val assessed=profiles.filter{it.string("evidence_status")=="sufficient"}
    val overall=assessed.mapNotNull{bps04(it,"mastery_bps")}.takeIf{it.isNotEmpty()}
        ?.average()?.toFloat()
    val confidence=assessed.mapNotNull{bps04(it,"confidence_bps")}.takeIf{it.isNotEmpty()}
        ?.average()?.toFloat()
    val recovery=extras.recovery
    val recovered=recovery?.array("concepts")?.objects()?.count{it.string("recovery_status")=="verified"}
    val questionCount=extras.practiceInput?.obj("data")?.optInt("default_question_count")?.takeIf{it>0}
    val priorities=extras.priorities?.obj("data")?.array("priorities")?.objects()?.take(6)
        ?:profiles.filter{it.string("severity")!="strong"}.take(6)
    val subjectRows=data.array(if(locked)"weak_subject_preview" else "subjects").objects()
    Frame04{
        UI04WeaknessExamSelector(s,vm)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("weak_topics"){
                Card04{
                    if(status!="ready"){
                        Heading04(learningLabel04(s.locale,"Your Current Preparation","आपकी वर्तमान तैयारी"),Icons.Default.TrackChanges)
                        Tag04(if(status=="refresh_required")learningLabel04(s.locale,"Analysis update in progress","विश्लेषण अपडेट हो रहा है")
                            else learningLabel04(s.locale,"Analysis is being prepared","विश्लेषण तैयार हो रहा है"),uBlue)
                        Text(if(status=="refresh_required")learningLabel04(s.locale,
                            "Your verified evidence is being refreshed. Please check back shortly.",
                            "आपका सत्यापित प्रमाण अपडेट हो रहा है। थोड़ी देर बाद फिर देखें।")
                            else learningLabel04(s.locale,"Complete more verified tests to build your exam analysis.",
                                "परीक्षा विश्लेषण तैयार करने के लिए और सत्यापित टेस्ट पूरे करें।"),color=uMuted,fontSize=12.sp)
                    }else if(locked){
                        Heading04(learningLabel04(s.locale,"Your Current Preparation","आपकी वर्तमान तैयारी"),Icons.Default.TrackChanges)
                        Tag04(learningLabel04(s.locale,"Detailed analysis is a Premium feature","विस्तृत विश्लेषण Premium सुविधा है"),uPurple)
                        subjectRows.firstOrNull()?.let{sub->
                            val accuracy=pct04(sub,"accuracy_pct")
                            Text(learningLabel04(s.locale,"Allowed subject preview","उपलब्ध विषय प्रीव्यू"),color=uNavy,fontWeight=FontWeight.Bold,fontSize=13.sp)
                            Row(verticalAlignment=Alignment.CenterVertically){
                                Text(sub.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Subject","विषय")},
                                    Modifier.weight(1f),color=uNavy,fontWeight=FontWeight.SemiBold,maxLines=2,overflow=TextOverflow.Ellipsis)
                                Text(accuracy?.let{"${it.roundToInt()}%"}?:"—",color=uBlue,fontWeight=FontWeight.ExtraBold)
                            }
                            UI04WeaknessTrack(accuracy,if(accuracy!=null&&accuracy<50f)uRed else uGreen,s.locale)
                        }
                        Text(learningLabel04(s.locale,"Unlock concept priorities, evidence details and personalized practice.",
                            "टॉपिक प्राथमिकताएँ, प्रमाण का विवरण और व्यक्तिगत अभ्यास अनलॉक करें।"),color=uMuted,fontSize=12.sp)
                    }else{
                        BoxWithConstraints(Modifier.fillMaxWidth()){
                            val compact=maxWidth<470.dp
                            Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                                horizontalArrangement=Arrangement.spacedBy(if(compact)10.dp else 18.dp)){
                                Donut04(overall,learningLabel04(s.locale,"Assessed mastery","आकलित महारत"),uGreen,
                                    Modifier.size(if(compact)98.dp else 126.dp))
                                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(7.dp)){
                                    Heading04(learningLabel04(s.locale,"Your Current Preparation","आपकी वर्तमान तैयारी"),Icons.Default.TrackChanges)
                                    Tag04(when{overall==null->learningLabel04(s.locale,"More evidence needed","और प्रमाण चाहिए")
                                        overall<65f->learningLabel04(s.locale,"Improvement needed","सुधार की आवश्यकता है")
                                        else->learningLabel04(s.locale,"Keep improving","अभ्यास जारी रखें")},
                                        if(overall==null)uBlue else if(overall<65f)uOrange else uGreen)
                                    UI04WeaknessTrack(overall,if(overall!=null&&overall<65f)uOrange else uGreen,s.locale)
                                    Text(learningLabel04(s.locale,"Only concepts with sufficient verified evidence are included.",
                                        "इसमें केवल पर्याप्त सत्यापित प्रमाण वाले टॉपिक शामिल हैं।"),color=uMuted,fontSize=10.sp)
                                }
                                if(!compact)Image(painterResource(R.drawable.weakness_checklist),null,
                                    Modifier.size(96.dp,112.dp),contentScale=ContentScale.Fit)
                            }
                        }
                        BoxWithConstraints(Modifier.fillMaxWidth()){
                            val stats=listOf(
                                Triple(learningLabel04(s.locale,"Verified weak topics","सत्यापित कमजोर टॉपिक"),verifiedWeak.size.toString(),Icons.Default.TrackChanges to uRed),
                                Triple(learningLabel04(s.locale,"Recovered","सुधार सत्यापित"),recovered?.toString()?:"—",Icons.Default.VerifiedUser to uGreen),
                                Triple(learningLabel04(s.locale,"Evidence confidence","प्रमाण भरोसेमंद"),confidence?.let{"${it.roundToInt()}%"}?:"—",Icons.Default.Shield to uBlue),
                                Triple(learningLabel04(s.locale,"Recommended questions","सुझाए गए प्रश्न"),questionCount?.toString()?:"—",Icons.Default.TrackChanges to uPurple))
                            val columns=if(maxWidth<520.dp)2 else 4
                            Column(verticalArrangement=Arrangement.spacedBy(8.dp)){
                                stats.chunked(columns).forEach{row->Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                                    row.forEach{(label,value,style)->UI04WeaknessStat(label,value,style.first,style.second,Modifier.weight(1f))}
                                }}
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("evidence"){
                if(status=="ready"&&!locked){
                    Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement=Arrangement.spacedBy(7.dp)){
                        listOf("subjects" to learningLabel04(s.locale,"Subject analysis","विषयवार विश्लेषण"),
                            "topics" to learningLabel04(s.locale,"Weak topics","कमजोर टॉपिक"),
                            "recovery" to learningLabel04(s.locale,"Recovery progress","सुधार प्रगति")).forEach{(key,label)->
                            val selected=selectedTab==key
                            Surface(color=if(selected)uBlue else MaterialTheme.colorScheme.surface,
                                shape=RoundedCornerShape(24.dp),border=BorderStroke(1.dp,uBlue.copy(alpha=.35f)),
                                modifier=Modifier.clickable(role=androidx.compose.ui.semantics.Role.Tab){selectedTab=key}){
                                Row(Modifier.heightIn(min=44.dp).padding(horizontal=12.dp),
                                    verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(6.dp)){
                                    Icon(when(key){"subjects"->Icons.Default.BarChart;"topics"->Icons.AutoMirrored.Filled.MenuBook;else->Icons.Default.History},
                                        null,tint=if(selected)Color.White else uBlue,modifier=Modifier.size(17.dp))
                                    Text(label,color=if(selected)Color.White else uNavy,fontSize=11.sp,fontWeight=FontWeight.Bold)
                                }
                            }
                        }
                    }
                    when(selectedTab){
                        "topics"->UI04WeaknessTopics(priorities,s.locale,minimumQuestions,minimumTests,vm,go)
                        "recovery"->UI04WeaknessRecovery(recovery,s.locale,go)
                        else->BoxWithConstraints(Modifier.fillMaxWidth()){
                            if(maxWidth>=680.dp)Row(horizontalArrangement=Arrangement.spacedBy(12.dp),verticalAlignment=Alignment.Top){
                                UI04WeaknessSubjects(subjectRows,false,s.locale,Modifier.weight(1f))
                                UI04WeaknessTopics(priorities,s.locale,minimumQuestions,minimumTests,vm,go,Modifier.weight(1f))
                            }else Column(verticalArrangement=Arrangement.spacedBy(12.dp)){
                                UI04WeaknessSubjects(subjectRows,false,s.locale)
                                UI04WeaknessTopics(priorities,s.locale,minimumQuestions,minimumTests,vm,go)
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("practice_cta"){
                val first=priorities.firstOrNull()
                Card04{
                    Heading04(learningLabel04(s.locale,"Recommended Next Practice","आपके लिए अगला अभ्यास"),Icons.Default.EmojiObjects)
                    if(locked){
                        Text(learningLabel04(s.locale,"Unlock detailed weakness evidence and personalized practice.",
                            "विस्तृत कमजोरी प्रमाण और व्यक्तिगत अभ्यास अनलॉक करें।"),color=uMuted,fontSize=12.sp)
                        Primary04(learningLabel04(s.locale,"Unlock Premium","Premium अनलॉक करें"),modifier=Modifier.fillMaxWidth()){go(Page.PLANS)}
                    }else if(status!="ready"){
                        Text(learningLabel04(s.locale,"Use subject-wise practice while your verified analysis is being prepared.",
                            "सत्यापित विश्लेषण तैयार होने तक विषयवार अभ्यास करें।"),color=uMuted,fontSize=12.sp)
                        Primary04(learningLabel04(s.locale,"Open Subject-wise Practice","विषयवार अभ्यास खोलें"),modifier=Modifier.fillMaxWidth()){
                            vm.preparePractice("subject");go(Page.PRACTICE)
                        }
                    }else{
                        if(first!=null)Surface(color=uRed.copy(alpha=.08f),shape=RoundedCornerShape(15.dp),
                            border=BorderStroke(1.dp,uRed.copy(alpha=.18f))){
                            Row(Modifier.fillMaxWidth().padding(10.dp),verticalAlignment=Alignment.CenterVertically,
                                horizontalArrangement=Arrangement.spacedBy(9.dp)){
                                Icon(Icons.Default.TrackChanges,null,tint=uRed)
                                Column(Modifier.weight(1f)){
                                    Text(first.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Priority topic","प्राथमिक टॉपिक")},
                                        color=uNavy,fontWeight=FontWeight.Bold,maxLines=2,overflow=TextOverflow.Ellipsis)
                                    Text(studentEvidence04(first.string("evidence_status"),s.locale),color=uMuted,fontSize=10.sp)
                                }
                                Tag04(studentSeverity04(first.string("severity"),s.locale),uRed)
                            }
                        }
                        Text(learningLabel04(s.locale,"Practice with approved questions selected for your current evidence.",
                            "आपके वर्तमान प्रमाण के अनुसार चुने गए स्वीकृत प्रश्नों से अभ्यास करें।"),color=uMuted,fontSize=12.sp)
                        Primary04(learningLabel04(s.locale,"Start Practice According to Weakness","कमजोरी के अनुसार अभ्यास शुरू करें"),
                            modifier=Modifier.fillMaxWidth()){
                            first?.let{vm.preparePractice(if(it.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",
                                it.long("id").takeIf{id->id>0}?:it.long("concept_id"))} ?: vm.preparePractice("weakness")
                            go(Page.PRACTICE)
                        }
                    }
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                        Secondary04(learningLabel04(s.locale,"Detailed analysis","विस्तृत विश्लेषण"),Modifier.weight(1f)){go(Page.ANALYTICS)}
                        Secondary04(learningLabel04(s.locale,"Recovery progress","सुधार प्रगति"),Modifier.weight(1f)){go(Page.RECOVERY)}
                        Secondary04(learningLabel04(s.locale,"My recommendations","मेरी सिफारिशें"),Modifier.weight(1f)){
                            if(status=="ready")first?.let{vm.preparePractice(if(it.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",
                                it.long("id").takeIf{id->id>0}?:it.long("concept_id"))} else vm.preparePractice("subject")
                            go(Page.PRACTICE)
                        }
                    }
                }
            }
        ))
    }
}

@Composable private fun UI04WeaknessExamSelector(s:NativeUiState,vm:NativeViewModel){
    var expanded by remember{mutableStateOf(false)}
    Box{
        Surface(color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(28.dp),
            border=BorderStroke(1.dp,uEdge),modifier=Modifier.fillMaxWidth().clickable(role=androidx.compose.ui.semantics.Role.Button){expanded=true}){
            Row(Modifier.padding(horizontal=12.dp,vertical=11.dp),verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(7.dp)){
                Icon(Icons.Default.TrackChanges,null,tint=uBlue)
                Text(learningLabel04(s.locale,"Target Exam","लक्षित परीक्षा"),color=uNavy,fontSize=12.sp,fontWeight=FontWeight.SemiBold)
                Spacer(Modifier.weight(1f))
                Text(s.examName.ifBlank{learningLabel04(s.locale,"Select exam","परीक्षा चुनें")},
                    color=uBlue,fontSize=12.sp,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
                Icon(Icons.Default.ExpandMore,null,tint=uBlue)
            }
        }
        DropdownMenu(expanded=expanded,onDismissRequest={expanded=false}){
            if(s.exams.isEmpty())DropdownMenuItem(text={Text(learningLabel04(s.locale,"No exams available","परीक्षा उपलब्ध नहीं है"))},onClick={expanded=false})
            s.exams.forEach{exam->DropdownMenuItem(text={Text(exam.localizedName(s.locale).ifBlank{exam.slug})},
                onClick={expanded=false;vm.chooseExam(exam){vm.onPage(Page.WEAKNESS)}})}
        }
    }
}

@Composable private fun UI04WeaknessStat(label:String,value:String,icon:ImageVector,tint:Color,modifier:Modifier=Modifier){
    Surface(modifier=modifier.heightIn(min=82.dp),shape=RoundedCornerShape(17.dp),
        color=tint.copy(alpha=.065f),border=BorderStroke(1.dp,tint.copy(alpha=.18f))){
        Row(Modifier.fillMaxWidth().padding(horizontal=8.dp,vertical=9.dp),
            verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)){
            Icon(icon,null,tint=tint,modifier=Modifier.size(22.dp))
            Column(Modifier.weight(1f)){
                Text(value,color=uNavy,fontSize=19.sp,fontWeight=FontWeight.ExtraBold,maxLines=1)
                Text(label,color=uMuted,fontSize=9.sp,lineHeight=11.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
            }
        }
    }
}

@Composable private fun UI04WeaknessSubjects(rows:List<JSONObject>,locked:Boolean,locale:String,modifier:Modifier=Modifier){
    Card04(modifier){
        Heading04(learningLabel04(locale,"Subject-wise Mastery","विषयवार तैयारी"),Icons.Default.BarChart)
        if(rows.isEmpty())Text(learningLabel04(locale,"Subject results appear after enough verified evidence is available.",
            "पर्याप्त सत्यापित प्रमाण मिलने पर विषयवार परिणाम यहाँ दिखेंगे।"),color=uMuted,fontSize=12.sp)
        rows.take(if(locked)1 else 8).forEach{row->
            val score=if(locked)pct04(row,"accuracy_pct") else bps04(row,"mastery_bps")
            Column(verticalArrangement=Arrangement.spacedBy(5.dp)){
                Row(verticalAlignment=Alignment.CenterVertically){
                    Text(row.localizedName(locale).ifBlank{learningLabel04(locale,"Subject","विषय")},Modifier.weight(1f),
                        color=uNavy,fontWeight=FontWeight.Bold,fontSize=12.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
                    Text(score?.let{"${it.roundToInt()}%"}?:"—",color=uNavy,fontWeight=FontWeight.ExtraBold,fontSize=13.sp)
                }
                UI04WeaknessTrack(score,if(score!=null&&score<50f)uRed else uGreen,locale)
                if(!locked)Text(learningLabel04(locale,"Assessed ${row.optInt("assessed")}/${row.optInt("concepts")} concepts",
                    "आकलित ${row.optInt("assessed")}/${row.optInt("concepts")} टॉपिक"),color=uMuted,fontSize=9.sp)
            }
            if(row!=rows.take(if(locked)1 else 8).last())HorizontalDivider(color=uEdge)
        }
    }
}

@Composable private fun UI04WeaknessTopics(rows:List<JSONObject>,locale:String,minimumQuestions:Int,
    minimumTests:Int,vm:NativeViewModel,go:(Page)->Unit,modifier:Modifier=Modifier){
    Card04(modifier){
        Heading04(learningLabel04(locale,"Top Weak Topics","सबसे कमजोर टॉपिक"),Icons.Default.TrackChanges)
        if(rows.isEmpty())Text(learningLabel04(locale,"No verified weakness or evidence gap was found.",
            "कोई सत्यापित कमजोरी या प्रमाण की कमी नहीं मिली।"),color=uMuted,fontSize=12.sp)
        rows.forEachIndexed{index,p->
            val evidenceReady=p.string("evidence_status")=="sufficient"
            val mastery=if(evidenceReady)pct04(p,"mastery_pct","accuracy_pct")?:bps04(p,"mastery_bps") else null
            val id=p.long("id").takeIf{it>0}?:p.long("concept_id")
            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp))
                .clickable(enabled=id>0,role=androidx.compose.ui.semantics.Role.Button){vm.selectConcept(id);go(Page.CONCEPT)}
                .padding(vertical=5.dp),verticalArrangement=Arrangement.spacedBy(5.dp)){
                Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    Box(Modifier.size(25.dp).clip(CircleShape).background(uBlue.copy(alpha=.12f)),contentAlignment=Alignment.Center){
                        Text("${index+1}",color=uBlue,fontSize=11.sp,fontWeight=FontWeight.Bold)
                    }
                    Text(p.localizedName(locale).ifBlank{learningLabel04(locale,"Concept","टॉपिक")},
                        Modifier.weight(1f),color=uNavy,fontWeight=FontWeight.Bold,fontSize=12.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
                    Text(mastery?.let{"${it.roundToInt()}%"}?:"—",color=if(mastery!=null&&mastery<50f)uRed else uNavy,
                        fontWeight=FontWeight.ExtraBold,fontSize=13.sp)
                }
                UI04WeaknessTrack(mastery,if(mastery!=null&&mastery<50f)uRed else uOrange,locale,Modifier.padding(start=33.dp))
                Text(if(evidenceReady)studentSeverity04(p.string("severity"),locale)
                    else learningLabel04(locale,"More evidence needed","और प्रमाण चाहिए"),
                    Modifier.padding(start=33.dp),color=uMuted,fontSize=10.sp)
                if(!evidenceReady){
                    val q=p.optInt("independent_questions").coerceAtLeast(0).coerceAtMost(minimumQuestions)
                    val tests=p.optInt("distinct_tests").coerceAtLeast(0).coerceAtMost(minimumTests)
                    Text(learningLabel04(locale,"Evidence $q/$minimumQuestions questions · $tests/$minimumTests tests",
                        "प्रमाण $q/$minimumQuestions प्रश्न · $tests/$minimumTests टेस्ट"),
                        Modifier.padding(start=33.dp),color=uMuted,fontSize=9.sp)
                }
            }
            if(index<rows.lastIndex)HorizontalDivider(color=uEdge)
        }
    }
}

@Composable private fun UI04WeaknessTrack(value:Float?,color:Color,locale:String,modifier:Modifier=Modifier){
    if(value==null)Text(learningLabel04(locale,"Verified data not available","सत्यापित डेटा उपलब्ध नहीं"),
        modifier,color=uMuted,fontSize=10.sp)
    else Track04(value,color,modifier)
}

@Composable private fun UI04WeaknessRecovery(recovery:JSONObject?,locale:String,go:(Page)->Unit){
    Card04{
        Heading04(learningLabel04(locale,"Recovery Progress","सुधार की प्रगति"),Icons.Default.History)
        if(recovery==null){
            Text(learningLabel04(locale,"Recovery progress could not be loaded yet.","सुधार की प्रगति अभी लोड नहीं हो सकी।"),
                color=uMuted,fontSize=12.sp)
        }else{
            val rows=recovery.array("concepts").objects()
            val verified=rows.count{it.string("recovery_status")=="verified"}
            val due=recovery.array("due_revisions").length()
            val scheduled=recovery.array("scheduled_revisions").length()
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                UI04WeaknessStat(learningLabel04(locale,"Verified recoveries","सत्यापित सुधार"),verified.toString(),
                    Icons.Default.VerifiedUser,uGreen,Modifier.weight(1f))
                UI04WeaknessStat(learningLabel04(locale,"Tracked topics","ट्रैक किए टॉपिक"),
                    recovery.optInt("tracked_concepts").toString(),Icons.Default.TrackChanges,uBlue,Modifier.weight(1f))
            }
            Text(learningLabel04(locale,"Due now: $due · Upcoming: $scheduled",
                "आज बाकी: $due · आने वाले: $scheduled"),color=uMuted,fontSize=12.sp)
        }
        Primary04(learningLabel04(locale,"Open Recovery Progress","सुधार की प्रगति खोलें"),modifier=Modifier.fillMaxWidth()){go(Page.RECOVERY)}
    }
}

@Composable private fun WeaknessProfileRow04(p:JSONObject,locale:String,minimumQuestions:Int,
    minimumTests:Int,onOpen:(Long)->Unit){
    val id=p.long("id").takeIf{it>0}?:p.long("concept_id")
    val sufficient=p.string("evidence_status")=="sufficient"
    val severity=p.string("severity")
    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp))
        .clickable(enabled=id>0,role=Role.Button){onOpen(id)}.padding(vertical=6.dp),
        verticalArrangement=Arrangement.spacedBy(6.dp)){
        Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)){
            Text(p.localizedName(locale).ifBlank{"Concept #$id"},Modifier.weight(1f),color=uNavy,
                fontWeight=FontWeight.Bold,fontSize=13.sp,maxLines=2,overflow=TextOverflow.Ellipsis)
            Tag04(studentSeverity04(severity,locale),when(severity){
                "critical"->uRed;"high"->uOrange;"moderate"->uPurple;"strong"->uGreen;else->uBlue})
        }
        Text(studentEvidence04(p.string("evidence_status"),locale),color=uMuted,fontSize=11.sp)
        if(sufficient){
            val mastery=pct04(p,"mastery_pct","accuracy_pct") ?: bps04(p,"mastery_bps")
            Track04(mastery,if(mastery!=null && mastery<50f)uRed else uBlue)
        }else{
            val questions=p.optInt("independent_questions").coerceAtLeast(0)
            val tests=p.optInt("distinct_tests").coerceAtLeast(0)
            Text(if(locale=="hi")
                "प्रगति: ${questions.coerceAtMost(minimumQuestions)}/$minimumQuestions प्रश्न • ${tests.coerceAtMost(minimumTests)}/$minimumTests टेस्ट"
                else "Progress: ${questions.coerceAtMost(minimumQuestions)}/$minimumQuestions questions • ${tests.coerceAtMost(minimumTests)}/$minimumTests tests",
                color=uMuted,fontSize=10.sp)
            val progress=minOf(questions.toFloat()/minimumQuestions,tests.toFloat()/minimumTests)*100f
            Track04(progress,uBlue)
        }
    }
}

/** Screen 16 — evidence and recommendations are direct server fields, not claimed calculations. */
@Composable internal fun UI04Concept(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                   presentation:ScreenPresentation?=null){
    val data=s.payload.obj("data")
    val locked=data.optBoolean("details_locked")||s.payload.optBoolean("details_locked")
    val requirements=data.obj("evidence_requirements")
    val minimumQuestions=requirements.optInt("independent_questions",6).coerceAtLeast(1)
    val minimumTests=requirements.optInt("distinct_tests",2).coerceAtLeast(1)
    val p=data.obj("concept").takeIf{it.length()>0}
        ?:s.payload.obj("concept").takeIf{it.length()>0} ?: JSONObject()
    val confidence=bps04(p,"confidence_bps") ?: pct04(p,"confidence_pct")
    val mastery=pct04(p,"mastery_pct","accuracy_pct") ?: bps04(p,"mastery_bps")
    val evidenceReady=p.string("evidence_status")=="sufficient"
    Frame04{
        ExamPill04(s)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("concept"){
                Card04{
                    Heading04(learningLabel04(s.locale,"Concept Details","विषय विवरण"),Icons.Default.TrackChanges)
                    if(locked){
                        Text(learningLabel04(s.locale,"Detailed concept evidence and adaptive practice are Premium features.",
                            "विस्तृत टॉपिक प्रमाण और उसके अनुसार अभ्यास Premium में उपलब्ध हैं।"),color=uMuted)
                        Primary04(learningLabel04(s.locale,"Activate Premium","Premium सक्रिय करें"),modifier=Modifier.fillMaxWidth()){go(Page.PLANS)}
                    }else if(p.length()==0){
                        Text(learningLabel04(s.locale,"Concept details could not be loaded.","टॉपिक का विवरण लोड नहीं हो सका।"),color=uMuted)
                        Secondary04(learningLabel04(s.locale,L("Retry"),"दोबारा कोशिश करें")){vm.load(Page.CONCEPT)}
                    }else{
                        Text(p.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Concept","टॉपिक")},fontSize=22.sp,
                            fontWeight=FontWeight.ExtraBold,color=uNavy)
                        Tag04(studentSeverity04(p.string("severity"),s.locale),
                            if(evidenceReady)uRed else uBlue)
                        if(evidenceReady){
                            Row(verticalAlignment=Alignment.CenterVertically,
                                horizontalArrangement=Arrangement.spacedBy(16.dp)){
                                Donut04(mastery,learningLabel04(s.locale,"Assessed mastery","आकलित महारत"),uRed)
                                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(9.dp)){
                                    Text(learningLabel04(s.locale,"Current evidence","वर्तमान प्रमाण"),fontWeight=FontWeight.Bold,color=uNavy)
                                    Track04(mastery,uRed)
                                    Tag04("${learningLabel04(s.locale,"Confidence","विश्वसनीयता")}: ${confidence?.roundToInt()?.let{"$it%"} ?: "—"}",uGreen)
                                }
                            }
                        }else{
                            Text(if(s.locale=="hi")
                                "इस टॉपिक का आकलन दिखाने के लिए अभी पर्याप्त प्रमाण नहीं हैं।"
                                else "More answers are needed before mastery can be shown.",
                                color=uMuted,fontSize=12.sp)
                            val questions=p.optInt("independent_questions").coerceAtLeast(0)
                            val tests=p.optInt("distinct_tests").coerceAtLeast(0)
                            Text(learningLabel04(s.locale,
                                "Evidence progress: ${questions.coerceAtMost(minimumQuestions)}/$minimumQuestions independent questions · ${tests.coerceAtMost(minimumTests)}/$minimumTests tests",
                                "प्रमाण प्रगति: ${questions.coerceAtMost(minimumQuestions)}/$minimumQuestions स्वतंत्र प्रश्न · ${tests.coerceAtMost(minimumTests)}/$minimumTests टेस्ट"),
                                color=uMuted,fontSize=11.sp)
                        }
                    }
                }
            },
            NativeFunctionalSlot("evidence"){
                if(p.length()>0 && !locked){
                    Card04{
                        Heading04(learningLabel04(s.locale,"Verified Concept Evidence","सत्यापित विषय प्रमाण"),Icons.Default.Verified)
                        listOf("evidence_status" to learningLabel04(s.locale,"Evidence status","प्रमाण की स्थिति"),"trend" to learningLabel04(s.locale,"Recent trend","हाल का रुझान"),
                            "recommendation" to learningLabel04(s.locale,"Next recommended step","अगला सुझाव")).forEach{(key,label)->
                            val value=p.string(key)
                            if(value.isNotBlank())Row{
                                Text("$label: ",fontWeight=FontWeight.Bold,color=uNavy,fontSize=12.sp)
                                Text(studentEvidenceDetail04(key,value,s.locale),color=uMuted,fontSize=12.sp)
                            }
                        }
                        if(p.string("evidence_status").isBlank())
                            Text(learningLabel04(s.locale,"Evidence details are unavailable.","प्रमाण का विवरण उपलब्ध नहीं है।"),color=uMuted)
                        val evidenceRows=listOf(
                            "independent_questions" to learningLabel04(s.locale,"Independent questions","स्वतंत्र प्रश्न"),
                            "distinct_tests" to learningLabel04(s.locale,"Separate tests","अलग टेस्ट"),
                            "correct" to learningLabel04(s.locale,"Correct","सही"),
                            "wrong" to learningLabel04(s.locale,"Incorrect","गलत"),
                            "explicit_skip" to learningLabel04(s.locale,"Skipped","छोड़े"),
                            "visited_blank" to learningLabel04(s.locale,"Visited, unanswered","देखे, उत्तर नहीं दिया"),
                            "not_visited" to learningLabel04(s.locale,"Not visited","नहीं देखे"))
                        Column(verticalArrangement=Arrangement.spacedBy(5.dp)){
                            evidenceRows.forEach{(key,label)->
                                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)){
                                    Text(label,Modifier.weight(1f),color=uMuted,fontSize=12.sp)
                                    Text(p.optInt(key).coerceAtLeast(0).toString(),color=uNavy,fontWeight=FontWeight.Bold,fontSize=12.sp)
                                }
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("learning_cta"){
                if(!locked && p.length()>0)Card04{
                    Heading04(learningLabel04(s.locale,L("Your Next Step"),"आपका अगला कदम"),Icons.Default.EmojiObjects)
                    Text(learningLabel04(s.locale,"Practise this concept using the selected exam's approved questions.","चुनी हुई परीक्षा के स्वीकृत प्रश्नों से इस टॉपिक का अभ्यास करें।"),color=uMuted,fontSize=12.sp)
                    val mode=when{!evidenceReady->"coverage_gap";p.string("severity")=="strong"->"smart_mixed";else->"weakness"}
                    Primary04(learningLabel04(s.locale,L("Start Smart Practice"),"स्मार्ट अभ्यास शुरू करें"),modifier=Modifier.fillMaxWidth()){
                        vm.preparePractice(mode,p.long("id").takeIf{it>0}?:p.long("concept_id"));go(Page.PRACTICE)}
                    Secondary04(learningLabel04(s.locale,"Recovery Verification","रिकवरी सत्यापन"),Modifier.fillMaxWidth()){go(Page.RECOVERY)}
                }
            }
        ))
    }
}

/** Screen 18 — recovery starts use exactly the pre-existing verified API method. */
@Composable internal fun UI04Recovery(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                    presentation:ScreenPresentation?=null){
    val concepts=s.payload.array("concepts").objects()
    val requirements=s.payload.obj("requirements")
    val requiredCorrect=requirements.optInt("practice_correct",3).coerceAtLeast(1)
    val delayHours=requirements.optInt("delay_hours",24).coerceAtLeast(1)
    val eligible=concepts.filter{it.optBoolean("eligible_for_initial_recovery")}
    val candidates=concepts.filter{it.optBoolean("recovery_candidate")||it.optBoolean("recovery_tracked")}
    val dueRevisions=s.payload.array("due_revisions").objects()
    val tracked=concepts.count{it.optBoolean("recovery_tracked")}
    val recovered=concepts.count{it.optBoolean("recovery_tracked")&&it.string("recovery_status")=="verified"}
    val identified=concepts.count{it.optBoolean("recovery_candidate")}
    val practiced=concepts.count{it.optBoolean("recovery_candidate")&&it.optInt("practice_correct_unique")>=requiredCorrect}
    val needsPractice=candidates.count{it.string("eligibility_reason") in setOf("practice_needed","new_practice_needed")}
    val active=s.recoveryActive.takeIf{it.long("id")>0 && it.string("status")=="active"}
    var showAllConcepts by remember(concepts.size){mutableStateOf(false)}
    val visible=candidates.let{if(showAllConcepts)it else it.take(10)}
    Frame04{
        ExamPill04(s)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("progress"){
                Card04{
                    Heading04(learningLabel04(s.locale,"Recovery Journey","रिकवरी यात्रा"),Icons.Default.VerifiedUser)
                    Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                        Metric04(learningLabel04(s.locale,"Tracked","ट्रैक किए गए"),tracked.toString(),Icons.Default.Bookmark,uBlue,Modifier.weight(1f))
                        Metric04(learningLabel04(s.locale,"Ready to Verify","सत्यापन के लिए तैयार"),eligible.size.toString(),
                            Icons.Default.CheckCircle,uGreen,Modifier.weight(1f))
                        Metric04(learningLabel04(s.locale,"Need Practice","अभ्यास ज़रूरी"),needsPractice.toString(),Icons.Default.TrackChanges,
                            uOrange,Modifier.weight(1f))
                    }
                    Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceBetween){
                        listOf(
                            learningLabel04(s.locale,"Identified","पहचाने गए") to identified,
                            learningLabel04(s.locale,"Practised","अभ्यास") to practiced,
                            learningLabel04(s.locale,"Ready","तैयार") to eligible.size,
                            learningLabel04(s.locale,"Recovered","रिकवरी पूरी") to recovered).forEach{(label,count)->
                            Column(horizontalAlignment=Alignment.CenterHorizontally){
                                Tag04(count.toString(),if(count>0)uGreen else uMuted)
                                Text(label,color=uMuted,fontSize=10.sp)
                            }
                        }
                    }
                    if(active!=null)Primary04("${learningLabel04(s.locale,L("Resume"),"जारी रखें")} ${practiceMode04(active.string("mode"),s.locale)} #${active.long("id")}",
                        enabled=!s.busy,modifier=Modifier.fillMaxWidth()){
                        vm.resume(SessionKind.RECOVERY,active.long("id")){go(Page.PLAYER)}
                    }
                    if(concepts.isEmpty() && active==null){
                        Text(learningLabel04(s.locale,"No concepts are available for recovery yet.","Recovery के लिए अभी कोई योग्य टॉपिक उपलब्ध नहीं है।"),color=uMuted)
                        Secondary04(L("Refresh"),Modifier.fillMaxWidth()){vm.load(Page.RECOVERY)}
                    }
                }
            },
            NativeFunctionalSlot("recovery_cards"){
                Card04{
                    Heading04(learningLabel04(s.locale,"Concept Recovery Verification","विषय रिकवरी सत्यापन"),Icons.AutoMirrored.Filled.FactCheck)
                    if(candidates.isEmpty()){
                        Surface(color=uOrange.copy(alpha=.08f),shape=RoundedCornerShape(14.dp),
                            border=BorderStroke(1.dp,uOrange.copy(alpha=.22f))){
                            Column(Modifier.padding(12.dp),verticalArrangement=Arrangement.spacedBy(6.dp)){
                                Text(learningLabel04(s.locale,"No verified weak topics are eligible for recovery yet.","अभी कोई सत्यापित कमज़ोर टॉपिक recovery के योग्य नहीं है।"),
                                    color=uNavy,fontWeight=FontWeight.Bold,fontSize=13.sp)
                                Text(learningLabel04(s.locale,"Recovery requires verified weakness evidence first.","Recovery शुरू करने से पहले पर्याप्त सत्यापित कमजोरी प्रमाण चाहिए।"),
                                    color=uMuted,fontSize=11.sp,lineHeight=16.sp)
                            }
                        }
                    }
                    visible.forEach{c->
                        val id=c.long("concept_id")
                        Column(verticalArrangement=Arrangement.spacedBy(6.dp)){
                            Text(c.localizedName(s.locale).ifBlank{"Concept #$id"},
                                color=uNavy,fontWeight=FontWeight.Bold,fontSize=13.sp)
                            Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                                Tag04(recoveryDisplayStatus04(c,s.locale),
                                    if(c.optBoolean("eligible_for_initial_recovery"))uGreen else uBlue)
                                Tag04(studentSeverity04(c.string("severity"),s.locale),uOrange)
                            }
                            Text(recoveryEligibilityLabel04(c,s.locale,requiredCorrect,delayHours),color=uMuted,fontSize=11.sp)
                            c.string("earliest_initial_verification").takeIf{it.isNotBlank()&&c.string("eligibility_reason")=="delay_pending"}?.let{
                                Text("${learningLabel04(s.locale,"Available after","इसके बाद उपलब्ध")}: ${displayDateTime(it,"—")}",color=uMuted,fontSize=11.sp)
                            }
                            if(c.optBoolean("eligible_for_initial_recovery")&&active==null)
                                Primary04(learningLabel04(s.locale,"Start Recovery Verification","Recovery सत्यापन शुरू करें"),!s.busy && id>0,
                                    Modifier.fillMaxWidth()){
                                    vm.startRecovery(id,"recovery"){go(Page.PLAYER)}
                                }
                            else if(active!=null)Text(learningLabel04(s.locale,"Resume the active session before starting another.","दूसरी session शुरू करने से पहले active session resume करें।"),
                                color=uMuted,fontSize=11.sp)
                            else Text(learningLabel04(s.locale,"Follow the progress shown above; verification opens when requirements are met.","ऊपर दी गई प्रगति पूरी करें; शर्तें पूरी होने पर verification खुलेगा।"),
                                color=uMuted,fontSize=11.sp)
                        }
                        HorizontalDivider(color=uEdge)
                    }
                    if(candidates.size>10)Secondary04(
                        learningLabel04(s.locale,if(showAllConcepts)"Show fewer topics" else "Show all ${candidates.size} topics",
                            if(showAllConcepts)"कम टॉपिक दिखाएँ" else "सभी ${candidates.size} टॉपिक देखें"),Modifier.fillMaxWidth()){
                        showAllConcepts=!showAllConcepts
                    }
                }
            },
            NativeFunctionalSlot("due_revisions"){
                if(dueRevisions.isNotEmpty())Card04{
                    Heading04(learningLabel04(s.locale,"Due Revision Stages","बाकी दोहराव के चरण"),Icons.Default.EventAvailable)
                    dueRevisions.forEach{stage->
                        val conceptId=stage.long("concept_id")
                        Text(stage.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Concept #$conceptId","टॉपिक #$conceptId")},
                            color=uNavy,fontWeight=FontWeight.Bold,fontSize=13.sp)
                        Text("${learningLabel04(s.locale,"Day ${stage.optInt("day_offset")}","दिन ${stage.optInt("day_offset")}")} · ${displayDateTime(stage.string("due_at"),learningLabel04(s.locale,"Date unavailable","तारीख उपलब्ध नहीं"))}",
                            color=uMuted,fontSize=11.sp)
                        if(active==null)Primary04(learningLabel04(s.locale,"Start scheduled revision","निर्धारित दोहराव शुरू करें"),!s.busy&&conceptId>0,Modifier.fillMaxWidth()){
                            vm.startRecovery(conceptId,stage.string("mode").ifBlank{"revision"}){go(Page.PLAYER)}
                        }else Text(learningLabel04(s.locale,"Resume the active session first.","पहले active session resume करें।"),color=uMuted,fontSize=11.sp)
                        HorizontalDivider(color=uEdge)
                    }
                }
            },
            NativeFunctionalSlot("actions"){
                Secondary04(learningLabel04(s.locale,"Scheduled Revision","निर्धारित दोहराव"),Modifier.fillMaxWidth()){go(Page.REVISION)}
            }
        ))
    }
}

/** Screen 19 — revision counts and dates are from the due endpoint, not reference image. */
@Composable internal fun UI04Revision(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                    presentation:ScreenPresentation?=null){
    if(s.payload.optBoolean("upgrade_required",false)){
        Frame04 {
            ExamPill04(s)
            Hero04(learningLabel04(s.locale,L("Smart Revision"),"स्मार्ट दोहराव"),
                learningLabel04(s.locale,"Spaced revision is a Premium feature.","निर्धारित दोहराव Premium सुविधा है।"),
                R.drawable.ui04_calendar)
            Card04 {
                Heading04(learningLabel04(s.locale,L("Unlock Premium"),"प्रीमियम अनलॉक करें"),Icons.Default.Lock)
                Text(learningLabel04(s.locale,"Unlock scheduled revision stages and continue your learning plan.",
                    "निर्धारित दोहराव चरण खोलें और अपनी पढ़ाई जारी रखें।"),color=uMuted,fontSize=13.sp)
                Primary04(learningLabel04(s.locale,L("Unlock Premium"),"प्रीमियम अनलॉक करें"),true,Modifier.fillMaxWidth()){
                    go(Page.PLANS)
                }
            }
        }
        return
    }
    val due=s.payload.array("due").objects()
    val scheduled=s.payload.array("scheduled").objects().ifEmpty{due}
    val summary=s.payload.obj("revision_summary")
    val dueNow=scheduled.count{it.optBoolean("due_now",true)}
    val upcoming=scheduled.count{!it.optBoolean("due_now",true)}
    val completedStages=summary.optInt("completed_stages").coerceAtLeast(0)
    val trackedConcepts=summary.optInt("tracked_concepts",s.payload.optInt("tracked_concepts")).coerceAtLeast(0)
    val requirements=s.payload.obj("requirements")
    val revisionDays=requirements.optJSONArray("revision_days")?.let{array->
        (0 until array.length()).map{array.optInt(it)}.filter{it>0}
    }?.takeIf{it.isNotEmpty()}?:listOf(1,3,7,15)
    val active=s.recoveryActive.takeIf{it.long("id")>0&&it.string("status")=="active"}
    Frame04{
        ExamPill04(s)
        Hero04(learningLabel04(s.locale,L("Smart Revision"),"स्मार्ट दोहराव"),learningLabel04(s.locale,"See revisions due now and the next scheduled stage.","अभी बाकी दोहराव और अगला निर्धारित चरण देखें।"),R.drawable.ui04_calendar)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("progress"){
                Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                    Metric04(learningLabel04(s.locale,"Due now","अभी बाकी"),dueNow.toString(),Icons.Default.Today,uBlue,Modifier.weight(1f))
                    Metric04(learningLabel04(s.locale,"Upcoming","आगे निर्धारित"),upcoming.toString(),Icons.Default.Event,uOrange,Modifier.weight(1f))
                    Metric04(learningLabel04(s.locale,"Stages completed","पूरे चरण"),completedStages.toString(),Icons.Default.CheckCircle,uGreen,Modifier.weight(1f))
                }
                Text("${learningLabel04(s.locale,"Tracked concepts","ट्रैक किए टॉपिक")}: $trackedConcepts",color=uMuted,fontSize=11.sp)
                Card04{
                    Heading04(learningLabel04(s.locale,"Revision Readiness","दोहराव की तैयारी"),Icons.Default.EventAvailable)
                    Text(learningLabel04(s.locale,"Revision stages follow the server schedule: ${revisionDays.joinToString(" / ")} days.","दोहराव के चरण सर्वर शेड्यूल के अनुसार: ${revisionDays.joinToString(" / ")} दिन।"),
                        color=uMuted,fontSize=12.sp)
                    if(active!=null)Primary04("${learningLabel04(s.locale,L("Resume"),"जारी रखें")} ${practiceMode04(active.string("mode"),s.locale)} #${active.long("id")}",
                        enabled=!s.busy,modifier=Modifier.fillMaxWidth()){
                        vm.resume(SessionKind.RECOVERY,active.long("id")){go(Page.PLAYER)}
                    }
                    if(scheduled.isEmpty()){
                        Text(learningLabel04(s.locale,"There are no due or upcoming revision stages.","अभी कोई बाकी या आगामी दोहराव चरण नहीं है।"),color=uMuted)
                        Secondary04(learningLabel04(s.locale,"Refresh due revisions","दोहराव अपडेट करें")){vm.load(Page.REVISION)}
                    }else{
                        Tag04("${dueNow} ${learningLabel04(s.locale,"due now","अभी बाकी")} · ${upcoming} ${learningLabel04(s.locale,"upcoming","आगे")}",uBlue)
                    }
                }
            },
            NativeFunctionalSlot("due_items"){
                if(scheduled.isNotEmpty())Card04{
                    Heading04(learningLabel04(s.locale,"Due and Upcoming Revision Topics","बाकी और आगामी दोहराव विषय"),Icons.Default.Star)
                    scheduled.forEach{c->
                        val id=c.long("concept_id")
                        val isDue=c.optBoolean("due_now",true)
                        Column(verticalArrangement=Arrangement.spacedBy(7.dp)){
                            Row(verticalAlignment=Alignment.CenterVertically){
                                Text(c.localizedName(s.locale).ifBlank{"Concept #$id"},
                                    Modifier.weight(1f),color=uNavy,fontWeight=FontWeight.Bold,fontSize=13.sp)
                                Tag04(learningLabel04(s.locale,"Day ${c.optInt("day_offset")}","दिन ${c.optInt("day_offset")}"),uOrange)
                            }
                        Text("${if(isDue)learningLabel04(s.locale,"Due now","अभी बाकी") else learningLabel04(s.locale,"Upcoming","आगे निर्धारित")}: ${displayDateTime(c.string("due_at"),learningLabel04(s.locale,"Date not available","तारीख उपलब्ध नहीं"))}",
                                color=uMuted,fontSize=11.sp)
                            if(isDue)Primary04(learningLabel04(s.locale,"Start Due Revision","बाकी दोहराव शुरू करें"),!s.busy && id>0 && active==null,Modifier.fillMaxWidth()){
                                vm.startRecovery(id,c.string("mode").ifBlank{"revision"}){go(Page.PLAYER)}
                            }else Text(learningLabel04(s.locale,"This stage will open on its scheduled date.","यह चरण निर्धारित तारीख को खुलेगा।"),color=uMuted,fontSize=11.sp)
                            if(active!=null&&isDue)Text(learningLabel04(s.locale,"Resume the active session before starting another.","दूसरी session शुरू करने से पहले active session resume करें।"),color=uMuted,fontSize=11.sp)
                        }
                        HorizontalDivider(color=uEdge)
                    }
                }
            }
        ))
    }
}

/** Screen 20 — scores and accuracy reflect only loaded and complete server progress samples. */
@Composable internal fun UI04Analytics(s:NativeUiState,vm:NativeViewModel,
                                     presentation:ScreenPresentation?=null){
    val points=s.payload.array("progress").objects()
    val values=points.mapNotNull{pct04(it,"accuracy_pct")}
    val latest=points.lastOrNull()
    val subjects=s.payload.obj("subjects").array("records").objects()
    val topics=s.payload.obj("topics").array("records").objects()
    val recent=points.takeLast(12)
    val timingAvailable=s.payload.string("timing_precision")!="not_available_until_verified_timing_evidence"
    val examScope=s.examName.ifBlank{learningLabel04(s.locale,"All exams","सभी परीक्षाएँ")}
    Frame04{
        ExamPill04(s)
        Hero04(learningLabel04(s.locale,L("Performance Analytics"),"प्रदर्शन विश्लेषण"),learningLabel04(s.locale,"Review trends from released results; these are not predictions of exam success.","जारी हुए परिणामों के रुझान देखें; यह परीक्षा सफलता का अनुमान नहीं है।"),
            R.drawable.feature_analytics)
        Text("${learningLabel04(s.locale,"Exam scope","परीक्षा दायरा")}: $examScope",color=uMuted,fontSize=11.sp)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("metrics"){
                if(points.isEmpty())Card04{
                    Heading04(learningLabel04(s.locale,"Performance Analytics","प्रदर्शन विश्लेषण"),Icons.Default.Assessment)
                    Text(learningLabel04(s.locale,"No released results are available yet.","अभी कोई जारी किया हुआ परिणाम उपलब्ध नहीं है।"),
                        color=uMuted,fontSize=12.sp)
                    Secondary04(L("Refresh data")){vm.load(Page.ANALYTICS)}
                }else{
                    Card04{
                        Heading04(learningLabel04(s.locale,"Latest Verified Performance","नवीनतम सत्यापित प्रदर्शन"),Icons.AutoMirrored.Filled.TrendingUp)
                        Row(verticalAlignment=Alignment.CenterVertically,
                            horizontalArrangement=Arrangement.spacedBy(14.dp)){
                            Donut04(latest?.let{pct04(it,"accuracy_pct")},L("Latest Accuracy"),uGreen)
                            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(7.dp)){
                                Text("${s.payload.optInt("samples",points.size)} ${learningLabel04(s.locale,"results analyzed","विश्लेषित परिणाम")}",fontWeight=FontWeight.Bold,
                                    color=uNavy,fontSize=13.sp)
                                Track04(latest?.let{pct04(it,"accuracy_pct")},uBlue)
                                Text("${learningLabel04(s.locale,"Latest score","नवीनतम स्कोर")}: ${latest?.let{display04(it,"score")} ?: "—"}",
                                    color=uMuted,fontSize=12.sp)
                                Text(learningLabel04(s.locale,"Accuracy is an observed score, not a prediction of exam success.","सटीकता केवल दर्ज प्रदर्शन है, परीक्षा सफलता का अनुमान नहीं।"),
                                    color=uMuted,fontSize=10.sp)
                            }
                        }
                    }
                    Row(horizontalArrangement=Arrangement.spacedBy(7.dp)){
                        Metric04(learningLabel04(s.locale,"Results analyzed","विश्लेषित परिणाम"),s.payload.optInt("samples",points.size).toString(),Icons.AutoMirrored.Filled.Assignment,
                            uBlue,Modifier.weight(1f))
                        Metric04(learningLabel04(s.locale,L("Latest Accuracy"),"नवीनतम सटीकता"),latest?.let{pct04(it,"accuracy_pct")}
                            ?.let{"${it.roundToInt()}%"} ?: "—",Icons.Default.TrackChanges,
                            uGreen,Modifier.weight(1f))
                        Metric04(learningLabel04(s.locale,L("Latest Score"),"नवीनतम स्कोर"),latest?.let{display04(it,"score")} ?: "—",
                            Icons.Default.EmojiEvents,uOrange,Modifier.weight(1f))
                    }
                }
            },
            NativeFunctionalSlot("charts"){
                if(points.isNotEmpty())Card04{
                    Heading04(learningLabel04(s.locale,"Performance Growth","प्रदर्शन प्रगति"),Icons.AutoMirrored.Filled.ShowChart,
                        learningLabel04(s.locale,"Test-wise accuracy trend","टेस्टवार सटीकता"))
                    VerifiedAccuracyTrend(values)
                    recent.forEach{p->
                        val acc=pct04(p,"accuracy_pct")
                        Row(verticalAlignment=Alignment.CenterVertically){
                            Column(Modifier.weight(1f)){
                                Text(p.localizedName(s.locale).ifBlank{learningLabel04(s.locale,"Mock result","मॉक परिणाम")},
                                    fontSize=11.sp,color=uNavy,fontWeight=FontWeight.Medium,maxLines=1)
                                Text(displayDateTime(p.string("finalized_at"),learningLabel04(s.locale,"Date unavailable","तारीख उपलब्ध नहीं")),
                                    fontSize=9.sp,color=uMuted,maxLines=1)
                            }
                            Box(Modifier.weight(1f)){Track04(acc,uBlue)}
                            Text(acc?.let{" ${it.roundToInt()}%"} ?: " —",fontSize=11.sp,
                                fontWeight=FontWeight.Bold,color=uNavy)
                        }
                    }
                    Text("${learningLabel04(s.locale,"Timing analysis","समय विश्लेषण")}: ${if(timingAvailable)learningLabel04(s.locale,"Available","उपलब्ध") else learningLabel04(s.locale,"Not available yet","अभी उपलब्ध नहीं")}",
                        color=uMuted,fontSize=10.sp)
                }
                if(subjects.isNotEmpty())analyticsBreakdown04(learningLabel04(s.locale,"Subject analysis","विषय विश्लेषण"),subjects,s.locale)
                if(topics.isNotEmpty())analyticsBreakdown04(learningLabel04(s.locale,"Topic analysis","टॉपिक विश्लेषण"),topics,s.locale)
            }
        ))
    }
}

@Composable private fun analyticsBreakdown04(title:String,records:List<JSONObject>,locale:String){
    Card04{
        Heading04(title,Icons.Default.Assessment)
        records.sortedBy{pct04(it,"accuracy_pct")?:101f}.take(30).forEach{row->
            Text(row.localizedName(locale).ifBlank{learningLabel04(locale,"Section #${row.long("dimension_id")}","अनुभाग #${row.long("dimension_id")}")},
                color=uNavy,fontWeight=FontWeight.SemiBold,fontSize=12.sp,maxLines=1)
            Text("${learningLabel04(locale,"Accuracy","सटीकता")}: ${pct04(row,"accuracy_pct")?.let{"${it.roundToInt()}%"}?:"—"} · ${learningLabel04(locale,"Correct","सही")} ${row.optInt("correct")} · ${learningLabel04(locale,"Wrong","गलत")} ${row.optInt("wrong")} · ${learningLabel04(locale,"Questions","प्रश्न")} ${row.optInt("questions")}",
                color=uMuted,fontSize=10.sp)
            Track04(pct04(row,"accuracy_pct"),uGreen)
        }
    }
}
