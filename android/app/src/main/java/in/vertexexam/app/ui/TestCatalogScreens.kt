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

@Composable internal fun HomeScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){ScrollPage {
    Hero("नमस्ते, ${s.me.string("name").ifBlank{"विद्यार्थी"}}!","सही परीक्षा चुनकर आज की तैयारी आगे बढ़ाएँ",R.drawable.dashboard_book)
    ExamPicker(s,vm)
    LaunchedEffect(s.signedIn,s.examSlug){if(s.signedIn && s.examSlug.isNotBlank())vm.refreshActiveMocks()}
    if(s.activeMocks.isNotEmpty())Panel("Resume Active Mock"){
        s.activeMocks.take(3).forEach{attempt ->
            val id=attempt.long("id")
            Primary("Resume Attempt #$id",!s.busy && id>0){vm.resume(SessionKind.MOCK,id){go(Page.PLAYER)}}
        }
    }
    Row(horizontalArrangement=Arrangement.spacedBy(9.dp)) {
        listOf(Triple("Mock Tests",R.drawable.feature_mock_test,Page.CENTER),
            Triple("Smart Practice",R.drawable.feature_smart_practice,Page.PRACTICE),
            Triple("Weakness",R.drawable.feature_weakness,Page.WEAKNESS)).forEach { (label,image,page)->
            Panel("",Modifier.weight(1f).clickable{go(page)}) {
                Image(painterResource(image),label,Modifier.size(46.dp).align(Alignment.CenterHorizontally))
                Text(label,style=MaterialTheme.typography.labelSmall,color=textInk,textAlign=TextAlign.Center,modifier=Modifier.fillMaxWidth())
            }
        }
    }
    Panel("Continue Learning") {
        Primary("Open Test Center",enabled=s.examSlug.isNotBlank()){go(Page.CENTER)}
        Outline("Performance Analysis"){go(Page.ANALYTICS)}
    }
    Panel("Learning tools"){
        listOf(Triple("Recovery",R.drawable.feature_revision,Page.RECOVERY),
            Triple("Revision",R.drawable.feature_revision,Page.REVISION),
            Triple("Results",R.drawable.feature_analytics,Page.HISTORY)).forEach{(name,asset,page)->
            Row(Modifier.fillMaxWidth().clickable{go(page)}.padding(vertical=8.dp),verticalAlignment=Alignment.CenterVertically){
                Image(painterResource(asset),null,Modifier.size(40.dp));Spacer(Modifier.width(12.dp))
                Text(name,Modifier.weight(1f),color=textInk,fontWeight=FontWeight.Medium)
                Icon(Icons.Default.ChevronRight,null,tint=brightBlue)
            }
        }
    }
} }
@Composable internal fun CenterScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){ScrollPage {
    Hero("Test Center","Exam-wise Full, Subject, Topic, PYQ और Live Mock Tests",R.drawable.feature_mock_test)
    if(s.examSlug.isBlank()) ExamPicker(s,vm)
    else {
        Panel("Test Categories") {
            listOf("full" to "Full Mock Test","expert" to "Expert Mock (Premium)","subject" to "Subject Test","topic" to "Topic Test","pyq" to "Previous Year","live" to "Live Test").forEach{(kind,title)->
                Row(Modifier.fillMaxWidth().clickable{vm.chooseMockType(kind);go(Page.MOCKS)}.padding(vertical=10.dp),verticalAlignment=Alignment.CenterVertically){
                    Icon(Icons.Default.Assignment,null,tint=brightBlue);Spacer(Modifier.width(12.dp))
                    Text(title,Modifier.weight(1f),color=textInk);Badge(kind)
                }
            }
        }
        Primary("Browse Published Mock Tests"){vm.chooseMockType("");go(Page.MOCKS)}
    }
} }
@Composable internal fun MocksScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val mocks=s.payload.list()
    ScrollPage {
        Hero("Mock Test Library","केवल प्रकाशित और उपलब्ध Tests",R.drawable.feature_mock_test)
        Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
            if(s.mockFilter.isNotBlank())Badge("${s.mockFilter} tests")
            TextButton(onClick={vm.chooseMockType("");vm.load(Page.MOCKS)}){Text("All Tests")}
        }
        if(s.examSlug.isBlank())ExamPicker(s,vm)
        if(mocks.isEmpty())EmptyState("इस परीक्षा के लिए अभी कोई published test उपलब्ध नहीं है",{vm.load(Page.MOCKS)})
        mocks.forEach{mock->
            Panel(mock.optHuman("name_hi","name_en").ifBlank{"Mock Test"}){
                Row(horizontalArrangement=Arrangement.spacedBy(6.dp)){
                    Badge(mock.string("type"));Badge("${mock.optInt("question_count")} Questions",green)
                }
                Text("Duration: ${mock.optInt("duration_seconds")/60} min",color=inkMuted)
                val expert=mock.string("type")=="expert" || mock.optBoolean("premium_only",false)
                val locked=!s.premiumAccess && (expert || !mock.optBoolean("is_free",false))
                if(locked) {
                    Badge(if(expert)"Expert Mock • Premium Only" else "Premium Only",orange)
                    Outline("Unlock with Premium"){go(Page.PLANS)}
                } else Primary("View Instructions",!s.busy){vm.openMock(mock);go(Page.INSTRUCTIONS)}
            }
        }
    }
}
@Composable internal fun InstructionsScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    var consent by remember{mutableStateOf(false)}
    val instructions=s.payload
    ScrollPage {
        Hero("Test Instructions","कृपया शुरू करने से पहले नियम ध्यान से पढ़ें")
        Panel(s.selectedMock.optHuman("name_hi","name_en")){
            Text("Total Questions: ${instructions.optInt("question_count")}")
            Text("Time: ${instructions.optInt("duration_seconds")/60} minutes")
            instructions.obj("marks").let{m->
                listOf("correct_marks" to "Correct","wrong_marks" to "Wrong","explicit_skip_marks" to "E / Not Attempted",
                    "blank_marks" to "Unanswered").forEach{(field,label)->
                    if(m.has(field))Text("$label: ${m.opt(field)}",style=MaterialTheme.typography.bodyMedium)
                }
            }
            Text(instructions.optHuman("instructions_hi","instructions_en").ifBlank { "Question palette, timer और marking scheme server rules के अनुसार चलेंगे।" })
            Row(verticalAlignment=Alignment.CenterVertically){
                Checkbox(consent,{consent=it});Text("मैंने परीक्षा के निर्देश पढ़ लिए हैं",style=MaterialTheme.typography.bodyMedium)
            }
            val expert=s.selectedMock.string("type")=="expert" || s.selectedMock.optBoolean("premium_only",false)
            val locked=!s.premiumAccess && (expert || !s.selectedMock.optBoolean("is_free",false))
            if(locked) {
                Badge(if(expert)"Expert Mock • Premium Only" else "Premium Only",orange)
                Primary("Unlock with Premium"){go(Page.PLANS)}
            } else Primary("Start / Resume Test",consent && !s.busy && s.selectedMock.long("id")>0){vm.startMock{go(Page.PLAYER)}}
        }
    }
}
