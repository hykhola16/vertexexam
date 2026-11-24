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

private fun learningStatusLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "critical"->if(locale=="hi")"बहुत अधिक ध्यान" else "Critical"
    "high"->if(locale=="hi")"अधिक ध्यान" else "High"
    "moderate"->if(locale=="hi")"अभ्यास ज़रूरी" else "Needs Practice"
    "strong"->if(locale=="hi")"अच्छी तैयारी" else "Strong"
    "sufficient"->if(locale=="hi")"पर्याप्त प्रमाण" else "Evidence Ready"
    "insufficient"->if(locale=="hi")"और प्रश्न हल करें" else "More Questions Needed"
    "ready"->if(locale=="hi")"सत्यापन के लिए तैयार" else "Ready for Verification"
    "not_ready","needs_practice"->if(locale=="hi")"पहले अभ्यास करें" else "Practice Needed"
    "unknown"->if(locale=="hi")"आकलन बाकी" else "Assessment Needed"
    else->raw.replace('_',' ').replaceFirstChar{it.uppercase()}
}
private fun practiceLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun legacyConceptValue(raw:String,locale:String):String=when(raw.lowercase()){
    "improving"->practiceLabel(locale,"Improving","सुधार हो रहा है")
    "declining"->practiceLabel(locale,"Needs more practice","अधिक अभ्यास ज़रूरी")
    "stable"->practiceLabel(locale,"Stable","स्थिर")
    "assessment"->practiceLabel(locale,"Complete assessment first","पहले आकलन पूरा करें")
    "targeted_practice"->practiceLabel(locale,"Practise this topic","इस विषय का अभ्यास करें")
    "revision"->practiceLabel(locale,"Revise this topic","इस विषय को दोहराएँ")
    else->learningStatusLabel(raw,locale)
}

@Composable internal fun WeaknessScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val report=s.payload
    val data=report.obj("data")
    val profiles=data.array("profiles").objects()
    val subjects=data.array("subjects").objects()
    val status=report.string("status")
    fun percent(row:JSONObject,key:String="mastery_bps"):Float? {
        if(!row.has(key)||row.isNull(key))return null
        return row.optDouble(key,Double.NaN).takeIf{it.isFinite()}?.div(100.0)?.toFloat()
    }
    fun pct(value:Float?):String=value?.let{"${kotlin.math.round(it).toInt()}%"} ?: "—"
    @Composable fun tint(value:Float?):Color=when{value==null->inkMuted;value<50f->red;value<70f->orange;else->green}
    val mastery=profiles.mapNotNull{percent(it)}
    val overall=mastery.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val confidence=profiles.mapNotNull{percent(it,"confidence_bps")}.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val priorities=profiles.filter{it.string("severity")!="strong"}.take(6)
    val highPriority=profiles.count{it.string("severity") in setOf("critical","high")}
    val recovered=profiles.count{it.string("severity")=="strong"}
    ScrollPage {
        Hero("Weakness Analysis Dashboard","Practice according to your verified exam evidence",R.drawable.feature_weakness)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("weak_topics") {
                if(status!="ready")EmptyState(if(status=="refresh_required")"Analysis update is in progress" else "Complete more verified tests to build your analysis",{vm.load(Page.WEAKNESS)})
                else if(data.optBoolean("upgrade_required",false)) {
                    Panel("Detailed Weakness • Premium") {
                        Text("Concept evidence and Weakness Practice are available with Premium.",color=textInk)
                        val top=data.array("weak_subject_preview").objects().firstOrNull()
                        if(top!=null)Text("Top weak subject: ${top.localizedName(s.locale)}  •  Accuracy ${top.optInt("accuracy_pct")}%",color=textInk,fontWeight=FontWeight.SemiBold)
                        val count=data.long("concept_count")
                        if(count>0L)Text("$count concepts analysed; detailed evidence is locked",color=inkMuted)
                    }
                } else {
                    Panel("Target Exam: ${s.examName.ifBlank{"Selected exam"}}") {
                        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                            ValueCard("High priority","$highPriority",red,Modifier.weight(1f))
                            ValueCard("Recovered","$recovered",green,Modifier.weight(1f))
                            ValueCard("Confidence",pct(confidence),brightBlue,Modifier.weight(1f))
                        }
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(14.dp),verticalAlignment=Alignment.CenterVertically) {
                            Column(Modifier.weight(1f),horizontalAlignment=Alignment.CenterHorizontally) {
                                Text(pct(overall),style=MaterialTheme.typography.headlineMedium,color=tint(overall),fontWeight=FontWeight.ExtraBold)
                                Text("Current Preparation",color=textInk,fontWeight=FontWeight.Bold)
                                Text(if(overall==null)"Evidence unavailable" else if(overall<65f)"Improvement needed" else "Keep improving",color=inkMuted)
                            }
                            Box(Modifier.size(94.dp).clip(CircleShape).background(tint(overall).copy(alpha=.12f)),contentAlignment=Alignment.Center){
                                Text(pct(overall),color=tint(overall),fontWeight=FontWeight.ExtraBold)
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("evidence") {
                if(status=="ready" && !data.optBoolean("upgrade_required",false)) {
                    Panel("Subject-wise Mastery") {
                        if(subjects.isEmpty())Text("Subject-wise scores are not available yet. Complete more verified tests.",color=inkMuted)
                        subjects.forEach{row ->
                            val value=percent(row)
                            Column(Modifier.fillMaxWidth().padding(vertical=4.dp),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                                Row(verticalAlignment=Alignment.CenterVertically){
                                    Text(row.localizedName(s.locale).ifBlank{"Subject ${row.long("subject_id")}"},Modifier.weight(1f),color=textInk,fontWeight=FontWeight.SemiBold)
                                    Text(pct(value),color=tint(value),fontWeight=FontWeight.Bold)
                                }
                                LinearProgressIndicator(progress={(value?:0f).coerceIn(0f,100f)/100f},modifier=Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(8.dp)),color=tint(value),trackColor=MaterialTheme.colorScheme.outlineVariant)
                                Text(if(value==null)"Not available" else if(value<50f)"High priority" else if(value<70f)"Needs practice" else "Good progress",color=inkMuted,style=MaterialTheme.typography.labelSmall)
                            }
                        }
                    }
                    Panel("Top Weak Topics") {
                        if(priorities.isEmpty())Text("No weak topics were returned by this analysis.",color=inkMuted)
                        priorities.forEachIndexed{index,p ->
                            val value=percent(p)
                            Row(Modifier.fillMaxWidth().clickable{vm.selectConcept(p.long("id"));go(Page.CONCEPT)}.padding(vertical=7.dp),verticalAlignment=Alignment.CenterVertically){
                                Text("${index+1}",color=red,fontWeight=FontWeight.ExtraBold,modifier=Modifier.width(24.dp))
                                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(3.dp)){
                                    Text(p.localizedName(s.locale).ifBlank{"Concept #${p.long("id")}"},color=textInk,fontWeight=FontWeight.SemiBold)
                                    Text(learningStatusLabel(p.string("evidence_status"),s.locale),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                                }
                                Text(pct(value),color=tint(value),fontWeight=FontWeight.Bold)
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("practice_cta") {
                if(status=="ready" && data.optBoolean("upgrade_required",false)) {
                    Primary("See Premium Plans"){go(Page.PLANS)}
                    Outline("Subject-wise Practice"){go(Page.PRACTICE)}
                } else if(status=="ready") {
                    if(priorities.firstOrNull()!=null)Primary("Practice top weak topic"){val p=priorities.first();vm.preparePractice(if(p.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",p.long("id"));go(Page.PRACTICE)}
                    else Primary("Weakness Practice"){go(Page.PRACTICE)}
                    Outline("Recovery Progress"){go(Page.RECOVERY)}
                }
            }
        ))
    }
}

@Composable private fun WeaknessScreenLegacy(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val report=s.payload
    val profiles=report.obj("data").array("profiles").objects()
    val status=report.string("status")
    ScrollPage {
        Hero("कमज़ोरी का विश्लेषण","आपके परीक्षा-विशिष्ट उत्तरों और प्रमाणों के आधार पर",R.drawable.feature_weakness)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("weak_topics") {
                if(status!="ready")EmptyState(if(status=="refresh_required")"Analysis update हो रहा है"
                    else "अभी पर्याप्त verified result evidence नहीं है",{vm.load(Page.WEAKNESS)})
                else if(report.obj("data").optBoolean("upgrade_required",false)) {
                    Panel("Detailed Weakness • Premium") {
                        Text("Concept evidence और Weakness Practice Premium में उपलब्ध हैं.",color=textInk)
                        val top=report.obj("data").array("weak_subject_preview").objects().firstOrNull()
                        if(top!=null) {
                            Text("सबसे कमजोर विषय: " + top.localizedName(s.locale),color=textInk,
                                fontWeight=FontWeight.SemiBold)
                            Badge("Accuracy: " + top.optInt("accuracy_pct") + "%",orange)
                        }
                        val count=report.obj("data").long("concept_count")
                        if(count>0L)Text("$count concepts analyzed; evidence locked",color=inkMuted)
                    }
                } else {
                    val c=profiles.groupingBy {it.string("severity")}.eachCount()
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                        ValueCard("Critical","${c["critical"]?:0}",red,Modifier.weight(1f))
                        ValueCard("High","${c["high"]?:0}",orange,Modifier.weight(1f))
                        ValueCard("Moderate","${c["moderate"]?:0}",purple,Modifier.weight(1f))
                    }
                }
            },
            NativeFunctionalSlot("evidence") {
                if(status=="ready" && !report.obj("data").optBoolean("upgrade_required",false)) {
                    Panel("Concept Insights") {
                        if(profiles.isEmpty())Text("Weakness profiles अभी उपलब्ध नहीं हैं",color=inkMuted)
                        profiles.take(24).forEach{p ->
                            val severity=p.string("severity")
                            Row(Modifier.fillMaxWidth().clickable{vm.selectConcept(p.long("id"));go(Page.CONCEPT)}
                                .padding(vertical=8.dp),verticalAlignment=Alignment.CenterVertically){
                                Column(Modifier.weight(1f)) {
                                    Text(p.localizedName(s.locale).ifBlank{"Concept #${p.long("id")}"},
                                        color=textInk,fontWeight=FontWeight.SemiBold)
                                    Text(learningStatusLabel(p.string("evidence_status"),s.locale),color=inkMuted,
                                        style=MaterialTheme.typography.labelSmall)
                                }
                                Badge(learningStatusLabel(severity,s.locale),when(severity){"critical"->red;"high"->orange;
                                    "strong"->green;else->purple})
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("practice_cta") {
                if(status=="ready" && report.obj("data").optBoolean("upgrade_required",false)) {
                    Primary("See Premium Plans"){go(Page.PLANS)}
                    Outline("Subject-wise Practice"){go(Page.PRACTICE)}
                } else if(status=="ready") {
                    Primary("Weakness Practice"){go(Page.PRACTICE)}
                    Outline("Recovery Progress"){go(Page.RECOVERY)}
                }
            }
        ))
    }
}
@Composable internal fun ConceptScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val p=s.payload.obj("data").obj("concept").takeIf{it.length()>0}
        ?: s.payload.obj("concept").takeIf{it.length()>0} ?: JSONObject()
    ScrollPage {
        Hero("कमज़ोर Concept की जानकारी","Evidence के अनुसार सीखने की प्राथमिकता")
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("concept") {
                if(p.length()==0)EmptyState("Concept का विवरण अभी नहीं मिला",{vm.load(Page.CONCEPT)})
                else Panel(p.localizedName(s.locale).ifBlank{"Concept"}) {
                    p.string("severity").takeIf{it.isNotBlank()}?.let{Badge(learningStatusLabel(it,s.locale),purple)}
                }
            },
            NativeFunctionalSlot("evidence") {
                if(p.length()>0)Panel("Verified Concept Evidence") {
                    listOf("evidence_status" to "प्रमाण की स्थिति",
                        "trend" to "हाल का रुझान","recommendation" to "अगली तैयारी")
                        .forEach{(key,label)->p.string(key).takeIf{it.isNotBlank()}?.let{
                            Text("$label: ${legacyConceptValue(it,s.locale)}",color=textInk)
                        }}
                    if(p.has("confidence_bps"))Badge("Confidence: ${p.optInt("confidence_bps")/100}%",purple)
                }
            },
            NativeFunctionalSlot("learning_cta") {
                if(p.length()>0)Primary("Practice this Weakness"){vm.preparePractice(if(p.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",p.long("id").takeIf{it>0}?:p.long("concept_id"));go(Page.PRACTICE)}
            }
        ))
    }
}
@Composable internal fun PracticeScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val server=s.payload
    val fresh=server.string("weakness_status")=="ready"
    val premium=server.obj("billing_access").optBoolean("premium",false)
    val modeContract=server.array("modes").objects()
    val modes=listOf("weakness" to practiceLabel(s.locale,"Weakness Practice","कमजोरी का अभ्यास"),"coverage_gap" to practiceLabel(s.locale,"Coverage Gap Practice","कवरेज गैप अभ्यास"),
        "subject" to practiceLabel(s.locale,"Subject-wise Practice","विषयवार अभ्यास"),"topic" to practiceLabel(s.locale,"Topic-wise Practice","विषय अभ्यास"),
        "smart_mixed" to practiceLabel(s.locale,"Smart Mixed (13:7)","स्मार्ट मिक्स्ड (13:7)"))
    fun contract(key:String)=modeContract.firstOrNull{it.string("key")==key}
    fun contractEnabled(key:String):Boolean=contract(key)?.optBoolean("enabled",fresh) ?:
        (key !in setOf("weakness","coverage_gap","smart_mixed") || fresh)
    val firstMode=when{
        premium && contractEnabled("weakness")->"weakness"
        premium && contractEnabled("coverage_gap")->"coverage_gap"
        else->"subject"
    }
    var selected by remember(s.examSlug,premium,modeContract.toString(),s.practiceModePreset){mutableStateOf(s.practiceModePreset?.takeIf{it in modes.map{m->m.first}} ?: firstMode)}
    var subject by remember{mutableLongStateOf(0L)}
    var topic by remember{mutableLongStateOf(0L)}
    val active=s.practiceHistory.filter{it.string("status")=="active" && it.long("exam_id")==s.examId}
    val isPreview=LocalVdaePreviewMode.current
    LaunchedEffect(s.examSlug,isPreview){if(!isPreview && s.examSlug.isNotBlank())vm.refreshSubjects()}
    ScrollPage {
        val needsEvidence=selected in listOf("weakness","coverage_gap","smart_mixed")
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("mode_select") {
                if(s.examSlug.isBlank())ExamPicker(s,vm)
                else {
                    if(active.isNotEmpty())Panel("Continue your unfinished Practice") {
                        active.forEach{row ->
                            val modeLabel=modes.firstOrNull{it.first==row.string("mode")}?.second ?: "Practice"
                            Text("पहले अपनी चल रही Practice पूरी करें या Resume करें।",color=inkMuted,
                                style=MaterialTheme.typography.bodySmall)
                            Primary("Continue $modeLabel",!s.busy){
                                vm.resume(SessionKind.PRACTICE,row.long("id")){go(Page.PLAYER)}
                            }
                        }
                    }
                    if(!premium)Panel(practiceLabel(s.locale,"Free Practice","मुफ्त अभ्यास")) {
                        Text(practiceLabel(s.locale,"Today remaining: ${server.obj("billing_access").long("free_practice_remaining")} questions","आज ${server.obj("billing_access").long("free_practice_remaining")} प्रश्न बाकी"),color=inkMuted)
                        Outline(practiceLabel(s.locale,"Unlock Adaptive Practice","Adaptive अभ्यास खोलें")){go(Page.PLANS)}
                    }
                    if(needsEvidence && !fresh)Badge("Weakness assessment अभी ready नहीं है",orange)
                    Panel(practiceLabel(s.locale,"Choose Practice Mode","अभ्यास मोड चुनें")) {
                        modes.forEach{(key,label) ->
                            val adaptive=key in setOf("weakness","coverage_gap","smart_mixed")
                            val row=contract(key)
                            val serverEnabled=contractEnabled(key)
                            val locked=active.isNotEmpty() || (adaptive && (!premium || !serverEnabled))
                            val eligible=row?.optInt("eligible_concepts",-1) ?: -1
                            Row(Modifier.fillMaxWidth().clickable(enabled=!locked){selected=key}
                                .padding(horizontal=4.dp,vertical=2.dp),
                                verticalAlignment=Alignment.CenterVertically){
                                RadioButton(selected=selected==key,onClick={selected=key},enabled=!locked)
                                Column(Modifier.weight(1f)){
                                    Text(label,color=if(locked)inkMuted else textInk,
                                        fontWeight=if(selected==key)FontWeight.Bold else FontWeight.Normal)
                                    val detail=when{
                                        active.isNotEmpty()->"Current Practice पूरी करने के बाद उपलब्ध होगा"
                                        adaptive && !premium->"Premium access required"
                                        adaptive && !fresh->"Assessment update होने के बाद उपलब्ध होगा"
                                        adaptive && !serverEnabled && key=="weakness"->"अभी कोई verified weak topic नहीं है"
                                        adaptive && !serverEnabled->"अभी eligible topics उपलब्ध नहीं हैं"
                                        adaptive && eligible>=0->"$eligible eligible topics"
                                        else->null
                                    }
                                    detail?.let{Text(it,color=inkMuted,style=MaterialTheme.typography.labelSmall)}
                                }
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("subjects") {
                if(s.examSlug.isNotBlank() && (selected=="subject" || selected=="topic"))Panel(practiceLabel(s.locale,"Select Subject","विषय चुनें")) {
                    if(s.subjects.isEmpty())EmptyState("Subjects अभी उपलब्ध नहीं हैं",vm::refreshSubjects)
                    s.subjects.forEach{entry ->
                        val id=entry.long("id")
                        Row(Modifier.fillMaxWidth().clickable{subject=id;topic=0;vm.refreshTopics(id)}
                            .padding(vertical=5.dp),verticalAlignment=Alignment.CenterVertically){
                            RadioButton(selected=subject==id,onClick={subject=id;topic=0;vm.refreshTopics(id)})
                            Text(entry.localizedName(s.locale).ifBlank{"Subject $id"},color=textInk)
                        }
                    }
                }
                if(s.examSlug.isNotBlank() && selected=="topic" && subject>0)Panel(practiceLabel(s.locale,"Select Topic","विषय चुनें")) {
                    if(s.topics.isEmpty())Text("No published topics in this subject",color=inkMuted)
                    s.topics.forEach{entry ->
                        val id=entry.long("id")
                        Row(Modifier.fillMaxWidth().clickable{topic=id},verticalAlignment=Alignment.CenterVertically){
                            RadioButton(selected=topic==id,onClick={topic=id})
                            Text(entry.localizedName(s.locale).ifBlank{"Topic $id"},color=textInk)
                        }
                    }
                }
            },
            NativeFunctionalSlot("practice_cta") {
                val quotaAllowed=premium || server.obj("billing_access").long("free_practice_remaining")>0L
                val selectedAvailable=contractEnabled(selected) &&
                    !(selected in setOf("weakness","coverage_gap","smart_mixed") && !premium)
                if(s.examSlug.isNotBlank())Primary(practiceLabel(s.locale,"Start Practice","अभ्यास शुरू करें"),!s.busy && quotaAllowed &&
                    active.isEmpty() && selectedAvailable &&
                    !(needsEvidence && (!fresh || !premium)) &&
                    (selected !in listOf("subject","topic") || subject>0) && (selected!="topic" || topic>0)){
                    vm.startPractice(selected,
                        subject.takeIf{it>0 && selected in listOf("subject","topic")},
                        topic.takeIf{it>0 && selected=="topic"},
                        s.practiceConceptId.takeIf{it>0 && selected in setOf("weakness","coverage_gap","smart_mixed")}){go(Page.PLAYER)}
                }
            }
        ))
    }
}
@Composable internal fun RecoveryScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val concepts=s.payload.array("concepts").objects()
    ScrollPage {
        Hero("Recovery Verification","स्वतंत्र प्रश्नों से वास्तविक सुधार की पुष्टि करें",R.drawable.feature_revision)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("progress") {
                s.recoveryActive.takeIf{it.long("id")>0 && it.string("status")=="active"}?.let{active ->
                    Panel("Continue Recovery / Revision") {
                        Primary("Resume ${active.string("mode")} #${active.long("id")}",!s.busy) {
                            vm.resume(SessionKind.RECOVERY,active.long("id")){go(Page.PLAYER)}
                        }
                    }
                }
                if(concepts.isEmpty() && s.recoveryActive.long("id")<=0)
                    EmptyState("Recovery के लिए अभी कोई eligible concept नहीं है",{vm.load(Page.RECOVERY)})
            },
            NativeFunctionalSlot("recovery_cards") {
                concepts.forEach{c ->
                    val id=c.long("concept_id")
                    Panel(c.localizedName(s.locale).ifBlank{"Concept #$id"}) {
                        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                            Badge(learningStatusLabel(c.string("recovery_status"),s.locale),green)
                            Badge(learningStatusLabel(c.string("severity"),s.locale),orange)
                        }
                        if(c.optBoolean("eligible_for_initial_recovery"))Primary("Verify Recovery",!s.busy){
                            vm.startRecovery(id,"recovery"){go(Page.PLAYER)}
                        } else Text("Practice/recheck eligibility का इंतज़ार है",color=inkMuted)
                    }
                }
            },
            NativeFunctionalSlot("actions") {Outline("Scheduled Revision"){go(Page.REVISION)}}
        ))
    }
}
@Composable internal fun RevisionScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val due=s.payload.array("due").objects()
    ScrollPage {
        Hero("Smart Revision","1 / 3 / 7 / 15 दिन • केवल due stages",R.drawable.feature_revision)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("progress") {
                if(due.isEmpty())EmptyState("आज कोई Revision due नहीं है",{vm.load(Page.REVISION)})
                else Badge("${due.size} revision items due",purple)
            },
            NativeFunctionalSlot("due_items") {
                due.forEach{c ->
                    val id=c.long("concept_id")
                    Panel(c.localizedName(s.locale).ifBlank{"Concept #$id"}) {
                        Badge("Day ${c.optInt("day_offset")}",purple)
                    Text("Due: ${displayDateTime(c.string("due_at"))}",color=inkMuted)
                        Primary("Start Due Revision",!s.busy && id>0){
                            vm.startRecovery(id,c.string("mode").ifBlank{"revision"}){go(Page.PLAYER)}
                        }
                    }
                }
            }
        ))
    }
}
@Composable internal fun AnalyticsScreen(s:NativeUiState,vm:NativeViewModel,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val points=s.payload.array("progress").objects()
    ScrollPage {
        Hero("Performance Analysis","Verified mock results के रुझान",R.drawable.feature_analytics)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("metrics") {
                if(points.isEmpty())EmptyState("Performance देखने के लिए पहले Mock Test पूरा करें",{vm.load(Page.ANALYTICS)})
                else Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    ValueCard("Tests","${points.size}",brightBlue,Modifier.weight(1f))
                    ValueCard("Latest Accuracy",points.last().opt("accuracy_pct")?.takeUnless{it==JSONObject.NULL}
                        ?.let{"$it%"} ?: "—",green,Modifier.weight(1f))
                }
            },
            NativeFunctionalSlot("charts") {
                if(points.isNotEmpty()) Panel("Test-wise Trend") {
                    VerifiedAccuracyTrend(points.mapNotNull{it.opt("accuracy_pct")?.toString()?.toFloatOrNull()})
                    points.forEachIndexed{index,p ->
                        val evidence=p.opt("accuracy_pct")?.takeUnless{it==JSONObject.NULL}
                        val pct=evidence?.toString()?.toDoubleOrNull()?.coerceIn(0.0,100.0)?.toFloat()
                        Text("Test ${index+1} • ${p.opt("score") ?: "–"} marks • ${evidence?.let{"$it%"} ?: "Accuracy unavailable"}",color=textInk)
                        if(pct!=null)LinearProgressIndicator(progress={pct/100f},
                            modifier=Modifier.fillMaxWidth(),color=brightBlue,trackColor=fadeBlue)
                    }
                }
            }
        ))
    }
}
