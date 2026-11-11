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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import `in`.vertexexam.core.adaptive.VertexAdaptivePolicy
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

internal val textInk:Color
    @Composable get() = MaterialTheme.colorScheme.onSurface
internal val brightBlue=VertexColors.RoyalBlue
internal val fadeBlue:Color
    @Composable get() = MaterialTheme.colorScheme.primary.copy(alpha=.15f)
internal val orange=VertexColors.Orange
internal val green=VertexColors.Emerald
internal val red=VertexColors.Danger
internal val purple=VertexColors.Purple
internal val inkMuted:Color
    @Composable get() = MaterialTheme.colorScheme.onSurface.copy(alpha=.70f)
internal val background:Color
    @Composable get() = MaterialTheme.colorScheme.background
private val authPages=setOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT)
private val bottomTabs=listOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)

@Composable
fun NativeApp(vm:NativeViewModel) {
    val state by vm.ui.collectAsState()
    val nav=rememberNavController()
    val currentRoute=nav.currentBackStackEntryAsState().value?.destination?.route
    val current=runCatching { Page.valueOf(currentRoute ?: Page.WELCOME.name) }.getOrDefault(Page.WELCOME)
    var pendingNavigation by remember { mutableStateOf<Page?>(null) }
    fun commitNavigation(page:Page) {
        // Sensitive screens must not remain in the Android back stack after auth changes.
        nav.navigate(page.name) {
            launchSingleTop=true
            if(page==Page.LOGIN || page==Page.WELCOME || page==Page.ADDRESS || page==Page.HOME && current in authPages){
                popUpTo(nav.graph.id){inclusive=true}
                restoreState=false
            }else restoreState=true
        }
    }
    fun go(page:Page) {
        if(state.signedIn && !state.addressComplete && page !in authPages && page!=Page.ADDRESS){commitNavigation(Page.ADDRESS);return}
        if(current==Page.PLAYER && state.dirty && page!=Page.PLAYER)pendingNavigation=page
        else commitNavigation(page)
    }
    if(pendingNavigation!=null)AlertDialog(onDismissRequest={pendingNavigation=null},
        title={Text("Unsaved answer")},
        text={Text("Leave करने से पहले server पर answer Save करें, या अपने unsaved बदलाव छोड़ें।")},
        confirmButton={TextButton(onClick={
            val target=pendingNavigation!!;pendingNavigation=null
            vm.save(next=false){commitNavigation(target)}
        }){Text("Save & Leave")}},
        dismissButton={
            Row {
                TextButton(onClick={
                    val target=pendingNavigation!!;pendingNavigation=null
                    vm.discardUnsavedSelection();commitNavigation(target)
                }){Text("Discard")}
                TextButton(onClick={pendingNavigation=null}){Text("Stay")}
            }
        })
    LaunchedEffect(current) {vm.onPage(current)}
    LaunchedEffect(state.signedIn,state.addressComplete,current) {
        if(state.signedIn && !state.addressComplete && current!=Page.ADDRESS)go(Page.ADDRESS)
        else if(state.signedIn && state.addressComplete && (current in authPages || current==Page.ADDRESS))go(Page.HOME)
        else if(!state.signedIn && current !in authPages)go(Page.LOGIN)
    }
    Scaffold(
        containerColor=background,
        topBar={if(current !in authPages && current !in setOf(Page.PLAYER,Page.REVIEW,Page.ADDRESS)) TopHeader(current,state.examName,::go)},
        bottomBar={if(current !in authPages && current !in setOf(Page.PLAYER,Page.REVIEW,Page.ADDRESS)) NavigationBar(containerColor=MaterialTheme.colorScheme.surface) {
            bottomTabs.forEach{page ->
                NavigationBarItem(selected=current==page,onClick={go(page)},
                    icon={Icon(when(page){Page.HOME->Icons.Default.Home;Page.CENTER->Icons.Default.MenuBook;
                        Page.WEAKNESS->Icons.Default.Psychology;Page.HISTORY->Icons.Default.QueryStats;
                        else->Icons.Default.Person},null)},
                    label={Text(when(page){Page.HOME->"Home";Page.CENTER->"Tests";Page.WEAKNESS->"Weakness";
                        Page.HISTORY->"Results";else->"Profile"})})
            }
        }}
    ) {padding ->
        Column(Modifier.fillMaxSize().padding(padding)) {
            if(state.busy) LinearProgressIndicator(Modifier.fillMaxWidth(),color=brightBlue)
            state.error?.let {AlertBar(it,true,vm::clearError)}
            state.info?.let{AlertBar(it,false,vm::clearError)}
            NavHost(navController=nav,startDestination=Page.WELCOME.name,modifier=Modifier.weight(1f)) {
                Page.entries.forEach{page->composable(page.name){
                    ScreenBody(page,state,vm,::go,nav)
                }}
            }
        }
    }
}

@Composable internal fun AlertBar(message:String,error:Boolean,onClose:()->Unit) {
    Row(Modifier.fillMaxWidth().background(if(error)Color(0xFFFFE8E7) else Color(0xFFE5F7EF))
        .padding(12.dp),verticalAlignment=Alignment.CenterVertically){
        Text(message,Modifier.weight(1f),color=if(error)red else green,style=MaterialTheme.typography.bodySmall)
        IconButton(onClose,modifier=Modifier.size(32.dp)){Icon(Icons.Default.Close,"Close")}
    }
}

@Composable internal fun TopHeader(page:Page,exam:String,go:(Page)->Unit){
    Row(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surface).padding(horizontal=12.dp,vertical=8.dp),
        verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)) {
        Image(painterResource(R.drawable.vertex_brand_logo),"Vertex Exam",Modifier.size(46.dp))
        Column(Modifier.weight(1f)) {
            Text(page.title,color=textInk,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
            if(exam.isNotBlank())Text(exam,color=inkMuted,style=MaterialTheme.typography.labelSmall,maxLines=1)
        }
        IconButton({go(Page.NOTIFICATIONS)}){Icon(Icons.Default.Notifications,"Notifications",tint=brightBlue)}
        IconButton({go(Page.SETTINGS)}){Icon(Icons.Default.Settings,"Settings",tint=textInk)}
    }
}

@Composable internal fun PageTitle(title:String,sub:String?=null) {
    Column(verticalArrangement=Arrangement.spacedBy(5.dp)) {
        Text(title,style=MaterialTheme.typography.headlineSmall,color=textInk,fontWeight=FontWeight.ExtraBold)
        if(!sub.isNullOrBlank())Text(sub,color=inkMuted,style=MaterialTheme.typography.bodyMedium)
    }
}
@Composable internal fun Hero(title:String,subtitle:String,icon:Int?=null){
    Row(Modifier.fillMaxWidth().background(Brush.horizontalGradient(listOf(brightBlue,Color(0xFF12358B))),RoundedCornerShape(24.dp))
        .padding(18.dp),verticalAlignment=Alignment.CenterVertically) {
        Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(8.dp)) {
            Text(title,color=Color.White,fontWeight=FontWeight.ExtraBold,style=MaterialTheme.typography.titleLarge)
            Text(subtitle,color=Color.White.copy(alpha=.91f),style=MaterialTheme.typography.bodySmall)
        }
        if(icon!=null)Image(painterResource(icon),null,Modifier.size(84.dp),contentScale=ContentScale.Fit)
    }
}
@Composable internal fun Panel(title:String,modifier:Modifier=Modifier,content:@Composable ColumnScope.()->Unit){
    Card(modifier.fillMaxWidth(),shape=RoundedCornerShape(20.dp),
        colors=CardDefaults.cardColors(containerColor=MaterialTheme.colorScheme.surface),
        elevation=CardDefaults.cardElevation(defaultElevation=2.dp)) {
        Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
            if(title.isNotBlank())Text(title,fontWeight=FontWeight.Bold,color=textInk,style=MaterialTheme.typography.titleMedium)
            content()
        }
    }
}
@Composable internal fun Primary(label:String,enabled:Boolean=true,onClick:()->Unit){
    VertexGradientButton(label=label,onClick=onClick,enabled=enabled,modifier=Modifier.fillMaxWidth())
}
@Composable internal fun Outline(label:String,enabled:Boolean=true,onClick:()->Unit){
    OutlinedButton(onClick=onClick,enabled=enabled,modifier=Modifier.fillMaxWidth().heightIn(min=46.dp),
        shape=RoundedCornerShape(15.dp)){Text(label)}
}
@Composable internal fun EmptyState(message:String,onRefresh:(()->Unit)?=null) {
    Panel("") {
        Icon(Icons.Default.Info,null,tint=inkMuted,modifier=Modifier.size(30.dp))
        Text(message,color=inkMuted)
        if(onRefresh!=null)Outline("Refresh",onClick=onRefresh)
    }
}
@Composable internal fun ScrollPage(content:@Composable ColumnScope.()->Unit) {
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val sizeClass=VertexAdaptivePolicy.sizeClass(maxWidth.value.toInt())
        val maxContent=when(sizeClass){
            `in`.vertexexam.core.adaptive.VertexSizeClass.Compact -> 580.dp
            `in`.vertexexam.core.adaptive.VertexSizeClass.Medium -> 760.dp
            `in`.vertexexam.core.adaptive.VertexSizeClass.Expanded -> 1100.dp
        }
        val horizontal=when(sizeClass){
            `in`.vertexexam.core.adaptive.VertexSizeClass.Compact -> 12.dp
            else -> 24.dp
        }
        Column(Modifier.widthIn(max=maxContent).fillMaxWidth().align(Alignment.TopCenter)
            .verticalScroll(rememberScrollState()).padding(horizontal=horizontal,vertical=16.dp),
            verticalArrangement=Arrangement.spacedBy(14.dp),content=content)
    }
}
@Composable internal fun SecureInput(value:String,onChange:(String)->Unit,label:String,hidden:Boolean=false,number:Boolean=false){
    OutlinedTextField(value=value,onValueChange=onChange,label={Text(label)},singleLine=true,
        visualTransformation=if(hidden)PasswordVisualTransformation() else androidx.compose.ui.text.input.VisualTransformation.None,
        keyboardOptions=KeyboardOptions(keyboardType=if(number)KeyboardType.Number else if(hidden)KeyboardType.Password else KeyboardType.Text),
        shape=RoundedCornerShape(14.dp),modifier=Modifier.fillMaxWidth())
}
internal fun JSONObject.list(key:String="data"):List<JSONObject> =
    (optJSONArray(key) ?: optJSONObject(key)?.optJSONArray("data") ?: optJSONArray("items") ?: JSONArray()).objects()
internal fun JSONObject.optHuman(vararg keys:String):String = keys.firstNotNullOfOrNull{key ->
    val s=string(key);s.ifBlank{null}
}.orEmpty()
@Composable internal fun Badge(text:String,tint:Color=brightBlue) {
    Surface(color=tint.copy(alpha=.12f),shape=RoundedCornerShape(50.dp)) {
        Text(text,Modifier.padding(horizontal=9.dp,vertical=5.dp),color=tint,style=MaterialTheme.typography.labelSmall)
    }
}
@Composable internal fun ValueCard(label:String,value:String,tint:Color=brightBlue,modifier:Modifier=Modifier) {
    Card(modifier,shape=RoundedCornerShape(17.dp),colors=CardDefaults.cardColors(containerColor=tint.copy(alpha=.09f))){
        Column(Modifier.padding(12.dp),verticalArrangement=Arrangement.spacedBy(5.dp)) {
            Text(value,color=tint,fontWeight=FontWeight.ExtraBold,style=MaterialTheme.typography.titleLarge)
            Text(label,color=textInk,style=MaterialTheme.typography.labelSmall)
        }
    }
}

@Composable internal fun ScreenBody(page:Page,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,nav:NavHostController) {
    when(page){
        Page.WELCOME -> Welcome(go)
        Page.ADDRESS -> AddressCompletionScreen(s,vm,go)
        Page.ADDRESS_CHANGE -> AddressCompletionScreen(s,vm,go,change=true)
        Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT -> AuthScreen(page,s,vm,go)
        Page.HOME -> HomeScreen(s,vm,go)
        Page.CENTER -> CenterScreen(s,vm,go)
        Page.MOCKS -> MocksScreen(s,vm,go)
        Page.INSTRUCTIONS -> InstructionsScreen(s,vm,go)
        Page.PLAYER -> PlayerScreen(s,vm,go)
        Page.RESULT -> ResultScreen(s,vm,go)
        Page.REVIEW -> UpgradedReviewScreen(s,vm)
        Page.LEADERBOARD -> LeaderboardScreen(s,vm)
        Page.HISTORY -> HistoryScreen(s,vm,go)
        Page.WEAKNESS -> WeaknessScreen(s,vm,go)
        Page.CONCEPT -> ConceptScreen(s,vm,go)
        Page.PRACTICE -> PracticeScreen(s,vm,go)
        Page.RECOVERY -> RecoveryScreen(s,vm,go)
        Page.REVISION -> RevisionScreen(s,vm,go)
        Page.ANALYTICS -> AnalyticsScreen(s,vm)
        Page.BOOKMARKS -> BookmarksScreen(s,vm,go)
        Page.PROFILE -> ProfileScreen(s,vm,go)
        Page.EDIT_PROFILE -> EditProfileScreen(s,vm)
        Page.PLANS -> BillingScreen()
        Page.NOTIFICATIONS -> NotificationsScreen(s,vm)
        Page.SETTINGS -> SettingsScreen(s,vm,go)
    }
}

@Composable internal fun ExamPicker(s:NativeUiState,vm:NativeViewModel){
    Panel("अपनी परीक्षा चुनें") {
        if(s.exams.isEmpty())EmptyState("Published exams अभी उपलब्ध नहीं हैं",vm::refreshExams)
        else s.exams.forEach{exam ->
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).clickable{vm.chooseExam(exam)}
                .padding(vertical=4.dp),verticalAlignment=Alignment.CenterVertically) {
                RadioButton(selected=exam.slug==s.examSlug,onClick={vm.chooseExam(exam)})
                Text(exam.name.ifBlank{exam.slug},Modifier.weight(1f),color=textInk)
            }
        }
    }
}
