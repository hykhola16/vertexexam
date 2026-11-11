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

@Composable internal fun ResultScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    val summary=s.payload.obj("summary").takeIf{it.length()>0} ?: s.payload
    ScrollPage {
        Hero("Your Result","आपकी परीक्षा का परिणाम",R.drawable.feature_analytics)
        if(summary.length()==0 || summary.string("status")=="result_pending_release")EmptyState("Result अभी जारी नहीं हुआ है",{vm.load(Page.RESULT)})
        else {
            Panel("Score") {
                if(s.sessionKind==SessionKind.MOCK){
                    VerifiedScoreRing(summary.opt("score")?.toString() ?: "",
                        summary.opt("maximum_score")?.toString() ?: "")
                } else if(s.sessionKind==SessionKind.RECOVERY){
                    val grade=summary.obj("score")
                    Badge(if(grade.optBoolean("passed"))"Recovery Verified" else "Keep Practicing",
                        if(grade.optBoolean("passed"))green else orange)
                    Text("Recovery status: ${summary.string("recovery_status")}",color=textInk)
                } else {
                    val count=summary.obj("counts")
                    Text("Practice session • ${summary.string("mode")}",color=brightBlue,fontWeight=FontWeight.Bold)
                    if(summary.has("accuracy_bps") && !summary.isNull("accuracy_bps"))
                        Badge("Accuracy: ${summary.optInt("accuracy_bps")/100}%",green)
                }
                if(summary.has("accuracy_pct"))Badge("Accuracy ${summary.opt("accuracy_pct")}%",green)
                val countSource=if(s.sessionKind==SessionKind.RECOVERY)summary.obj("score")
                    else if(s.sessionKind==SessionKind.PRACTICE)summary.obj("counts") else summary
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    ValueCard("Correct",countSource.opt("correct")?.toString() ?: "—",green,Modifier.weight(1f))
                    ValueCard("Wrong",countSource.opt("wrong")?.toString() ?: "—",red,Modifier.weight(1f))
                    ValueCard("Explicit Skip",countSource.opt("explicit_skip")?.toString() ?: "—",purple,Modifier.weight(1f))
                }
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    ValueCard("Visited Blank",countSource.opt("visited_blank")?.toString() ?: "—",orange,Modifier.weight(1f))
                    ValueCard("Not Visited",countSource.opt("not_visited")?.toString() ?: "—",inkMuted,Modifier.weight(1f))
                }
            }
            s.payload.obj("breakdown").let {breakdown->
                if(breakdown.length()>0)Panel("Performance Breakdown") {
                    listOf("subjects","topics","difficulty").forEach{key->
                        if(breakdown.array(key).length()>0)Text("${key.replaceFirstChar {it.uppercase() }}: ${breakdown.array(key).length()} sections",color=textInk)
                    }
                }
            }
        }
        Primary("Answer Review"){go(Page.REVIEW)}
        if(s.sessionKind==SessionKind.MOCK)Outline("Published Leaderboard"){go(Page.LEADERBOARD)}
        Outline("Test History"){go(Page.HISTORY)}
    }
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

@Composable internal fun LeaderboardScreen(s:NativeUiState,vm:NativeViewModel){
    val data=s.payload
    val entries=s.leaderboardRows
    ScrollPage {
        Hero("Live Test Leaderboard","Rankings केवल server द्वारा publish होने के बाद",R.drawable.feature_live_test)
        if(entries.isEmpty())EmptyState("Leaderboard अभी publish नहीं हुआ है, या आप eligible participant नहीं हैं",{vm.load(Page.LEADERBOARD)})
        else {
            Panel("Your Rank") {
                data.opt("your_rank")?.takeIf{it!=JSONObject.NULL}?.let{Badge("#${it}",brightBlue)}
                if(data.has("your_percentile_pct"))Text("Percentile: ${data.opt("your_percentile_pct")}",color=inkMuted)
            }
            Panel("Rankings") {
                Row(horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                    entries.take(3).forEach {person ->
                        Box(Modifier.weight(1f)) {ValueCard("Rank #${person.optInt("rank")}",
                            person.string("student_label"),if(person.optBoolean("is_you"))green else brightBlue)}
                    }
                }
                entries.forEach{person->
                    Row(Modifier.fillMaxWidth().padding(vertical=6.dp),verticalAlignment=Alignment.CenterVertically){
                        Badge("#${person.optInt("rank")}",if(person.optBoolean("is_you"))green else orange)
                        Spacer(Modifier.width(10.dp))
                        Text(person.string("student_label"),Modifier.weight(1f),color=textInk)
                        Text(person.opt("score")?.toString() ?: "—",fontWeight=FontWeight.Bold,color=brightBlue)
                    }
                    HorizontalDivider(color=fadeBlue)
                }
            }
            if(s.nextLeaderboardPage!=null)Primary("More rankings",!s.busy){vm.loadMoreLeaderboard()}
        }
    }
}

@Composable internal fun HistoryScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    // A submitted attempt links to its frozen result; active attempt resumes its frozen paper.
    val rows=s.historyRows
    ScrollPage {
        Hero("Test History","अपने पिछले attempts और results देखें",R.drawable.feature_analytics)
        Outline("View Server Results"){vm.loadResults()}
        if(s.showResultHistory)Panel("Official published results") {
            if(s.resultRows.isEmpty())Text("कोई released result उपलब्ध नहीं है",color=inkMuted)
            s.resultRows.forEach{row ->
                Text("Attempt #${row.long("attempt_id")} • ${row.opt("score")?.toString() ?: row.string("status")}",color=textInk)
            }
        }
        if(rows.isEmpty())EmptyState("आपने अभी कोई Test attempt नहीं किया है",{vm.load(Page.HISTORY)})
        rows.forEach{item->
            val attempt=item.long("attempt_id").takeIf{it>0} ?: item.long("id")
            val status=item.string("status")
            Panel(item.optHuman("name_hi","name_en").ifBlank{"Attempt #$attempt"}) {
                Badge(status.ifBlank{"Recorded"},if(status=="active")orange else green)
                item.opt("score")?.takeIf{it!=JSONObject.NULL}?.let{Text("Score: $it",color=brightBlue)}
                item.string("started_at").takeIf{it.isNotBlank()}?.let{Text("Started: $it",color=inkMuted)}
                Primary(if(status=="active")"Resume Test" else "View Result",!s.busy && attempt>0){
                    if(status=="active")vm.resume(SessionKind.MOCK,attempt){go(Page.PLAYER)}
                    else vm.openFinishedAttempt(attempt){go(Page.RESULT)}
                }
            }
        }
        if(s.nextHistoryPage!=null)Primary("Load more attempts",!s.busy){vm.loadMoreHistory()}
    }
}
