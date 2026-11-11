package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.designsystem.*
import androidx.compose.foundation.Image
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
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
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

@Composable internal fun WeaknessScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val report=s.payload
    val profiles=report.obj("data").array("profiles").objects()
    val status=report.string("status")
    ScrollPage {
        Hero("कमज़ोरी का विश्लेषण","आपके परीक्षा-विशिष्ट उत्तरों और प्रमाणों के आधार पर",R.drawable.feature_weakness)
        if(status!="ready")EmptyState(if(status=="refresh_required")"Analysis update हो रहा है" else "अभी पर्याप्त verified result evidence नहीं है",{vm.load(Page.WEAKNESS)})
        else if(report.obj("data").optBoolean("upgrade_required",false)) {
            Panel("Detailed Weakness • Premium") {
                Text("Concept evidence और Weakness Practice Premium में उपलब्ध हैं.",color=textInk)
                val top=report.obj("data").array("weak_subject_preview").objects().firstOrNull()
                if(top!=null) {
                    Text("सबसे कमजोर विषय: " + top.optHuman("name_hi","name_en"),color=textInk,fontWeight=FontWeight.SemiBold)
                    Badge("Accuracy: " + top.optInt("accuracy_pct") + "%",orange)
                }
                val count=report.obj("data").long("concept_count")
                if(count>0L)Text("$count concepts analyzed; evidence locked",color=inkMuted)
                Primary("See Premium Plans"){go(Page.PLANS)}
                Outline("Subject-wise Practice"){go(Page.PRACTICE)}
            }
        }
        else {
            val c=profiles.groupingBy {it.string("severity")}.eachCount()
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                ValueCard("Critical","${c["critical"]?:0}",red,Modifier.weight(1f))
                ValueCard("High","${c["high"]?:0}",orange,Modifier.weight(1f))
                ValueCard("Moderate","${c["moderate"]?:0}",purple,Modifier.weight(1f))
            }
            Panel("Concept Insights") {
                if(profiles.isEmpty())Text("Weakness profiles अभी उपलब्ध नहीं हैं",color=inkMuted)
                profiles.take(24).forEach{p->
                    val severity=p.string("severity")
                    Row(Modifier.fillMaxWidth().clickable {vm.selectConcept(p.long("id"));go(Page.CONCEPT)}
                        .padding(vertical=8.dp),verticalAlignment=Alignment.CenterVertically){
                        Column(Modifier.weight(1f)) {
                            Text(p.optHuman("name_hi","name_en").ifBlank{"Concept #${p.long("id")}"},color=textInk,fontWeight=FontWeight.SemiBold)
                            Text("Evidence: ${p.string("evidence_status")}",color=inkMuted,style=MaterialTheme.typography.labelSmall)
                        }
                        Badge(severity,when(severity){"critical"->red;"high"->orange;"strong"->green;else->purple})
                    }
                }
            }
            Primary("Weakness Practice"){go(Page.PRACTICE)}
            Outline("Recovery Progress"){go(Page.RECOVERY)}
        }
    }
}
@Composable internal fun ConceptScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val p=s.payload.obj("data").obj("concept").takeIf{it.length()>0}
        ?: s.payload.obj("concept").takeIf{it.length()>0}
        ?: JSONObject()
    ScrollPage {
        Hero("कमज़ोर Concept की जानकारी","Evidence के अनुसार सीखने की प्राथमिकता")
        if(p.length()==0)EmptyState("Concept का विवरण अभी नहीं मिला",{vm.load(Page.CONCEPT)})
        else Panel(p.optHuman("name_hi","name_en").ifBlank{"Concept"}){
            listOf("severity" to "कमज़ोरी का स्तर","evidence_status" to "प्रमाण की स्थिति",
                "trend" to "हाल का रुझान","recommendation" to "अगली तैयारी").forEach{(key,label)->
                p.string(key).takeIf{it.isNotBlank()}?.let{Text("$label: $it",color=textInk)}
            }
            if(p.has("confidence_bps"))Badge("Confidence: ${p.optInt("confidence_bps")/100}%",purple)
            Primary("Practice this Weakness"){go(Page.PRACTICE)}
        }
    }
}

@Composable internal fun PracticeScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val server=s.payload
    val fresh=server.string("weakness_status")=="ready"
    val premium=server.obj("billing_access").optBoolean("premium",false)
    val modes=listOf("weakness" to "Weakness Practice","coverage_gap" to "Coverage Gap Practice",
        "subject" to "Subject-wise Practice","topic" to "Topic-wise Practice","smart_mixed" to "Smart Mixed (13:7)")
    var selected by remember(s.examSlug,premium) {mutableStateOf(if(premium) "weakness" else "subject")}
    var subject by remember {mutableLongStateOf(0L)}
    var topic by remember {mutableLongStateOf(0L)}
    LaunchedEffect(s.examSlug){if(s.examSlug.isNotBlank())vm.refreshSubjects()}
    ScrollPage {
        Hero("Smart Practice","पाँच स्वतंत्र Practice Modes • Exam-specific question pool",R.drawable.feature_smart_practice)
        if(s.examSlug.isBlank())ExamPicker(s,vm)
        else {
            val active=s.practiceHistory.filter{it.string("status")=="active" && it.long("exam_id")==s.examId}
            if(active.isNotEmpty())Panel("Continue your unfinished Practice") {
                active.forEach {row->
                    Primary("Resume ${row.string("mode")} • #${row.long("id")}",!s.busy){
                        vm.resume(SessionKind.PRACTICE,row.long("id")){go(Page.PLAYER)}
                    }
                }
            }
            val needsEvidence=selected in listOf("weakness","coverage_gap","smart_mixed")
            if(!premium)Panel("Free Practice") {
                Text("Today remaining: ${server.obj("billing_access").long("free_practice_remaining")} questions",color=inkMuted)
                Outline("Unlock Adaptive Practice"){go(Page.PLANS)}
            }
            if(needsEvidence && !fresh)Badge("Weakness assessment अभी ready नहीं है",orange)
            Panel("Choose Practice Mode") {
                modes.forEach{(key,label)->
                    val locked=key in listOf("weakness","coverage_gap","smart_mixed") && (!fresh || !premium)
                    Row(Modifier.fillMaxWidth().clickable(enabled=!locked){selected=key}.padding(6.dp),verticalAlignment=Alignment.CenterVertically){
                        RadioButton(selected=selected==key,onClick={selected=key},enabled=!locked)
                        Text(label,Modifier.weight(1f),color=textInk)
                    }
                }
            }
            if(selected=="subject" || selected=="topic")Panel("Select Subject") {
                if(s.subjects.isEmpty())EmptyState("Subjects अभी उपलब्ध नहीं हैं",vm::refreshSubjects)
                s.subjects.forEach{entry->
                    val id=entry.long("id")
                    Row(Modifier.fillMaxWidth().clickable {subject=id;topic=0;vm.refreshTopics(id)}.padding(vertical=5.dp),
                        verticalAlignment=Alignment.CenterVertically){
                        RadioButton(selected=subject==id,onClick={subject=id;topic=0;vm.refreshTopics(id)})
                        Text(entry.optHuman("name_hi","name_en").ifBlank{"Subject $id"},color=textInk)
                    }
                }
            }
            if(selected=="topic" && subject>0)Panel("Select Topic") {
                if(s.topics.isEmpty())Text("No published topics in this subject",color=inkMuted)
                s.topics.forEach{entry->
                    val id=entry.long("id")
                    Row(Modifier.fillMaxWidth().clickable{topic=id},verticalAlignment=Alignment.CenterVertically){
                        RadioButton(selected=topic==id,onClick={topic=id})
                        Text(entry.optHuman("name_hi","name_en").ifBlank{"Topic $id"},color=textInk)
                    }
                }
            }
            val quotaAllowed=premium || server.obj("billing_access").long("free_practice_remaining")>0L
            Primary("Start Practice",!s.busy && quotaAllowed && !(needsEvidence && (!fresh || !premium)) &&
                (selected !in listOf("subject","topic") || subject>0) && (selected!="topic" || topic>0)) {
                vm.startPractice(selected,subject.takeIf{it>0 && selected in listOf("subject","topic")},topic.takeIf{it>0 && selected=="topic"}){go(Page.PLAYER)}
            }
        }
    }
}

@Composable internal fun RecoveryScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val concepts=s.payload.array("concepts").objects()
    ScrollPage {
        Hero("Recovery Verification","स्वतंत्र प्रश्नों से वास्तविक सुधार की पुष्टि करें",R.drawable.feature_revision)
        s.recoveryActive.takeIf{it.long("id")>0 && it.string("status")=="active"}?.let{active->
            Panel("Continue Recovery / Revision") {
                Primary("Resume ${active.string("mode")} #${active.long("id")}",!s.busy){
                    vm.resume(SessionKind.RECOVERY,active.long("id")){go(Page.PLAYER)}
                }
            }
        }
        if(concepts.isEmpty() && s.recoveryActive.long("id")<=0)EmptyState("Recovery के लिए अभी कोई eligible concept नहीं है",{vm.load(Page.RECOVERY)})
        concepts.forEach{c->
            val id=c.long("concept_id")
            Panel(c.optHuman("name_hi","name_en").ifBlank{"Concept #$id"}){
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    Badge(c.string("recovery_status"),green)
                    Badge(c.string("severity"),orange)
                }
                if(c.optBoolean("eligible_for_initial_recovery"))Primary("Verify Recovery",!s.busy){
                    vm.startRecovery(id,"recovery"){go(Page.PLAYER)}
                } else Text("Practice/recheck eligibility का इंतज़ार है",color=inkMuted)
            }
        }
        Outline("Scheduled Revision"){go(Page.REVISION)}
    }
}
@Composable internal fun RevisionScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val due=s.payload.array("due").objects()
    ScrollPage {
        Hero("Smart Revision","1 / 3 / 7 / 15 दिन • केवल due stages",R.drawable.feature_revision)
        if(due.isEmpty())EmptyState("आज कोई Revision due नहीं है",{vm.load(Page.REVISION)})
        due.forEach{c->
            val id=c.long("concept_id")
            Panel(c.optHuman("name_hi","name_en").ifBlank{"Concept #$id"}){
                Badge("Day ${c.optInt("day_offset")}",purple)
                Text("Due: ${c.string("due_at")}",color=inkMuted)
                Primary("Start Due Revision",!s.busy && id>0){vm.startRecovery(id,c.string("mode").ifBlank{"revision"}){go(Page.PLAYER)}}
            }
        }
    }
}

@Composable internal fun AnalyticsScreen(s:NativeUiState,vm:NativeViewModel){
    val points=s.payload.array("progress").objects()
    ScrollPage {
        Hero("Performance Analysis","Verified mock results के रुझान",R.drawable.feature_analytics)
        if(points.isEmpty())EmptyState("Performance देखने के लिए पहले Mock Test पूरा करें",{vm.load(Page.ANALYTICS)})
        else {
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                ValueCard("Tests","${points.size}",brightBlue,Modifier.weight(1f))
                ValueCard("Latest Accuracy",points.last().opt("accuracy_pct")?.takeUnless{it==JSONObject.NULL}?.let{"$it%"} ?: "—",green,Modifier.weight(1f))
            }
            Panel("Test-wise Trend"){
                VerifiedAccuracyTrend(points.mapNotNull { it.opt("accuracy_pct")?.toString()?.toFloatOrNull() })
                points.forEachIndexed{index,p->
                    val evidence=p.opt("accuracy_pct")?.takeUnless{it==JSONObject.NULL}
                    val pct=evidence?.toString()?.toDoubleOrNull()?.coerceIn(0.0,100.0)?.toFloat()
                    Text("Test ${index+1} • ${p.opt("score") ?: "–"} marks • ${evidence?.let{"$it%"} ?: "Accuracy unavailable"}",color=textInk)
                    if(pct!=null)LinearProgressIndicator(progress={pct/100f},modifier=Modifier.fillMaxWidth(),color=brightBlue,trackColor=fadeBlue)
                }
            }
        }
    }
}
