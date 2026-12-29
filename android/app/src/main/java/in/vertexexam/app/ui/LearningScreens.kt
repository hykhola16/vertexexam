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
import androidx.compose.foundation.horizontalScroll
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
    "not_ready","needs_practice"->if(locale=="hi")"पहले अभ्यास करें" else L("Practice Needed")
    "unknown"->if(locale=="hi")"आकलन बाकी" else "Assessment Needed"
    else->raw.replace('_',' ').replaceFirstChar{it.uppercase()}
}
internal fun practiceLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en
private fun legacyConceptValue(raw:String,locale:String):String=when(raw.lowercase()){
    "improving"->practiceLabel(locale,L("Improving"),"सुधार हो रहा है")
    "declining"->practiceLabel(locale,"Needs more practice","अधिक अभ्यास ज़रूरी")
    "stable"->practiceLabel(locale,L("Stable"),"स्थिर")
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
    val assessedProfiles=profiles.filter{it.string("evidence_status")=="sufficient"}
    val mastery=assessedProfiles.mapNotNull{percent(it)}
    val overall=mastery.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val confidence=assessedProfiles.mapNotNull{percent(it,"confidence_bps")}.takeIf{it.isNotEmpty()}?.average()?.toFloat()
    val priorities=profiles.filter{it.string("severity")!="strong"}
        .sortedWith(compareBy<JSONObject>{if(it.string("evidence_status")=="sufficient")0 else 1}
            .thenByDescending{it.optInt("priority_bps")}).take(6)
    val highPriority=profiles.count{it.string("severity") in setOf("critical","high")}
    val strongCount=profiles.count{it.string("severity")=="strong"}
    val coverage=if(profiles.isEmpty())0 else kotlin.math.round(100f*assessedProfiles.size/profiles.size).toInt()
    val coverageDetail=practiceLabel(s.locale,"Evidence coverage: $coverage% (${assessedProfiles.size}/${profiles.size})","प्रमाण कवरेज: $coverage% (${assessedProfiles.size}/${profiles.size})")
    val selectedExam=s.examName.ifBlank{practiceLabel(s.locale,"Selected exam","चुनी हुई परीक्षा")}
    ScrollPage {
        Hero(practiceLabel(s.locale,"Weakness Analysis Dashboard","कमज़ोरी विश्लेषण डैशबोर्ड"),practiceLabel(s.locale,"Practice according to your verified exam evidence","सत्यापित परीक्षा प्रमाण के आधार पर अभ्यास करें"),R.drawable.feature_weakness)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("weak_topics") {
                if(status!="ready")EmptyState(if(status=="refresh_required")practiceLabel(s.locale,"Analysis update is in progress","विश्लेषण अपडेट हो रहा है") else practiceLabel(s.locale,"Complete more verified tests to build your analysis","विश्लेषण के लिए और सत्यापित टेस्ट पूरे करें"),{vm.load(Page.WEAKNESS)})
                else if(data.optBoolean("upgrade_required",false)) {
                    Panel(practiceLabel(s.locale,"Detailed Weakness • Premium","विस्तृत कमज़ोरी विश्लेषण • प्रीमियम")) {
                        Text(practiceLabel(s.locale,"Concept evidence and Weakness Practice are available with Premium.","टॉपिक प्रमाण और कमज़ोरी अभ्यास प्रीमियम में उपलब्ध हैं।"),color=textInk)
                        val top=data.array("weak_subject_preview").objects().firstOrNull()
                        if(top!=null)Text(practiceLabel(s.locale,"Top weak subject: ${top.localizedName(s.locale)} • Accuracy ${top.optInt("accuracy_pct")} %","सबसे कमज़ोर विषय: ${top.localizedName(s.locale)} • सटीकता ${top.optInt("accuracy_pct")} %"),color=textInk,fontWeight=FontWeight.SemiBold)
                        val count=data.long("concept_count")
                        if(count>0L)Text(practiceLabel(s.locale,"$count concepts analysed; detailed evidence is locked","$count टॉपिक का विश्लेषण हुआ; विस्तृत प्रमाण लॉक हैं"),color=inkMuted)
                    }
                } else {
                    Panel(practiceLabel(s.locale,"Target Exam: $selectedExam","लक्षित परीक्षा: $selectedExam")) {
                        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                            ValueCard(practiceLabel(s.locale,"High priority","उच्च प्राथमिकता"),"$highPriority",red,Modifier.weight(1f))
                            ValueCard(practiceLabel(s.locale,"Strong concepts","मज़बूत अवधारणाएँ"),"$strongCount",green,Modifier.weight(1f))
                            ValueCard(practiceLabel(s.locale,"Confidence","विश्वसनीयता"),pct(confidence),brightBlue,Modifier.weight(1f))
                        }
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(14.dp),verticalAlignment=Alignment.CenterVertically) {
                            Column(Modifier.weight(1f),horizontalAlignment=Alignment.CenterHorizontally) {
                                Text(pct(overall),style=MaterialTheme.typography.headlineMedium,color=tint(overall),fontWeight=FontWeight.ExtraBold)
                                Text(practiceLabel(s.locale,"Assessed Mastery","आकलित महारत"),color=textInk,fontWeight=FontWeight.Bold)
                                Text(if(overall==null)practiceLabel(s.locale,"Not enough verified evidence","पर्याप्त सत्यापित प्रमाण नहीं") else if(overall<65f)practiceLabel(s.locale,"Improvement needed","सुधार की ज़रूरत") else practiceLabel(s.locale,"Keep improving","अभ्यास जारी रखें"),color=inkMuted)
                                Text(coverageDetail,color=inkMuted,style=MaterialTheme.typography.labelSmall)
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
                    Panel(practiceLabel(s.locale,"Subject-wise Mastery","विषयवार आकलित महारत")) {
                        if(subjects.isEmpty())Text(practiceLabel(s.locale,"Subject scores are not available yet. Complete more verified tests.","विषयवार अंक अभी उपलब्ध नहीं हैं। और सत्यापित टेस्ट पूरे करें।"),color=inkMuted)
                        subjects.forEach{row ->
                            val value=percent(row)
                            Column(Modifier.fillMaxWidth().padding(vertical=4.dp),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                                Row(verticalAlignment=Alignment.CenterVertically){
                                    Text(row.localizedName(s.locale).ifBlank{"Subject ${row.long("subject_id")}"},Modifier.weight(1f),color=textInk,fontWeight=FontWeight.SemiBold)
                                    Text(pct(value),color=tint(value),fontWeight=FontWeight.Bold)
                                }
                                LinearProgressIndicator(progress={(value?:0f).coerceIn(0f,100f)/100f},modifier=Modifier.fillMaxWidth().height(8.dp).clip(RoundedCornerShape(8.dp)),color=tint(value),trackColor=MaterialTheme.colorScheme.outlineVariant)
                                Text(if(value==null)practiceLabel(s.locale,"Not enough evidence","पर्याप्त प्रमाण नहीं") else if(value<50f)practiceLabel(s.locale,"High priority","उच्च प्राथमिकता") else if(value<70f)practiceLabel(s.locale,"Needs practice","अभ्यास ज़रूरी") else practiceLabel(s.locale,"Good progress","अच्छी प्रगति"),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                                Text(practiceLabel(s.locale,"Assessed concepts: ${row.optInt("assessed")}/${row.optInt("concepts")}","आकलित टॉपिक: ${row.optInt("assessed")}/${row.optInt("concepts")}"),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                            }
                        }
                    }
                    Panel(practiceLabel(s.locale,"Weak Topics and Evidence Gaps","कमज़ोर विषय और प्रमाण की कमी")) {
                        if(priorities.isEmpty())Text(practiceLabel(s.locale,"No weakness or evidence gap was found.","कोई कमज़ोरी या प्रमाण की कमी नहीं मिली।"),color=inkMuted)
                        priorities.forEachIndexed{index,p ->
                            val value=if(p.string("evidence_status")=="sufficient")percent(p) else null
                            Row(Modifier.fillMaxWidth().clickable{vm.selectConcept(p.long("id"));go(Page.CONCEPT)}.padding(vertical=7.dp),verticalAlignment=Alignment.CenterVertically){
                                Text("${index+1}",color=red,fontWeight=FontWeight.ExtraBold,modifier=Modifier.width(24.dp))
                                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(3.dp)){
                                    Text(p.localizedName(s.locale).ifBlank{"Concept #${p.long("id")}"},color=textInk,fontWeight=FontWeight.SemiBold)
                                    Text(if(p.string("evidence_status")=="sufficient") learningStatusLabel(p.string("severity"),s.locale) else practiceLabel(s.locale,"More evidence needed","और प्रमाण चाहिए"),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                                }
                                Text(pct(value),color=tint(value),fontWeight=FontWeight.Bold)
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("practice_cta") {
                if(status=="ready" && data.optBoolean("upgrade_required",false)) {
                    Primary(practiceLabel(s.locale,"See Premium Plans","प्रीमियम प्लान देखें")){go(Page.PLANS)}
                    Outline(practiceLabel(s.locale,"Subject-wise Practice","विषयवार अभ्यास")){go(Page.PRACTICE)}
                } else if(status=="ready") {
                    if(priorities.firstOrNull()!=null)Primary(practiceLabel(s.locale,"Practice top priority","सबसे ज़रूरी टॉपिक का अभ्यास करें")){val p=priorities.first();vm.preparePractice(if(p.string("evidence_status")=="sufficient")"weakness" else "coverage_gap",p.long("id"));go(Page.PRACTICE)}
                    else Primary(L("Weakness Practice")){go(Page.PRACTICE)}
                    Outline(L("Recovery Progress")){go(Page.RECOVERY)}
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
                    Primary(L("Weakness Practice")){go(Page.PRACTICE)}
                    Outline(L("Recovery Progress")){go(Page.RECOVERY)}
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
    val modes=listOf("weakness" to practiceLabel(s.locale,L("Weakness Practice"),"कमजोरी का अभ्यास"),"coverage_gap" to practiceLabel(s.locale,"Coverage Gap Practice","कवरेज गैप अभ्यास"),
        "subject" to practiceLabel(s.locale,"Subject-wise Practice","विषयवार अभ्यास"),"topic" to practiceLabel(s.locale,"Topic-wise Practice","टॉपिकवार अभ्यास"),
        "smart_mixed" to practiceLabel(s.locale,"Smart Mixed","स्मार्ट मिश्रित अभ्यास"))
    fun contract(key:String)=modeContract.firstOrNull{it.string("key")==key}
    fun contractEnabled(key:String):Boolean=contract(key)?.optBoolean("enabled",fresh) ?:
        (key !in setOf("weakness","coverage_gap","smart_mixed") || fresh)
    val firstMode=when{
        premium && contractEnabled("smart_mixed")->"smart_mixed"
        premium && contractEnabled("weakness")->"weakness"
        premium && contractEnabled("coverage_gap")->"coverage_gap"
        else->"subject"
    }
    var selected by remember(s.examSlug,premium,modeContract.toString(),s.practiceModePreset){mutableStateOf(s.practiceModePreset?.takeIf{contractEnabled(it) && (premium || it in listOf("subject","topic"))} ?: firstMode)}
    var subject by remember(s.examSlug,selected){mutableLongStateOf(0L)}
    var topic by remember(s.examSlug,selected,subject){mutableLongStateOf(0L)}
    val practiceSubjects=server.list("subjects")
    val practiceTopics=if(selected=="topic" && subject>0)server.list("topics").filter{it.long("subject_id")==subject} else emptyList()
    val copy=rememberHomeCopy(s.locale)
    val active=if(server.has("active_session"))listOfNotNull(server.optJSONObject("active_session"))
        else s.practiceHistory.filter{it.string("status") in listOf("active","paused") && it.long("exam_id")==s.examId}
    var focused by remember(s.practiceConceptId,firstMode,s.practiceModePreset){mutableStateOf(
        s.practiceConceptId.takeIf{it>0 && selected==s.practiceModePreset})}
    val focusedSession=focused!=null && selected in setOf("weakness","coverage_gap","smart_mixed")
    val maximum=minOf(server.optInt("max_questions",50),if(focusedSession)20 else 50,if(premium)50 else server.obj("billing_access").optInt("free_practice_remaining",0))
    val initial=server.optInt("default_questions",20).coerceIn(0,maximum.coerceAtLeast(0))
    var count by remember(s.examSlug,initial,maximum,focusedSession){mutableStateOf(initial.toString())}
    var difficulty by remember(s.examSlug){mutableStateOf("adaptive")}
    var availability by remember(s.examSlug,selected,subject,topic,difficulty){mutableIntStateOf(-1)}
    fun title(en:String,hi:String)=practiceLabel(s.locale,en,hi)
    fun choose(key:String){focused=null;selected=key;availability=-1}
    val isPreview=LocalVdaePreviewMode.current

    ScrollPage {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("mode_select") {
                if(s.examSlug.isBlank())ExamPicker(s,vm)
                else {
                    if(active.isNotEmpty())Panel(title("Resume practice","अधूरा अभ्यास जारी रखें")) {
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
                    if(premium && fresh && active.isEmpty()){
                        Panel(when(server.string("analysis_stage")){
                            "initial" -> title("Initial recommendations","शुरुआती सुझाव")
                            "syllabus" -> title("Syllabus practice","सिलेबस अभ्यास")
                            else -> title("Personalized practice","आपके प्रदर्शन पर आधारित अभ्यास")
                        }){
                            Text(title("Concepts to revisit","सुधार के लिए कॉन्सेप्ट")+" · "+(contract("weakness")?.optInt("eligible_concepts")?:0))
                            Text(title("Limited evidence","कम जानकारी वाले कॉन्सेप्ट")+" · "+(contract("coverage_gap")?.optInt("eligible_concepts")?:0))
                        }
                    }
                    Panel(practiceLabel(s.locale,L("Choose Practice Mode"),"अभ्यास मोड चुनें")) {
                        modes.forEach{(key,label) ->
                            val adaptive=key in setOf("weakness","coverage_gap","smart_mixed")
                            val row=contract(key)
                            val serverEnabled=contractEnabled(key)
                            val locked=active.isNotEmpty() || (adaptive && (!premium || !serverEnabled))
                            val eligible=row?.optInt("eligible_concepts",-1) ?: -1
                            Row(Modifier.fillMaxWidth().clickable(enabled=!locked&&!s.busy){choose(key)}
                                .padding(horizontal=4.dp,vertical=2.dp),
                                verticalAlignment=Alignment.CenterVertically){
                                RadioButton(selected=selected==key,onClick={choose(key)},enabled=!locked&&!s.busy)
                                Column(Modifier.weight(1f)){
                                    Text(label,color=if(locked)inkMuted else textInk,
                                        fontWeight=if(selected==key)FontWeight.Bold else FontWeight.Normal)
                                    val detail=when{
                                        active.isNotEmpty()->"Current Practice पूरी करने के बाद उपलब्ध होगा"
                                        adaptive && !premium->"Premium access required"
                                        adaptive && key!="coverage_gap" && !fresh->"Assessment update होने के बाद उपलब्ध होगा"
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
                if(s.examSlug.isNotBlank() && (selected=="subject" || selected=="topic"))Panel(practiceLabel(s.locale,L("Select Subject"),"विषय चुनें")) {
                    if(practiceSubjects.isEmpty()&&!isPreview)EmptyState(copy(R.string.vx_home_center_empty_syllabus)){vm.load(Page.PRACTICE)}
                    practiceSubjects.forEach{entry ->
                        val id=entry.long("id")
                        Row(Modifier.fillMaxWidth().clickable{subject=id;topic=0}
                            .padding(vertical=5.dp),verticalAlignment=Alignment.CenterVertically){
                            RadioButton(selected=subject==id,onClick={subject=id;topic=0})
                            Text(entry.localizedName(s.locale).ifBlank{"Subject $id"},color=textInk)
                        }
                    }
                }
                if(s.examSlug.isNotBlank() && selected=="topic" && subject>0)Panel(copy(R.string.vx_home_center_pick_topic)) {
                    if(practiceTopics.isEmpty())Text(copy(R.string.vx_home_center_no_topics),color=inkMuted)
                    practiceTopics.forEach{entry ->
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
                if(s.examSlug.isNotBlank() && active.isEmpty() && maximum>0)Panel(title("Session settings","अभ्यास की सेटिंग")){
                    OutlinedTextField(value=count,onValueChange={value->
                        if(value.length<=2 && value.all{it.isDigit()}){count=value;availability=-1}
                    },label={Text(title("Questions","प्रश्न")+" (1–$maximum)")},enabled=!s.busy,
                        keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Number),singleLine=true,modifier=Modifier.fillMaxWidth())
                    Text(title("Difficulty","कठिनाई"))
                    Row(Modifier.horizontalScroll(rememberScrollState())){
                        listOf("adaptive" to title("Adaptive","अपने आप"),"easy" to title("Easy","आसान"),
                            "medium" to title("Medium","मध्यम"),"hard" to title("Hard","कठिन")).forEach{(key,label)->
                            TextButton(enabled=!s.busy,onClick={difficulty=key}){Text((if(key==difficulty)"✓ " else "")+label)}
                        }
                    }
                    if(focused!=null)Outline(title("Use all eligible concepts","सभी उपलब्ध कॉन्सेप्ट चुनें"),!s.busy){focused=null;availability=-1}
                    if(availability==0)Text(title("No fresh questions. Try another topic or mode.","नए प्रश्न उपलब्ध नहीं हैं। दूसरा टॉपिक या मोड चुनें।"))
                    if(availability>0)Text(title("$availability fresh questions available. Tap Start again.","$availability नए प्रश्न उपलब्ध हैं। शुरू करने के लिए फिर दबाएँ।"))
                }
                if(s.examSlug.isNotBlank() && active.isEmpty())Primary(practiceLabel(s.locale,L("Start Practice"),"अभ्यास शुरू करें"),!s.busy && quotaAllowed && (count.toIntOrNull()?:0) in (if(focusedSession) 10 else 1)..maximum &&
                    active.isEmpty() && selectedAvailable &&
                    !(selected in setOf("weakness","smart_mixed") && (!fresh || !premium)) &&
                    !(selected=="coverage_gap" && !premium) &&
                    (selected !in listOf("subject","topic") || subject>0) && (selected!="topic" || practiceTopics.any{it.long("id")==topic})){
                    vm.startPractice(selected,
                        subject.takeIf{it>0 && selected in listOf("subject","topic")},
                        topic.takeIf{it>0 && selected=="topic"},
                        focused?.takeIf{selected in setOf("weakness","coverage_gap","smart_mixed")},
                        count.toInt(),difficulty,{available->
                            availability=available
                            if(available>0)count=available.toString()
                        }){go(Page.PLAYER)}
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
        Hero(L("Smart Revision"),"1 / 3 / 7 / 15 दिन • केवल due stages",R.drawable.feature_revision)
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
                    ValueCard(L("Tests"),"${points.size}",brightBlue,Modifier.weight(1f))
                    ValueCard(L("Latest Accuracy"),points.last().opt("accuracy_pct")?.takeUnless{it==JSONObject.NULL}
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
