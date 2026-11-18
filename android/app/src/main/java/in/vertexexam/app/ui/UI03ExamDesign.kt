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
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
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
@Composable internal fun UI03ExamHeader(page:Page,locale:String,go:(Page)->Unit) {
    var menuOpen by remember { mutableStateOf(false) }
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=1.dp) {
        Row(Modifier.fillMaxWidth().heightIn(min=65.dp).padding(horizontal=12.dp),
            verticalAlignment=Alignment.CenterVertically) {
            Box(Modifier.width(44.dp)) {
                IconButton(onClick={
                    if(page==Page.CENTER) menuOpen=true
                    else go(if(page==Page.INSTRUCTIONS) Page.MOCKS else Page.CENTER)
                }) {
                    Icon(if(page==Page.CENTER)Icons.Default.Menu else Icons.Default.ArrowBack,
                        contentDescription=if(page==Page.CENTER)"Open navigation" else "Back",
                        tint=examNavy,modifier=Modifier.size(26.dp))
                }
                DropdownMenu(expanded=menuOpen,onDismissRequest={menuOpen=false}) {
                    listOf(Page.HOME,Page.CENTER,Page.PRACTICE,Page.HISTORY,Page.PROFILE).forEach {target->
                        DropdownMenuItem(text={Text(target.title)},onClick={menuOpen=false;go(target)})
                    }
                }
            }
            Row(Modifier.weight(1f).height(58.dp),verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.Center) {
                Image(painter=painterResource(R.drawable.vertex_brand_symbol),
                    contentDescription="Official Vertex Exam logo",modifier=Modifier.size(52.dp),
                    contentScale=ContentScale.Fit)
                Spacer(Modifier.width(7.dp))
                Text("Vertex Exam",color=examNavy,fontSize=23.sp,fontWeight=FontWeight.ExtraBold,
                    maxLines=1,overflow=TextOverflow.Ellipsis)
            }
            Box(Modifier.width(44.dp),contentAlignment=Alignment.CenterEnd) {
                if(page==Page.CENTER)IconButton(onClick={go(Page.NOTIFICATIONS)}) {
                    Icon(Icons.Default.Notifications,"Notifications",tint=examNavy,modifier=Modifier.size(25.dp))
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
                    Page.CENTER->Icons.Default.Assignment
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
                    Text(when(target){Page.HOME->"Home";Page.CENTER->"Tests";
                         Page.WEAKNESS->"Weakness";Page.HISTORY->"Results";else->"Profile"},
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
    Surface(shape=RoundedCornerShape(27.dp),color=MaterialTheme.colorScheme.surface,shadowElevation=4.dp) {
        Row(Modifier.fillMaxWidth().padding(3.dp),horizontalArrangement=Arrangement.spacedBy(3.dp)) {
            listOf(false to "Mock Test",true to "Live Test").forEach {(live,label)->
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

private data class UI03Type(val key:String,val title:String,val icon:ImageVector,val tint:Color,val bg:Color)
private val types=listOf(
    UI03Type("full","Full Mock",Icons.Default.Layers,Color(0xFF065BF0),Color(0xFFE7F1FF)),
    UI03Type("subject","Subject Test",Icons.Default.TrackChanges,Color(0xFF0FB977),Color(0xFFE5F9F3)),
    UI03Type("topic","Topic Test",Icons.Default.Layers,Color(0xFFFF8D00),Color(0xFFFFF1E6)),
    UI03Type("pyq","Previous Year",Icons.Default.History,Color(0xFF7657F5),Color(0xFFF5ECFF)),
    UI03Type("expert","Expert Mock",Icons.Default.EmojiEvents,Color(0xFFF6AE05),Color(0xFFFFFAE7)))

@Composable private fun UI03TypeTiles(active:String,includeExpert:Boolean,onSelect:(String)->Unit) {
    val shown=if(includeExpert) types else types.take(4)
    Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(6.dp)) {
        shown.forEach {type->
            val selected=active==type.key
            Surface(Modifier.weight(1f).heightIn(min=105.dp)
                .clickable(role=Role.Button,onClick={onSelect(type.key)}),
                shape=RoundedCornerShape(20.dp),color=MaterialTheme.colorScheme.surfaceVariant,
                border=BorderStroke(if(selected)1.5.dp else .5.dp,
                    if(selected)examBlue else MaterialTheme.colorScheme.outlineVariant),shadowElevation=if(selected)3.dp else 1.dp) {
                Column(Modifier.padding(horizontal=4.dp,vertical=11.dp),
                    horizontalAlignment=Alignment.CenterHorizontally,
                    verticalArrangement=Arrangement.Center) {
                    Icon(type.icon,null,tint=type.tint,modifier=Modifier.size(30.dp))
                    Spacer(Modifier.height(9.dp))
                    Text(type.title,color=examNavy,fontWeight=FontWeight.Bold,
                        fontSize=if(includeExpert)10.sp else 11.sp,lineHeight=13.sp,
                        textAlign=TextAlign.Center,maxLines=2)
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

private fun UI03ExamLogo(e:ExamCache):Int {
    val name="${e.slug} ${e.name} ${e.nameEn} ${e.nameHi}".lowercase()
    return when {
        "police" in name -> R.drawable.ui03_exam_logo_2
        "hpsc" in name || "public service" in name -> R.drawable.ui03_exam_logo_3
        "cet" in name || "eligibility" in name -> R.drawable.ui03_exam_logo_4
        "hssc" in name || "staff selection" in name -> R.drawable.ui03_exam_logo_1
        else -> R.drawable.ui03_exam_logo_5
    }
}

@Composable private fun UI03ExamRow(exam:ExamCache,locale:String,chosen:Boolean,onSelect:()->Unit) {
    Surface(Modifier.fillMaxWidth().clickable(role=Role.Button,onClick=onSelect),
        shape=RoundedCornerShape(21.dp),color=MaterialTheme.colorScheme.surface,shadowElevation=3.dp,
        border=BorderStroke(if(chosen)1.5.dp else .5.dp,if(chosen)examBlue else examStroke)) {
        Row(Modifier.fillMaxWidth().padding(11.dp),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=Arrangement.spacedBy(10.dp)) {
            Image(painterResource(UI03ExamLogo(exam)),contentDescription=null,
                modifier=Modifier.size(62.dp).clip(RoundedCornerShape(14.dp)),contentScale=ContentScale.Crop)
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(4.dp)) {
                Text(exam.localizedName(locale).ifBlank {exam.name.ifBlank {exam.slug}},
                    color=examNavy,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,
                    maxLines=2,overflow=TextOverflow.Ellipsis,lineHeight=19.sp)
                Text(if(chosen)"Selected exam · Browse published tests" else "Tap to select target exam",
                    color=examMuted,fontSize=11.sp,maxLines=2)
            }
            Box(Modifier.size(37.dp).clip(CircleShape).background(examPale),contentAlignment=Alignment.Center) {
                Icon(if(chosen)Icons.Default.CheckCircle else Icons.Default.ChevronRight,
                    contentDescription=if(chosen)"Selected" else "Select exam",tint=examBlue)
            }
        }
    }
}

/** Test Center · Approved screen07.png. No fabricated exam/test counts. */
@Composable internal fun UI03CenterScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?) {
    var query by remember { mutableStateOf("") }
    var selectedExam by remember { mutableStateOf<String?>(null) }
    // After the actual async server-side exam preference update completes, allow normal page navigation.
    LaunchedEffect(s.examSlug,selectedExam) {
        if(selectedExam!=null && s.examSlug==selectedExam) {
            selectedExam=null
            vm.chooseMockType("")
            go(Page.MOCKS)
        }
    }
    UI03ScrollPage {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("categories") {
                UI03LiveTabs(false,
                    onMock={vm.chooseMockType("");go(Page.MOCKS)},
                    onLive={vm.chooseMockType("live");go(Page.MOCKS)})
                Spacer(Modifier.height(12.dp))
                UI03TypeTiles(active="",includeExpert=false) {kind->
                    vm.chooseMockType(kind);go(Page.MOCKS)
                }
                Spacer(Modifier.height(9.dp))
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                    Text("Select Exam",fontSize=21.sp,fontWeight=FontWeight.ExtraBold,
                        color=examNavy,modifier=Modifier.weight(1f))
                    if(s.examSlug.isNotBlank())Text("Target: ${s.examName}",color=examBlue,
                        fontSize=10.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
                }
            },
            NativeFunctionalSlot("exam_cards") {
                UI03Search(query,{query=it.take(90)},"Search Exam / Test")
                Spacer(Modifier.height(10.dp))
                val filtered=s.exams.filter {
                    query.isBlank() || "${it.name} ${it.nameEn} ${it.nameHi} ${it.slug}"
                        .contains(query,ignoreCase=true)
                }
                if(s.exams.isEmpty()) {
                    UI03Panel {Text("Published exams अभी उपलब्ध नहीं हैं",color=examMuted)
                        UI03Primary("Refresh Exams") {vm.refreshExams()} }
                } else if(filtered.isEmpty()) UI03Panel {Text("इस नाम से कोई परीक्षा नहीं मिली",color=examMuted)}
                else filtered.forEach {exam->
                    UI03ExamRow(exam,s.locale,chosen=exam.slug==s.examSlug) {
                        if(exam.slug==s.examSlug) {vm.chooseMockType("");go(Page.MOCKS)}
                        else {selectedExam=exam.slug;vm.chooseExam(exam)}
                    }
                    Spacer(Modifier.height(10.dp))
                }
                if(s.examSlug.isNotBlank()) {
                    UI03Primary("Browse Published Mock Tests",Modifier.fillMaxWidth()) {
                        vm.chooseMockType("");go(Page.MOCKS)
                    }
                }
            }
        ))
    }
}

@Composable private fun UI03MockCard(mock:JSONObject,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    val name=mock.localizedName(s.locale).ifBlank {"Published Mock Test"}
    val type=mock.string("type")
    val expert=type=="expert" || mock.optBoolean("premium_only",false)
    val locked=!s.premiumAccess && (expert || !mock.optBoolean("is_free",false))
    val questions=mock.optInt("question_count",0)
    val seconds=mock.optInt("duration_seconds",0)
    UI03Panel {
        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(10.dp),
            verticalAlignment=Alignment.Top) {
            Box(Modifier.size(58.dp).clip(RoundedCornerShape(14.dp))
                .background(MaterialTheme.colorScheme.primaryContainer),contentAlignment=Alignment.Center) {
                Image(painterResource(R.drawable.feature_mock_test),contentDescription=null,
                    modifier=Modifier.size(50.dp))
            }
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                Text(name,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,lineHeight=20.sp,
                    color=examNavy,maxLines=3,overflow=TextOverflow.Ellipsis)
                val sub=mock.optHuman("description_hi","description_en","exam_name_hi","exam_name_en")
                if(sub.isNotBlank())Text(sub,color=examMuted,fontSize=11.sp,maxLines=2,
                    overflow=TextOverflow.Ellipsis)
            }
            if(expert)Icon(Icons.Default.EmojiEvents,"Premium",tint=Color(0xFFE7A400))
        }
        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(7.dp),
            verticalAlignment=Alignment.CenterVertically) {
            if(questions>0)UI03DetailChip(Icons.Default.Assignment,"$questions Questions")
            if(seconds>0)UI03DetailChip(Icons.Default.Schedule,"${seconds/60} min")
            val marks=mock.opt("total_marks")?.toString()?.takeIf {it!="null" && it.isNotBlank()}
            if(marks!=null)UI03DetailChip(Icons.Default.EmojiEvents,"$marks Marks")
        }
        if(locked){
            Text(if(expert)"Expert Mock · Premium" else "Premium Test",
                fontSize=11.sp,color=Color(0xFFB85C05),fontWeight=FontWeight.Bold)
            UI03Primary("Unlock with Premium",Modifier.fillMaxWidth(),!s.busy){go(Page.PLANS)}
        } else UI03Primary("View Instructions",Modifier.fillMaxWidth(),!s.busy){
            vm.openMock(mock)
            go(Page.INSTRUCTIONS)
        }
    }
}

@Composable private fun UI03DetailChip(icon:ImageVector,label:String){
    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(2.dp)){
        Icon(icon,null,tint=examBlue,modifier=Modifier.size(15.dp))
        Text(label,color=examNavy,fontSize=10.sp,fontWeight=FontWeight.Medium,maxLines=1)
    }
}

/** Published Mock Catalog · Approved screen08.png. Filters are backed by existing API logic. */
@Composable internal fun UI03MocksScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?) {
    var search by remember { mutableStateOf("") }
    var newest by remember { mutableStateOf(true) }
    var showSort by remember { mutableStateOf(false) }
    var showFilter by remember { mutableStateOf(false) }
    fun changeType(kind:String){vm.chooseMockType(kind);vm.load(Page.MOCKS)}
    val items=s.payload.list()
    val shown=items.filter { mock ->
        search.isBlank() || "${mock.localizedName(s.locale)} ${mock.string("type")} ${mock.string("name")}".contains(search,ignoreCase=true)
    }.let {list -> if(newest)list.sortedByDescending{it.long("id")} else list.sortedBy{it.long("id")} }
    UI03ScrollPage {
        UI03Hero(if(s.mockFilter=="live")"Live Test" else "Mock Test",
            "वास्तविक परीक्षा के अनुसार पूर्ण अभ्यास करें और अपनी तैयारी को जाँचें।",
            R.drawable.ui03_exam_hero_08)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("filters") {
                UI03LiveTabs(s.mockFilter=="live",onMock={changeType("")},onLive={changeType("live")})
                Spacer(Modifier.height(13.dp))
                UI03TypeTiles(s.mockFilter,includeExpert=true,onSelect=::changeType)
                Spacer(Modifier.height(12.dp))
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(7.dp),
                    verticalAlignment=Alignment.CenterVertically) {
                    UI03Search(search,{search=it.take(90)},"Search Mock Test...",Modifier.weight(1f))
                    Box {
                        OutlinedButton(onClick={showFilter=true},
                            contentPadding=PaddingValues(horizontal=8.dp),
                            modifier=Modifier.heightIn(min=49.dp),shape=RoundedCornerShape(23.dp)){
                            Icon(Icons.Default.FilterList,"Filter tests",tint=examBlue)
                        }
                        DropdownMenu(expanded=showFilter,onDismissRequest={showFilter=false}) {
                            (listOf("" to "All Tests","live" to "Live Test")+
                                types.map {it.key to it.title}).forEach {(kind,title)->
                                DropdownMenuItem(text={Text(title)},onClick={showFilter=false;changeType(kind)})
                            }
                        }
                    }
                    Box {
                        OutlinedButton(onClick={showSort=true},
                            contentPadding=PaddingValues(horizontal=8.dp),
                            modifier=Modifier.heightIn(min=49.dp),shape=RoundedCornerShape(23.dp)) {
                            Icon(Icons.Default.Sort,"Sort tests",tint=examBlue)
                        }
                        DropdownMenu(expanded=showSort,onDismissRequest={showSort=false}) {
                            DropdownMenuItem(text={Text("Newest first")},onClick={newest=true;showSort=false})
                            DropdownMenuItem(text={Text("Oldest first")},onClick={newest=false;showSort=false})
                        }
                    }
                }
            },
            NativeFunctionalSlot("live_tests") {
                if(s.examSlug.isBlank()) {
                    UI03Panel {
                        Text("पहले Target Exam चुनें",color=examNavy,fontWeight=FontWeight.Bold)
                        ExamPicker(s,vm)
                    }
                } else Text(s.examName.ifBlank{"Selected Exam"},fontSize=12.sp,
                    fontWeight=FontWeight.SemiBold,color=examBlue)
            },
            NativeFunctionalSlot("mock_cards") {
                if(shown.isEmpty())UI03Panel {
                    Text(if(items.isNotEmpty())"Search से कोई Test नहीं मिला"
                         else "इस परीक्षा में अभी कोई Published Test उपलब्ध नहीं है",color=examMuted)
                    UI03Primary("Refresh Tests") {vm.load(Page.MOCKS)}
                }
                else shown.forEach {mock->
                    UI03MockCard(mock,s,vm,go)
                    Spacer(Modifier.height(9.dp))
                }
            }
        ))
    }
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
        UI03Hero("Test Instructions","टेस्ट शुरू करने से पहले दिए गए निर्देशों को ध्यान से पढ़ें।",
            R.drawable.ui03_exam_hero_09)
        UI03Panel {
            Row(verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(11.dp)) {
                Image(painterResource(R.drawable.feature_exams),null,
                    modifier=Modifier.size(70.dp).clip(RoundedCornerShape(15.dp)))
                Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                    Text(mock.localizedName(s.locale).ifBlank{"Selected Test"},fontSize=17.sp,
                        lineHeight=21.sp,color=examNavy,fontWeight=FontWeight.ExtraBold)
                    Text(s.examName.ifBlank{"VertexExam"},color=examMuted,fontSize=12.sp)
                }
            }
            HorizontalDivider(color=examStroke)
            Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.SpaceEvenly) {
                UI03InstructionMetric(Icons.Default.Assignment,if(count>0)"$count" else "—","प्रश्न",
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
            Text("महत्वपूर्ण निर्देश",Modifier.weight(1f),color=examNavy,
                fontWeight=FontWeight.ExtraBold,fontSize=21.sp)
            Text("ⓘ कृपया ध्यान से पढ़ें",color=examBlue,fontSize=11.sp)
        }
        UI03Panel {
            if(count>0) UI03InstructionRow(Icons.Default.CheckCircle,Color(0xFF13A55B),
                "इस टेस्ट में कुल $count प्रश्न हैं${if(correct!=null)"; प्रत्येक सही उत्तर पर $correct अंक मिलेंगे।" else "।"}")
            if(seconds>0) UI03InstructionRow(Icons.Default.Schedule,Color(0xFF793EED),
                "टेस्ट के लिए ${seconds/60} मिनट का समय दिया गया है।")
            if(wrong!=null)UI03InstructionRow(Icons.Default.Info,Color(0xFFE34943),
                "गलत उत्तर पर $wrong अंक लागू होंगे (वास्तविक Exam Policy)।")
            UI03InstructionRow(Icons.Default.Refresh,examBlue,
                "आप Questions के बीच आ-जा सकते हैं; उत्तर Save करने की स्थिति Player में दिखेगी।")
            UI03InstructionRow(Icons.Default.Bookmark,Color(0xFFF49B12),
                "बाद में देखने के लिए Question को Mark for Review कर सकते हैं।")
            if(decline!=null || blank!=null) UI03InstructionRow(Icons.Default.Assignment,
                Color(0xFF8A50D4),buildString {
                    if(decline!=null)append("Explicit Skip: $decline अंक")
                    if(decline!=null && blank!=null)append("  ·  ")
                    if(blank!=null)append("Unanswered: $blank अंक")
                })
            val official=instructions.optHuman("instructions_hi","instructions_en")
            if(official.isNotBlank()) {
                HorizontalDivider(color=examStroke)
                Text("अधिकृत परीक्षा निर्देश",fontWeight=FontWeight.Bold,color=examNavy)
                Text(official,fontSize=13.sp,lineHeight=19.sp,color=examNavy)
            }
        }
        Surface(color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(16.dp),
            border=BorderStroke(1.dp,examStroke),shadowElevation=2.dp) {
            Row(Modifier.fillMaxWidth().clickable(role=Role.Checkbox,onClick={consent=!consent})
                .padding(9.dp),verticalAlignment=Alignment.CenterVertically) {
                Checkbox(checked=consent,onCheckedChange={consent=it})
                Text("मैंने सभी निर्देशों को पढ़ लिया है और मैं टेस्ट शुरू करने के लिए तैयार हूँ।",
                    color=examNavy,fontWeight=FontWeight.SemiBold,fontSize=13.sp,lineHeight=19.sp)
            }
        }
        if(locked) {
            UI03Primary("Unlock with Premium",Modifier.fillMaxWidth()) {go(Page.PLANS)}
        } else UI03Primary("टेस्ट शुरू करें",Modifier.fillMaxWidth(),
            consent && !s.busy && mock.long("id")>0) {vm.startMock{go(Page.PLAYER)}}
        Spacer(Modifier.height(14.dp))
    }
}
