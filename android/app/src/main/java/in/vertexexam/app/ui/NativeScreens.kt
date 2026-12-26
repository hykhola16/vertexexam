package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.BuildConfig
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
import androidx.compose.ui.semantics.clearAndSetSemantics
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

/**
 * Developer preview controls are opt-in even in a debug APK.  This keeps
 * App Builder wiring available for an explicitly enabled preview build while
 * preventing VDAE labels, codes and diagnostics from leaking into student UI.
 */
internal fun vdaeDeveloperToolsEnabled(): Boolean =
    BuildConfig.DEBUG && (BuildConfig.VDAE_HOME_PILOT || BuildConfig.VDAE_SCREEN_PRESENTATIONS)

/** Address is an optional Edit Profile setting and never gates sign-in or student pages. */
internal fun guardedStudentDestination(signedIn:Boolean,addressComplete:Boolean,requested:Page):Page = requested

@Composable
fun NativeApp(vm:NativeViewModel) {
    val state by vm.ui.collectAsState()
    // SDUI-06: independent presentation-only release channel, opt-in and fail-closed.
    val shellVm: VdaeScreenPresentationViewModel = androidx.hilt.navigation.compose.hiltViewModel()
    val shellState by shellVm.repository.active.collectAsState()
    val draftPreview by shellVm.draft.collectAsState()
    val draftImages by shellVm.draftImages.collectAsState()
    val draftError by shellVm.error.collectAsState()
    var showVdaePreviewDialog by remember { mutableStateOf(false) }
    var vdaePreviewCode by remember { mutableStateOf("") }
    var showDeveloperTools by remember { mutableStateOf(false) }
    val screenLifecycle = LocalLifecycleOwner.current.lifecycle
    DisposableEffect(screenLifecycle,shellVm) {
        val observer=LifecycleEventObserver { _,event ->
            if(event==Lifecycle.Event.ON_RESUME) shellVm.onResumeOrNavigate()
        }
        screenLifecycle.addObserver(observer)
        onDispose { screenLifecycle.removeObserver(observer) }
    }

    val nav=rememberNavController()
    val currentRoute=nav.currentBackStackEntryAsState().value?.destination?.route
    val current=runCatching { Page.valueOf(currentRoute ?: Page.WELCOME.name) }.getOrDefault(Page.WELCOME)
    var pendingNavigation by remember { mutableStateOf<Page?>(null) }
    fun commitNavigation(page:Page) {
        // Sensitive screens must not remain in the Android back stack after auth changes.
        nav.navigate(page.name) {
            launchSingleTop=true
            if(page==Page.LOGIN || page==Page.WELCOME || page==Page.HOME && current in authPages){
                popUpTo(nav.graph.id){inclusive=true}
                restoreState=false
            }else restoreState=true
        }
    }
    fun go(page:Page) {
        val destination=guardedStudentDestination(state.signedIn,state.addressComplete,page)
        if(current==Page.PLAYER && state.dirty && destination!=Page.PLAYER)pendingNavigation=destination
        else commitNavigation(destination)
    }
    if(pendingNavigation!=null)AlertDialog(onDismissRequest={pendingNavigation=null},
        title={Text("Unsaved answer")},
        text={Text("Leave करने से पहले server पर answer Save करें, या अपने unsaved बदलाव छोड़ें।")},
        confirmButton={TextButton(onClick={
            val target=pendingNavigation!!;pendingNavigation=null
            vm.save(next=false){commitNavigation(target)}
        }){Text(L("Save & Leave"))}},
        dismissButton={
            Row {
                TextButton(onClick={
                    val target=pendingNavigation!!;pendingNavigation=null
                    vm.discardUnsavedSelection();commitNavigation(target)
                }){Text(L("Discard"))}
                TextButton(onClick={pendingNavigation=null}){Text(L("Stay"))}
            }
        })
    LaunchedEffect(current) {
        vm.onPage(current)
        shellVm.onResumeOrNavigate()
    }
    LaunchedEffect(state.signedIn,state.addressComplete,currentRoute) {
        if(currentRoute==null)return@LaunchedEffect // navigation graph is not ready yet
        if(state.signedIn && (current in authPages))go(Page.HOME)
        else if(!state.signedIn && current !in authPages)go(Page.LOGIN)
    }
    if(vdaeDeveloperToolsEnabled() && showVdaePreviewDialog) AlertDialog(
        onDismissRequest={showVdaePreviewDialog=false},
        title={Text("Preview any saved App Builder screen")},
        text={Column {
            Text("One-time code from Admin → App Builder → selected screen. Student actions are disabled in preview.")
            OutlinedTextField(value=vdaePreviewCode,onValueChange={vdaePreviewCode=it.take(37)},
                label={Text("VDAE test code")},singleLine=true)
        }},
        confirmButton={TextButton(onClick={
            showVdaePreviewDialog=false;shellVm.openPreview(vdaePreviewCode.trim());vdaePreviewCode=""
        }){Text("Open")}},
        dismissButton={TextButton(onClick={showVdaePreviewDialog=false}){Text(L("Cancel"))}}
    )
    Scaffold(
        modifier=Modifier.fillMaxSize().windowInsetsPadding(WindowInsets.safeDrawing),
        // The outer safeDrawing inset owns status/navigation bars and display cutouts.
        // Keeping Scaffold's inner insets at zero prevents double padding on Android 15.
        contentWindowInsets=WindowInsets(0,0,0,0),
        containerColor=background,
        topBar={if(current !in authPages && current !in setOf(Page.HOME,Page.PLAYER,Page.REVIEW,Page.ADDRESS_CHANGE))
            if(current==Page.CENTER || current==Page.INSTRUCTIONS) UI03ExamHeader(current,state.locale,::go,state.fromCenter)
            else if(isSharedMainPage(current)) SharedMainHeader(current,state.locale,::go)
            else if(isContextualDetailPage(current)) ContextualDetailHeader(current,state.locale,::go)
            else if(isUI05AccountPage(current)) UI05AccountHeader(current,state.locale,::go) {showDeveloperTools=!showDeveloperTools}
            else if(isUI04PremiumPage(current)) UI04PremiumHeader(current,state.locale,::go)
            else UI02TopHeader(current,state.locale,state.examName,::go) {showDeveloperTools=!showDeveloperTools}},
        bottomBar={if(current !in authPages && current !in setOf(Page.PLAYER,Page.REVIEW,Page.ADDRESS_CHANGE,Page.INSTRUCTIONS)) {
            if(current==Page.MOCKS) UI03ExamBottomNavigation(current,::go)
            else UI02BottomNavigation(current,state.locale,::go)
        }}
    ) {padding ->
        Column(Modifier.fillMaxSize().padding(padding)) {
            state.error?.let { message ->
                // UI-06: do not alter protected Player, Practice, Result or Review presentation.
                val protectedErrorUi = current in setOf(Page.PLAYER, Page.RESULT, Page.RESULT_DETAILS, Page.REVIEW)
                if (current == Page.HOME) {
                    val copy = rememberHomeCopy(state.locale)
                    AlertBar(homeErrorText(message,copy),true,vm::clearError)
                } else AlertBar(if (protectedErrorUi) message else ui06StudentError(message),true,vm::clearError)
            }
            state.info?.let{AlertBar(it,false,vm::clearError)}
            if(vdaeDeveloperToolsEnabled() && showDeveloperTools && current !in authPages && current !in setOf(Page.ADDRESS_CHANGE)) {
                Row(Modifier.fillMaxWidth().padding(horizontal=8.dp),
                    verticalAlignment=Alignment.CenterVertically) {
                    Text("VDAE v4",style=MaterialTheme.typography.labelSmall,modifier=Modifier.weight(1f))
                    draftError?.let{Text(it,style=MaterialTheme.typography.labelSmall,
                        color=MaterialTheme.colorScheme.error)}
                    TextButton(onClick={showVdaePreviewDialog=true}){Text("Preview code")}
                    if(draftPreview!=null)TextButton(onClick=shellVm::closePreview){Text("Exit preview")}
                }
            }
            if(vdaeDeveloperToolsEnabled() && draftPreview!=null) {
                val doc=draftPreview!!
                if(doc.mode=="protected") {
                    SduiProtectedTheme(doc) {
                        Column(Modifier.fillMaxSize().padding(24.dp)) {
                            Text("Protected design preview · ${doc.screenId}",style=MaterialTheme.typography.titleLarge,
                                color=MaterialTheme.colorScheme.primary)
                            Text("Theme preview only. Login, timer, questions, OTP and payments remain in the compiled native app.")
                        }
                    }
                } else {
                    val target=runCatching{Page.valueOf(doc.screenId)}.getOrDefault(Page.WELCOME)
                    val loaded=state.pagePayloads[target] ?: JSONObject()
                    val snapshot=state.copy(currentPage=target,payload=loaded)
                    SduiScreenShell(doc,snapshot,preview=true,previewImages=draftImages) {
                        // Real compiled native layout, populated from a read-only already-loaded snapshot.
                        // No ViewModel page load, no navigation, no student action callbacks.
                        if(target in setOf(Page.CENTER,Page.MOCKS,Page.WEAKNESS,Page.ANALYTICS,
        Page.CONCEPT,Page.RECOVERY,Page.REVISION,Page.NOTIFICATIONS,
        Page.LEADERBOARD,Page.HISTORY,Page.BOOKMARKS,Page.PROFILE,
        Page.RESULT,Page.RESULT_DETAILS,Page.SETTINGS,Page.PRACTICE))
                            NativeScreenBody(target,snapshot,vm,{},nav,doc)
                        else if(target==Page.PLANS) {
                            Text("Billing screen uses protected Google Play services. Device-only preview required.")
                        } else NativeScreenBody(target,snapshot,vm,{},nav)
                    }
                }
            } else CompositionLocalProvider(LocalUI02DeveloperTools provides showDeveloperTools) {
                val start=remember { if(!state.signedIn)Page.WELCOME else Page.HOME }
                NavHost(navController=nav,startDestination=start.name,modifier=Modifier.weight(1f)) {
                    Page.entries.forEach{page->composable(page.name){
                        ScreenBody(page,state,vm,::go,nav,shellState.bundle?.screens?.get(page.name))
                    }}
                }
            }
        }
    }
}

@Composable internal fun AlertBar(message:String,error:Boolean,onClose:()->Unit) {
    Row(Modifier.fillMaxWidth().background(if(error)Color(0xFFFFE8E7) else Color(0xFFE5F7EF))
        .padding(12.dp),verticalAlignment=Alignment.CenterVertically){
        Text(message,Modifier.weight(1f),color=if(error)red else green,style=MaterialTheme.typography.bodySmall)
        IconButton(onClose,modifier=Modifier.size(32.dp)){Icon(Icons.Default.Close,rememberHomeCopy(UiLocale.code)(R.string.vx_home_dismiss))}
    }
}

@Composable internal fun TopHeader(page:Page,exam:String,go:(Page)->Unit){
    Row(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surface).padding(horizontal=12.dp,vertical=8.dp),
        verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)) {
        Image(painterResource(R.drawable.vertex_brand_symbol),"Vertex Exam",Modifier.size(46.dp))
        Column(Modifier.weight(1f)) {
            Text(page.title,color=textInk,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
            if(exam.isNotBlank())Text(exam,color=inkMuted,style=MaterialTheme.typography.labelSmall,maxLines=1)
        }
        IconButton({go(Page.NOTIFICATIONS)}){Icon(Icons.Default.Notifications,L("Notifications"),tint=brightBlue)}
        IconButton({go(Page.SETTINGS)}){Icon(Icons.Default.Settings,L("Settings"),tint=textInk)}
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
        if(onRefresh!=null)Outline(L("Refresh"),onClick=onRefresh)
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
        shape=RoundedCornerShape(14.dp),modifier=Modifier.fillMaxWidth(),colors=vertexOutlinedFieldColors())
}
internal fun JSONObject.list(key:String="data"):List<JSONObject> =
    (optJSONArray(key) ?: optJSONObject(key)?.optJSONArray("data") ?: optJSONArray("items") ?: JSONArray()).objects()
internal fun JSONObject.optHuman(vararg keys:String):String = keys.firstNotNullOfOrNull{key ->
    val s=string(key);s.ifBlank{null}
}.orEmpty()
internal fun JSONObject.localizedName(locale:String):String = if(locale=="en")
    optHuman("name_en","name_hi") else optHuman("name_hi","name_en")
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

@Composable internal fun ScreenBody(page:Page,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
                                    nav:NavHostController,presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null) {
    // Deep-integrated screens reorder the actual compiled functional sections, not a decorative strip.
    // Remaining screens retain the conservative published-presentation shell.
    if(presentation!=null && page in setOf(Page.CENTER,Page.MOCKS,Page.WEAKNESS,Page.ANALYTICS,
        Page.CONCEPT,Page.RECOVERY,Page.REVISION,Page.NOTIFICATIONS,
        Page.LEADERBOARD,Page.HISTORY,Page.BOOKMARKS,Page.PROFILE,
        Page.RESULT,Page.RESULT_DETAILS,Page.SETTINGS,Page.PRACTICE)) {
        NativeScreenBody(page,s,vm,go,nav,presentation)
    } else if(presentation!=null && canApplySduiShell(page)) {
        SduiScreenShell(presentation,s) { NativeScreenBody(page,s,vm,go,nav) }
    } else if(presentation!=null && presentation.mode=="protected" && page!=Page.HOME) {
        SduiProtectedTheme(presentation) { NativeScreenBody(page,s,vm,go,nav) }
    } else NativeScreenBody(page,s,vm,go,nav)
}

@Composable private fun NativeScreenBody(page:Page,s:NativeUiState,vm:NativeViewModel,
                                         go:(Page)->Unit,nav:NavHostController,
                                         presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null) {
    when(page){
        Page.WELCOME -> Welcome(locale=s.locale,onLocaleChange=vm::setLocale,go=go)
        Page.ADDRESS_CHANGE -> AddressCompletionScreen(s,vm,go,change=s.addressComplete,profileMode=true)
        Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT -> AuthScreen(page,s,vm,go)
        Page.HOME -> SduiHomeHost(s,vm,go)
        Page.CENTER -> CenterScreen(s,vm,go,presentation)
        Page.MOCKS -> MocksScreen(s,vm,go,presentation)
        Page.INSTRUCTIONS -> InstructionsScreen(s,vm,go)
        Page.PLAYER -> PlayerScreen(s,vm,go)
        Page.RESULT -> ResultScreen(s,vm,go,presentation)
        Page.RESULT_DETAILS -> DetailedResultScreen(s,vm,go)
        Page.REVIEW -> UpgradedReviewScreen(s,vm)
        Page.LEADERBOARD -> UI04Leaderboard(s,vm,presentation)
        Page.HISTORY -> UI04History(s,vm,go,presentation)
        Page.WEAKNESS -> UI04Weakness(s,vm,go,presentation)
        Page.CONCEPT -> UI04Concept(s,vm,go,presentation)
        Page.PRACTICE -> PracticeScreen(s,vm,go,presentation)
        Page.RECOVERY -> UI04Recovery(s,vm,go,presentation)
        Page.REVISION -> UI04Revision(s,vm,go,presentation)
        Page.ANALYTICS -> UI04Analytics(s,vm,presentation)
        Page.BOOKMARKS -> UI05Bookmarks(s,vm,go,presentation)
        Page.PROFILE -> UI05Profile(s,vm,go,presentation)
        Page.EDIT_PROFILE -> UI05EditProfile(s,vm,go)
        Page.PLANS -> UI05Billing(s.locale)
        Page.NOTIFICATIONS -> UI05Notifications(s,vm,presentation)
        Page.SETTINGS -> UI05Settings(s,vm,go,presentation)
    }
}

@Composable internal fun ExamPicker(s:NativeUiState,vm:NativeViewModel){
    val copy = rememberHomeCopy(s.locale)
    Panel(copy(R.string.vx_home_choose_target)) {
        if(s.exams.isEmpty())EmptyState(copy(R.string.vx_home_no_exams),vm::refreshExams)
        else s.exams.forEach{exam ->
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).clickable{vm.chooseExam(exam)}
                .padding(vertical=4.dp),verticalAlignment=Alignment.CenterVertically) {
                RadioButton(selected=exam.slug==s.examSlug,onClick={vm.chooseExam(exam)})
                Text(exam.localizedName(s.locale).ifBlank{exam.slug},Modifier.weight(1f),color=textInk)
            }
        }
    }
}
