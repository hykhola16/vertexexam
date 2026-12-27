package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.ExamCache
import `in`.vertexexam.app.data.long
import `in`.vertexexam.app.data.obj
import `in`.vertexexam.app.data.string
import `in`.vertexexam.core.sdui.ScreenPresentation
import androidx.compose.foundation.BorderStroke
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
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject

/** UI-03: screenshots 07, 08, 09 ONLY. Exam player, practice player, result and review are untouched.
 *  All user actions call the pre-existing NativeViewModel and Page routes.
 *  Reference artwork is cropped from user-provided approved PNGs; no full screenshot is displayed.
 */
private val examNavy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val examBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val examMuted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val examPale:Color @Composable get()=MaterialTheme.colorScheme.surfaceVariant
private val examStroke:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
private val examBrush:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))

/** Only three UI-03 routes use the approved 2.0 wordmark and contextual back/menu controls. */
@Composable internal fun UI03ExamHeader(page:Page,locale:String,go:(Page)->Unit,fromCenter:Boolean=false) {
    val copy=rememberHomeCopy(locale)
    var menuOpen by remember { mutableStateOf(false) }
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=1.dp) {
        Row(Modifier.fillMaxWidth().heightIn(min=65.dp).padding(horizontal=12.dp),
            verticalAlignment=Alignment.CenterVertically) {
            Box(Modifier.width(44.dp)) {
                IconButton(onClick={
                    if(page==Page.CENTER) menuOpen=true
                    else go(if(page==Page.INSTRUCTIONS && !fromCenter) Page.MOCKS else Page.CENTER)
                }) {
                    Icon(if(page==Page.CENTER)Icons.Default.Menu else Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription=if(page==Page.CENTER)copy(R.string.vx_home_menu) else L("Back"),
                        tint=examNavy,modifier=Modifier.size(26.dp))
                }
                DropdownMenu(expanded=menuOpen,onDismissRequest={menuOpen=false}) {
                    listOf(Page.HOME,Page.CENTER,Page.PRACTICE,Page.HISTORY,Page.PROFILE).forEach {target->
                        DropdownMenuItem(text={Text(copy(when(target){Page.HOME->R.string.vx_home_home;Page.CENTER->R.string.vx_home_center;Page.PRACTICE->R.string.vx_home_practice;Page.HISTORY->R.string.vx_home_history;else->R.string.vx_home_profile}))},onClick={menuOpen=false;go(target)})
                    }
                }
            }
            Row(Modifier.weight(1f).height(58.dp),verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.Center) {
                Image(painter=painterResource(R.drawable.vertex_brand_symbol),
                    contentDescription=copy(R.string.vx_home_logo),modifier=Modifier.size(52.dp),
                    contentScale=ContentScale.Fit)
                Spacer(Modifier.width(7.dp))
                Text("Vertex Exam",color=examNavy,fontSize=23.sp,fontWeight=FontWeight.ExtraBold,
                    maxLines=1,overflow=TextOverflow.Ellipsis)
            }
            Box(Modifier.width(44.dp),contentAlignment=Alignment.CenterEnd) {
                if(page==Page.CENTER)IconButton(onClick={go(Page.NOTIFICATIONS)}) {
                    Icon(Icons.Default.Notifications,L("Notifications"),tint=examNavy,modifier=Modifier.size(25.dp))
                }
            }
        }
    }
}

/** Same five native destinations as UI-02; only the approved Test Center visual differs. */
@Composable internal fun UI03ExamBottomNavigation(current:Page,go:(Page)->Unit) {
    val destinations=listOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=10.dp,
        shape=RoundedCornerShape(topStart=25.dp,topEnd=25.dp)) {
        Row(Modifier.fillMaxWidth().padding(horizontal=8.dp,vertical=6.dp),
            verticalAlignment=Alignment.CenterVertically) {
            destinations.forEach {target->
                val chosen=target==Page.CENTER
                val icon=when(target){
                    Page.HOME->Icons.Default.Home
                    Page.CENTER->Icons.AutoMirrored.Filled.Assignment
                    Page.WEAKNESS->Icons.Default.TrackChanges
                    Page.HISTORY->Icons.Default.BarChart
                    else->Icons.Default.PersonOutline
                }
                Column(Modifier.weight(1f).clip(RoundedCornerShape(16.dp))
                    .background(if(chosen) examBlue else Color.Transparent)
                    .clickable(role=Role.Tab,onClick={go(target)})
                    .padding(vertical=7.dp),horizontalAlignment=Alignment.CenterHorizontally,
                    verticalArrangement=Arrangement.spacedBy(3.dp)) {
                    Icon(icon,contentDescription=null,tint=if(chosen)Color.White else examNavy,
                        modifier=Modifier.size(24.dp))
                    Text(when(target){Page.HOME->L("Home");Page.CENTER->L("Tests");
                         Page.WEAKNESS->L("Weakness");Page.HISTORY->L("Results");else->L("Profile")},
                        color=if(chosen)Color.White else examNavy,fontWeight=FontWeight.SemiBold,
                        fontSize=10.sp,maxLines=1)
                }
            }
        }
    }
}

@Composable private fun UI03ScrollPage(content:@Composable ColumnScope.()->Unit) {
    BoxWithConstraints(Modifier.fillMaxSize().background(
        Brush.verticalGradient(listOf(MaterialTheme.colorScheme.background,
            MaterialTheme.colorScheme.surfaceVariant,MaterialTheme.colorScheme.background)))) {
        val horizontal=if(maxWidth<355.dp)12.dp else if(maxWidth>600.dp)28.dp else 16.dp
        Column(Modifier.widthIn(max=850.dp).fillMaxWidth().align(Alignment.TopCenter)
            .verticalScroll(rememberScrollState())
            .padding(horizontal=horizontal,vertical=10.dp),
            verticalArrangement=Arrangement.spacedBy(14.dp),content=content)
    }
}

@Composable private fun UI03Hero(title:String,subtitle:String,imageId:Int) {
    BoxWithConstraints(Modifier.fillMaxWidth()) {
        val veryNarrow=maxWidth<330.dp
        val narrow=maxWidth<400.dp
        val heroHeight=when {
            veryNarrow->190.dp
            narrow->174.dp
            else->152.dp
        }
        val artworkWidth=when {
            veryNarrow->108.dp
            narrow->132.dp
            maxWidth>=600.dp->190.dp
            else->160.dp
        }
        val textFraction=when {
            veryNarrow->.66f
            narrow->.65f
            else->.64f
        }
        Box(Modifier.fillMaxWidth().height(heroHeight)
            .clip(RoundedCornerShape(24.dp)).background(examBrush)) {
            Image(painterResource(imageId),contentDescription=null,
                modifier=Modifier.align(Alignment.CenterEnd).width(artworkWidth).fillMaxHeight(),
                contentScale=ContentScale.Fit)
            Column(Modifier.fillMaxWidth(textFraction).align(Alignment.CenterStart)
                .padding(start=if(veryNarrow)15.dp else 19.dp,end=6.dp,
                    top=if(narrow)14.dp else 18.dp,bottom=if(narrow)14.dp else 18.dp),
                verticalArrangement=Arrangement.spacedBy(if(narrow)7.dp else 9.dp)) {
                Text(title,fontWeight=FontWeight.ExtraBold,color=Color.White,
                    fontSize=if(veryNarrow)22.sp else if(narrow)24.sp else 26.sp,
                    lineHeight=if(veryNarrow)27.sp else if(narrow)29.sp else 31.sp)
                Text(subtitle,color=Color.White.copy(alpha=.95f),
                    fontSize=if(narrow)12.sp else 13.sp,
                    lineHeight=if(narrow)17.sp else 19.sp)
            }
        }
    }
}

@Composable private fun UI03Panel(modifier:Modifier=Modifier,
                                  content:@Composable ColumnScope.()->Unit) {
    Surface(modifier.fillMaxWidth(),color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(22.dp),
        shadowElevation=4.dp,border=BorderStroke(1.dp,MaterialTheme.colorScheme.outlineVariant)) {
        Column(Modifier.padding(13.dp),verticalArrangement=Arrangement.spacedBy(10.dp),content=content)
    }
}

@Composable private fun UI03Primary(text:String,modifier:Modifier=Modifier,
                                    enabled:Boolean=true,onClick:()->Unit) {
    Surface(shape=RoundedCornerShape(14.dp),color=Color.Transparent,
        modifier=modifier.clip(RoundedCornerShape(14.dp)),shadowElevation=if(enabled)2.dp else 0.dp) {
        Row(Modifier.background(if(enabled)examBrush else Brush.horizontalGradient(
            listOf(Color(0xFF9DAFCF),Color(0xFF9DAFCF))))
            .clickable(enabled=enabled,role=Role.Button,onClick=onClick)
            .heightIn(min=48.dp).padding(horizontal=15.dp),
            horizontalArrangement=Arrangement.Center,verticalAlignment=Alignment.CenterVertically) {
            Icon(Icons.Default.PlayArrow,null,Modifier.size(19.dp),tint=Color.White)
            Spacer(Modifier.width(4.dp))
            Text(text,fontSize=13.sp,color=Color.White,fontWeight=FontWeight.Bold,maxLines=1)
        }
    }
}

@Composable private fun UI03LiveTabs(isLive:Boolean,onMock:()->Unit,onLive:()->Unit) {
    val copy=rememberHomeCopy(UiLocale.code)
    Surface(shape=RoundedCornerShape(27.dp),color=MaterialTheme.colorScheme.surface,shadowElevation=4.dp) {
        Row(Modifier.fillMaxWidth().padding(3.dp),horizontalArrangement=Arrangement.spacedBy(3.dp)) {
            listOf(false to copy(R.string.vx_home_center_mock_tab),true to copy(R.string.vx_home_center_live_tab)).forEach {(live,label)->
                val active=live==isLive
                Row(Modifier.weight(1f).heightIn(min=48.dp)
                    .clip(RoundedCornerShape(24.dp))
                    .background(if(active)examBrush else Brush.horizontalGradient(listOf(
                        MaterialTheme.colorScheme.surface,MaterialTheme.colorScheme.surface)))
                    .clickable(role=Role.Tab,onClick=if(live)onLive else onMock),
                    verticalAlignment=Alignment.CenterVertically,
                    horizontalArrangement=Arrangement.Center) {
                    Icon(if(live)Icons.Default.WifiTethering else Icons.Default.Layers,
                        contentDescription=null,tint=if(active)Color.White else if(live)Color(0xFFE62A26) else examBlue,
                        modifier=Modifier.size(22.dp))
                    Spacer(Modifier.width(7.dp))
                    Text(label,fontWeight=FontWeight.Bold,fontSize=15.sp,
                        color=if(active)Color.White else examNavy,maxLines=1)
                }
            }
        }
    }
}

private data class UI03Type(val key:String,val title:Int,val icon:ImageVector,val tint:Color,val bg:Color)
private val types=listOf(
    UI03Type("full",R.string.vx_home_center_full,Icons.Default.Layers,Color(0xFF065BF0),Color(0xFFE7F1FF)),
    UI03Type("subject",R.string.vx_home_center_subject,Icons.Default.TrackChanges,Color(0xFF0FB977),Color(0xFFE5F9F3)),
    UI03Type("topic",R.string.vx_home_center_topic,Icons.Default.Layers,Color(0xFFFF8D00),Color(0xFFFFF1E6)),
    UI03Type("pyq",R.string.vx_home_center_pyq,Icons.Default.History,Color(0xFF7657F5),Color(0xFFF5ECFF)),
    UI03Type("expert",R.string.vx_home_center_expert,Icons.Default.EmojiEvents,Color(0xFFF6AE05),Color(0xFFFFFAE7)))

@Composable private fun UI03TypeTiles(active:String,onSelect:(String)->Unit) {
    val copy=rememberHomeCopy(UiLocale.code)
    BoxWithConstraints(Modifier.fillMaxWidth()) {
      val compact=maxWidth<360.dp
      val iconSize=if(compact)20.dp else if(maxWidth<480.dp)24.dp else 30.dp
      val titleSize=if(compact)8.sp else if(maxWidth<480.dp)10.sp else 12.sp
      val titleLine=if(compact)10.sp else if(maxWidth<480.dp)13.sp else 16.sp
      Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(if(compact)2.dp else 6.dp)) {
        types.forEach {type->
            val selected=active==type.key
            Surface(Modifier.weight(1f).heightIn(min=if(compact)92.dp else 105.dp)
                .clickable(role=Role.Button,onClick={onSelect(type.key)}),
                shape=RoundedCornerShape(20.dp),color=MaterialTheme.colorScheme.surfaceVariant,
                border=BorderStroke(if(selected)1.5.dp else .5.dp,
                    if(selected)examBlue else MaterialTheme.colorScheme.outlineVariant),shadowElevation=if(selected)3.dp else 1.dp) {
                Column(Modifier.padding(horizontal=if(compact)1.dp else 4.dp,vertical=if(compact)8.dp else 11.dp),
                    horizontalAlignment=Alignment.CenterHorizontally,
                    verticalArrangement=Arrangement.Center) {
                    Icon(type.icon,null,tint=type.tint,modifier=Modifier.size(iconSize))
                    Spacer(Modifier.height(if(compact)4.dp else 7.dp))
                    Text(copy(type.title),color=examNavy,fontWeight=FontWeight.Bold,
                        fontSize=titleSize,lineHeight=titleLine,
                        textAlign=TextAlign.Center,maxLines=5,overflow=TextOverflow.Clip)
                    if(type.key=="expert")Text(copy(R.string.vx_home_center_premium),color=examBlue,
                        fontWeight=FontWeight.Bold,fontSize=if(compact)7.sp else 9.sp,maxLines=1)
                }
            }
        }
      }
    }
}

@Composable private fun UI03Search(value:String,onValue:(String)->Unit,hint:String,modifier:Modifier=Modifier) {
    OutlinedTextField(value=value,onValueChange=onValue,
        modifier=modifier.heightIn(min=50.dp),singleLine=true,
        leadingIcon={Icon(Icons.Default.Search,null,tint=examBlue,modifier=Modifier.size(23.dp))},
         placeholder={Text(hint,color=MaterialTheme.colorScheme.onSurfaceVariant,fontSize=12.sp,maxLines=1)},
        shape=RoundedCornerShape(30.dp),
         colors=vertexOutlinedFieldColors())
}

@Composable private fun CenterSyllabus(exam:ExamCache,locale:String,vm:NativeViewModel,close:()->Unit) {
    val copy=rememberHomeCopy(locale)
    var syllabus by remember(exam.slug){mutableStateOf<JSONObject?>(null)}
    var failed by remember{mutableStateOf(false)}
    var retry by remember{mutableStateOf(0)}
    LaunchedEffect(exam.slug,retry) {
        failed=false
        try { syllabus=vm.centerSyllabus(exam.slug) }
        catch(e:kotlinx.coroutines.CancellationException){throw e}
        catch(_:Exception){failed=true}
    }
    AlertDialog(onDismissRequest=close,title={Text(exam.localizedName(locale))},
        confirmButton={TextButton(onClick=close){Text(copy(R.string.vx_home_center_dismiss))}},
        text={
            Column(Modifier.heightIn(max=460.dp).verticalScroll(rememberScrollState()),
                verticalArrangement=Arrangement.spacedBy(9.dp)){
                val subjects=syllabus?.list("subjects").orEmpty()
                when {
                    failed -> {
                        Text(copy(R.string.vx_home_center_failed))
                        TextButton(onClick={retry++}){Text(copy(R.string.vx_home_retry))}
                    }
                    syllabus==null -> CircularProgressIndicator()
                    subjects.isEmpty() -> Text(copy(R.string.vx_home_center_empty_syllabus))
                    else -> subjects.forEach { subject ->
                        var expanded by remember{mutableStateOf(false)}
                        TextButton(onClick={expanded=!expanded}){
                            Text((if(expanded)"− " else "+ ")+subject.localizedName(locale),fontWeight=FontWeight.Bold)
                        }
                        if(expanded)subject.list("masters").forEach { master ->
                            Text(master.localizedName(locale),fontWeight=FontWeight.Bold)
                            master.list("categories").forEach { category ->
                                Text(category.localizedName(locale),color=examBlue)
                                category.list("concepts").forEach { Text("• "+it.localizedName(locale)) }
                            }
                        }
                    }
                }
            }
        })
}

@Composable private fun ScopePicker(prompt:String,rows:List<JSONObject>,locale:String,activeId:Long,onPick:(Long)->Unit){
    var expanded by remember {mutableStateOf(false)}
    Box {
        OutlinedButton(onClick={expanded=true},modifier=Modifier.fillMaxWidth()){
            Text(rows.firstOrNull{it.long("id")==activeId}?.localizedName(locale)?:prompt,Modifier.weight(1f))
            Icon(Icons.Default.ArrowDropDown,null)
        }
        DropdownMenu(expanded=expanded,onDismissRequest={expanded=false},modifier=Modifier.heightIn(max=340.dp)){
            rows.forEach { item ->
                DropdownMenuItem(text={Text(item.localizedName(locale))},onClick={
                    expanded=false
                    onPick(item.long("id"))
                })
            }
        }
    }
}

@Composable internal fun UI03CenterScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?,legacy:Boolean=false) {
    val copy=rememberHomeCopy(s.locale)
    val preview=LocalVdaePreviewMode.current
    var query by rememberSaveable { mutableStateOf("") }
    var browse by rememberSaveable { mutableStateOf(s.examSlug) }
    var kind by rememberSaveable { mutableStateOf(if(s.centerLive)"live" else if(legacy)s.mockFilter else "") }
    LaunchedEffect(s.centerLive){if(s.centerLive){kind="live";vm.consumeCenterLive()}}
    var page by rememberSaveable { mutableStateOf(1) }
    var accessFilter by rememberSaveable { mutableStateOf("all") }
    var newestFirst by rememberSaveable { mutableStateOf(true) }
    var showExams by rememberSaveable { mutableStateOf(!s.centerLive || s.examSlug.isBlank()) }
    var syllabus by remember { mutableStateOf<ExamCache?>(null) }
    var reload by remember { mutableStateOf(0) }
    var previousTarget by rememberSaveable { mutableStateOf(s.examSlug) }
    LaunchedEffect(s.examSlug) {
        if(s.examSlug!=previousTarget){
            previousTarget=s.examSlug
            browse=s.examSlug;query="";page=1
        }
    }
    val exam=s.exams.firstOrNull{it.slug==browse}
    val selected=s.exams.firstOrNull{it.slug==s.examSlug}
    val filtered=s.exams.filter {
        query.isBlank() || "${it.name} ${it.nameEn} ${it.nameHi} ${it.slug}".contains(query.trim(),ignoreCase=true)
    }
    val scoped=kind=="subject" || kind=="topic"
    var subject by rememberSaveable(browse,kind){mutableLongStateOf(0L)}
    var topic by rememberSaveable(browse,kind,subject){mutableLongStateOf(0L)}
    var tree by remember(exam,scoped,reload){mutableStateOf<JSONObject?>(null)}
    var scopeFailed by remember(exam,scoped,reload){mutableStateOf(false)}
    LaunchedEffect(exam,scoped,reload,preview){
        if(exam==null || !scoped || preview)return@LaunchedEffect
        try {tree=vm.centerSyllabus(exam.slug)}
        catch(e:kotlinx.coroutines.CancellationException){throw e}
        catch(_:Exception){scopeFailed=true}
    }
    val subjects=tree?.list("subjects").orEmpty()
    val activeSubject=subjects.firstOrNull{it.long("id")==subject}
    val topics=if(kind=="topic")activeSubject?.list("masters").orEmpty().flatMap{it.list("categories")} else emptyList()
    val ready=!scoped || (activeSubject!=null && (kind=="subject" || topics.any{it.long("id")==topic}))
    var results by remember(exam,kind,query,page,reload,subject,topic,ready){mutableStateOf<JSONObject?>(null)}
    var failed by remember(exam,kind,query,page,reload,subject,topic,ready){mutableStateOf(false)}
    LaunchedEffect(exam,kind,query,page,reload,preview,subject,topic,ready,accessFilter,newestFirst) {
        if(exam==null || preview || !ready)return@LaunchedEffect
        if(query.isNotBlank())kotlinx.coroutines.delay(320)
        try {results=vm.centerTests(exam.slug,kind,query.trim(),page,subject,topic,accessFilter,if(newestFirst)"newest" else "oldest")}
        catch(e:kotlinx.coroutines.CancellationException){throw e}
        catch(_:Exception){failed=true}
    }
    fun filter(value:String){kind=value;page=1;showExams=exam==null}
    syllabus?.let{CenterSyllabus(it,s.locale,vm){syllabus=null}}
    UI03ScrollPage {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot(if(legacy)"filters" else "categories") {
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){
                    Column(Modifier.weight(1f)){
                        Text(copy(R.string.vx_home_center_selected),color=examMuted,fontSize=12.sp)
                        Text(selected?.localizedName(s.locale)?:copy(R.string.vx_home_choose),fontWeight=FontWeight.Bold)
                    }
                    TextButton(onClick={showExams=true;query="";page=1}){Text(copy(R.string.vx_home_center_change))}
                }
                UI03Search(query,{query=it.take(90);page=1;showExams=true},copy(R.string.vx_home_center_search),Modifier.fillMaxWidth())
                Text(copy(R.string.vx_home_center_search_note),fontSize=12.sp,color=examMuted)
                if(query.isNotEmpty())TextButton(onClick={query="";page=1}){Text(copy(R.string.vx_home_center_clear))}
                Spacer(Modifier.height(10.dp))
                UI03LiveTabs(kind=="live",{filter("")},{filter("live")})
                Spacer(Modifier.height(10.dp))
                UI03TypeTiles(active=kind){filter(it)}
                if(scoped && exam!=null && !preview){
                    when {
                        scopeFailed -> TextButton(onClick={reload++}){Text(copy(R.string.vx_home_retry))}
                        tree==null -> CircularProgressIndicator()
                        subjects.isEmpty() -> Text(copy(R.string.vx_home_center_empty_syllabus))
                        else -> {
                            ScopePicker(copy(R.string.vx_home_center_pick_subject),subjects,s.locale,subject){
                                subject=it;topic=0L;page=1
                            }
                            if(kind=="topic" && activeSubject!=null){
                                if(topics.isEmpty())Text(copy(R.string.vx_home_center_no_topics))
                                else ScopePicker(copy(R.string.vx_home_center_pick_topic),topics,s.locale,topic){
                                    topic=it;page=1
                                }
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot(if(legacy)"live_tests" else "exam_cards") {
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){
                    TextButton(onClick={showExams=!showExams},modifier=Modifier.weight(1f)){
                        Text(copy(R.string.vx_home_choose)+(if(showExams)" −" else " +"))
                    }
                    TextButton(onClick={vm.refreshExams();reload++},enabled=!s.busy){
                        Text(copy(R.string.vx_home_center_refresh))
                    }
                }
                if(showExams || exam==null){
                    if(s.exams.isEmpty())Text(copy(R.string.vx_home_no_exams))
                    else if(filtered.isEmpty())Text(copy(R.string.vx_home_center_none))
                    filtered.forEach { item ->
                        UI03Panel {
                            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)){
                                val logo=when(item.logoId){
                                    1->R.drawable.ui03_exam_logo_1
                                    2->R.drawable.ui03_exam_logo_2
                                    3->R.drawable.ui03_exam_logo_3
                                    4->R.drawable.ui03_exam_logo_4
                                    5->R.drawable.ui03_exam_logo_5
                                    else->R.drawable.vertex_brand_symbol
                                }
                                Image(painterResource(logo),null,modifier=Modifier.size(46.dp))
                                Column(Modifier.weight(1f)){
                                    Text(item.localizedName(s.locale),fontWeight=FontWeight.Bold)
                                    Text(copy(R.string.vx_home_center_version,item.catalogVersion),fontSize=12.sp,color=examMuted)
                                }
                            }
                            Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically){
                                if(item.slug==s.examSlug) Text("✓ "+copy(R.string.vx_home_center_selected),Modifier.weight(1f),color=examBlue)
                                else TextButton(onClick={vm.chooseExam(item)},enabled=!s.busy,modifier=Modifier.weight(1f)){
                                    Text(copy(R.string.vx_home_center_set))
                                }
                                TextButton(onClick={syllabus=item}){Text(copy(R.string.vx_home_center_syllabus))}
                            }
                            UI03Primary(copy(R.string.vx_home_center_browse),Modifier.fillMaxWidth()){
                                browse=item.slug;query="";page=1;showExams=false
                            }
                        }
                        Spacer(Modifier.height(10.dp))
                    }
                }
            },
            NativeFunctionalSlot(if(legacy)"mock_cards" else "center_results") {
                val data=results
                when {
                    exam==null -> Text(copy(R.string.vx_home_center_choose_first))
                    preview -> Unit
                    !ready -> Text(copy(if(activeSubject==null) R.string.vx_home_center_subject_hint else R.string.vx_home_center_topic_hint))
                    failed -> {
                        Text(copy(R.string.vx_home_center_failed))
                        TextButton(onClick={reload++}){Text(copy(R.string.vx_home_retry))}
                    }
                    data==null -> CircularProgressIndicator()
                    else -> {
                        Text(copy(R.string.vx_home_center_showing,exam.localizedName(s.locale)),fontWeight=FontWeight.Bold,fontSize=18.sp)
                        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                            TextButton(onClick={page=1;accessFilter=when(accessFilter){"all"->"free";"free"->"premium";else->"all"}}){
                                Text(copy(when(accessFilter){"free"->R.string.vx_home_center_filter_free;"premium"->R.string.vx_home_center_filter_premium;else->R.string.vx_home_center_filter_all}))
                            }
                            TextButton(onClick={page=1;newestFirst=!newestFirst}){Text(copy(if(newestFirst)R.string.vx_home_center_sort_newest else R.string.vx_home_center_sort_oldest))}
                        }
                        val premium=data.optBoolean("center_premium",false)
                        val catalog=data.list()
                        if(catalog.isEmpty())Text(copy(R.string.vx_home_center_no_tests))
                        catalog.forEach { mock ->
                            val paid=mock.string("type")=="expert" || mock.optBoolean("premium_only") || !mock.optBoolean("is_free")
                            val totalMarks=mock.opt("total_marks")
                            UI03Panel {
                                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.Top,
                                    horizontalArrangement=Arrangement.spacedBy(12.dp)) {
                                    val logo=when(exam.logoId){1->R.drawable.ui03_exam_logo_1;2->R.drawable.ui03_exam_logo_2;
                                        3->R.drawable.ui03_exam_logo_3;4->R.drawable.ui03_exam_logo_4;5->R.drawable.ui03_exam_logo_5;
                                        else->R.drawable.vertex_brand_symbol}
                                    Image(painterResource(logo),null,modifier=Modifier.size(48.dp).clip(RoundedCornerShape(13.dp)))
                                    Column(Modifier.weight(1f)) {
                                        Text(mock.localizedName(s.locale),fontWeight=FontWeight.Bold)
                                        Text(copy(if(paid)R.string.vx_home_center_premium else R.string.vx_home_center_free)+" · "+
                                            copy(R.string.vx_home_center_info,mock.optInt("question_count"),(mock.optInt("duration_seconds")+30)/60)+
                                            (if(totalMarks!=null && totalMarks!=JSONObject.NULL)" · "+copy(R.string.vx_home_center_marks,totalMarks.toString()) else ""),
                                            fontSize=12.sp,color=examMuted,lineHeight=17.sp)
                                    }
                                }
                                val attempt=mock.long("attempt_id")
                                if(attempt>0 && mock.string("attempt_state")=="resume"){
                                    UI03Primary(copy(R.string.vx_home_center_resume),enabled=!s.busy){
                                        vm.resume(SessionKind.MOCK,attempt){go(Page.PLAYER)}
                                    }
                                } else if(attempt>0 && mock.string("attempt_state")=="completed"){
                                    Text("✓ "+copy(R.string.vx_home_center_completed),color=examBlue)
                                    UI03Primary(copy(R.string.vx_home_center_result),enabled=!s.busy){
                                        vm.openFinishedAttempt(attempt){go(Page.RESULT)}
                                    }
                                    if(mock.optBoolean("can_retry")&&(!paid||premium))TextButton(onClick={
                                        vm.openMock(mock,exam.slug);go(Page.INSTRUCTIONS)
                                    }){Text(copy(R.string.vx_home_center_retry_test))}
                                } else if(paid&&!premium)UI03Primary(copy(R.string.vx_home_center_unlock)){go(Page.PLANS)}
                                else UI03Primary(copy(R.string.vx_home_center_instructions),enabled=!s.busy){
                                    vm.openMock(mock,exam.slug);go(Page.INSTRUCTIONS)
                                }
                            }
                            Spacer(Modifier.height(9.dp))
                        }
                        val last=data.optInt("last_page",1)
                        if(last>1)Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                            horizontalArrangement=Arrangement.SpaceBetween){
                            TextButton(onClick={page--},enabled=page>1){Text(copy(R.string.vx_home_center_previous))}
                            Text(copy(R.string.vx_home_center_page,page,last))
                            TextButton(onClick={page++},enabled=page<last){Text(copy(R.string.vx_home_center_next))}
                        }
                    }
                }
            }
        ))
    }
}

@Composable internal fun UI03MocksScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?) {
    UI03CenterScreen(s,vm,go,presentation,legacy=true)
}

@Composable private fun UI03InstructionMetric(icon:ImageVector,value:String,label:String,tint:Color,
                                             modifier:Modifier=Modifier) {
    Column(modifier,horizontalAlignment=Alignment.CenterHorizontally,
        verticalArrangement=Arrangement.spacedBy(5.dp)) {
        Icon(icon,null,tint=tint,modifier=Modifier.size(25.dp))
        Text(value,fontWeight=FontWeight.ExtraBold,color=examNavy,fontSize=15.sp,
            maxLines=1,overflow=TextOverflow.Ellipsis)
        Text(label,fontSize=10.sp,color=examMuted,maxLines=2,textAlign=TextAlign.Center,lineHeight=12.sp)
    }
}

@Composable private fun UI03InstructionRow(icon:ImageVector,tint:Color,body:String) {
    Row(Modifier.fillMaxWidth().padding(vertical=5.dp),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(12.dp)) {
        Box(Modifier.size(43.dp).clip(RoundedCornerShape(13.dp))
            .background(tint.copy(alpha=.1f)),contentAlignment=Alignment.Center) {
            Icon(icon,null,tint=tint,modifier=Modifier.size(25.dp))
        }
        Text(body,Modifier.weight(1f),color=examNavy,fontSize=13.sp,lineHeight=18.sp)
    }
}

/** Approved screen09.png; uses server-issued marks, time and instructions, never screenshot demo rules. */
@Composable internal fun UI03InstructionsScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    var consent by remember(s.selectedMock.long("id")){mutableStateOf(false)}
    val instructions=s.payload
    val mock=s.selectedMock
    val marks=instructions.obj("marks")
    val count=instructions.optInt("question_count",0)
    val seconds=instructions.optInt("duration_seconds",0)
    val total=mock.opt("total_marks")?.toString()?.takeIf{it!="null"&&it.isNotBlank()}
    val wrong=marks.opt("wrong_marks")?.toString()?.takeIf{it!="null"&&it.isNotBlank()}
    val correct=marks.opt("correct_marks")?.toString()?.takeIf{it!="null"&&it.isNotBlank()}
    val decline=marks.opt("explicit_skip_marks")?.toString()?.takeIf{it!="null"&&it.isNotBlank()}
    val blank=marks.opt("blank_marks")?.toString()?.takeIf{it!="null"&&it.isNotBlank()}
    val expert=mock.string("type")=="expert" || mock.optBoolean("premium_only",false)
    val locked=!s.premiumAccess && (expert || !mock.optBoolean("is_free",false))
    UI03ScrollPage {
        UI03Hero(L("Test Instructions"),"टेस्ट शुरू करने से पहले दिए गए निर्देशों को ध्यान से पढ़ें।",
            R.drawable.ui03_exam_hero_09)
        UI03Panel {
            Row(verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(11.dp)) {
                Image(painterResource(R.drawable.feature_exams),null,
                    modifier=Modifier.size(70.dp).clip(RoundedCornerShape(15.dp)))
                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                    Text(mock.localizedName(s.locale).ifBlank{"Selected Test"},fontSize=17.sp,
                        lineHeight=21.sp,color=examNavy,fontWeight=FontWeight.ExtraBold)
                    Text(s.exams.find{it.slug==s.instructionSlug}?.localizedName(s.locale)?:s.examName.ifBlank{"VertexExam"},color=examMuted,fontSize=12.sp)
                }
            }
            HorizontalDivider(color=examStroke)
            Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceEvenly) {
                UI03InstructionMetric(Icons.AutoMirrored.Filled.Assignment,if(count>0)"$count" else "—","प्रश्न",
                    examBlue,Modifier.weight(1f))
                UI03InstructionMetric(Icons.Default.Schedule,if(seconds>0)"${seconds/60}" else "—","मिनट",
                    Color(0xFF8446F1),Modifier.weight(1f))
                UI03InstructionMetric(Icons.Default.EmojiEvents,total?:"—","कुल अंक",
                    Color(0xFFECA200),Modifier.weight(1f))
                UI03InstructionMetric(Icons.Default.TrackChanges,wrong?:"—","गलत पर अंक",
                    Color(0xFF18B964),Modifier.weight(1f))
            }
        }
        Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                Text(practiceLabel(s.locale,"Important instructions","महत्वपूर्ण निर्देश"),Modifier.weight(1f),color=examNavy,
                fontWeight=FontWeight.ExtraBold,fontSize=21.sp)
            Text(practiceLabel(s.locale,"ⓘ Please read carefully","ⓘ कृपया ध्यान से पढ़ें"),color=examBlue,fontSize=11.sp)
        }
        UI03Panel {
            if(count>0) UI03InstructionRow(Icons.Default.CheckCircle,Color(0xFF13A55B),
                practiceLabel(s.locale,"This test has $count questions${if(correct!=null)". Each correct answer earns $correct marks." else "."}",
                    "इस टेस्ट में कुल $count प्रश्न हैं${if(correct!=null)"; प्रत्येक सही उत्तर पर $correct अंक मिलेंगे।" else "।"}"))
            if(seconds>0) UI03InstructionRow(Icons.Default.Schedule,Color(0xFF793EED),
                practiceLabel(s.locale,"You have ${seconds/60} minutes for this test.","टेस्ट के लिए ${seconds/60} मिनट का समय दिया गया है।"))
            if(wrong!=null)UI03InstructionRow(Icons.Default.Info,Color(0xFFE34943),
                practiceLabel(s.locale,"Each incorrect answer receives $wrong marks under the exam policy.","गलत उत्तर पर $wrong अंक लागू होंगे (वास्तविक Exam Policy)।"))
            UI03InstructionRow(Icons.Default.Refresh,examBlue,
                "आप Questions के बीच आ-जा सकते हैं; उत्तर Save करने की स्थिति Player में दिखेगी।")
            UI03InstructionRow(Icons.Default.Bookmark,Color(0xFFF49B12),
                "बाद में देखने के लिए Question को Mark for Review कर सकते हैं।")
            if(decline!=null || blank!=null) UI03InstructionRow(Icons.AutoMirrored.Filled.Assignment,
                Color(0xFF8A50D4),buildString {
                    if(decline!=null)append("Explicit Skip: $decline अंक")
                    if(decline!=null && blank!=null)append("  ·  ")
                    if(blank!=null)append("Unanswered: $blank अंक")
                })
            val official=instructions.optHuman("instructions_hi","instructions_en")
            if(official.isNotBlank()) {
                HorizontalDivider(color=examStroke)
                Text(practiceLabel(s.locale,"Official exam instructions","अधिकृत परीक्षा निर्देश"),fontWeight=FontWeight.Bold,color=examNavy)
                Text(official,fontSize=13.sp,lineHeight=19.sp,color=examNavy)
            }
        }
        Surface(color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(16.dp),
            border=BorderStroke(1.dp,examStroke),shadowElevation=2.dp) {
            Row(Modifier.fillMaxWidth().clickable(role=Role.Checkbox,onClick={consent=!consent})
                .padding(9.dp),verticalAlignment=Alignment.CenterVertically) {
                Checkbox(checked=consent,onCheckedChange={consent=it})
                Text(practiceLabel(s.locale,"I have read and accept these instructions and exam rules.","मैंने सभी निर्देशों को पढ़ लिया है और मैं टेस्ट शुरू करने के लिए तैयार हूँ।"),
                    color=examNavy,fontWeight=FontWeight.SemiBold,fontSize=13.sp,lineHeight=19.sp)
            }
        }
        if(locked) {
            UI03Primary(practiceLabel(s.locale,"Unlock with Premium","प्रीमियम लें"),Modifier.fillMaxWidth()) {go(Page.PLANS)}
        } else UI03Primary(practiceLabel(s.locale,"Start test","टेस्ट शुरू करें"),Modifier.fillMaxWidth(),
            consent && !s.busy && mock.long("id")>0) {vm.startMock{go(Page.PLAYER)}}
        Spacer(Modifier.height(14.dp))
    }
}
