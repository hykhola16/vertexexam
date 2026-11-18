package `in`.vertexexam.app.ui

import android.app.Activity
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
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
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.sdui.ScreenPresentation
import com.android.billingclient.api.ProductDetails
import org.json.JSONObject

/** UI-05: native-only visual replacement for six account screens.
 * Business operations continue to use existing ViewModel methods, billing gateway,
 * approved routes, entitlement checks and API contracts. No synthetic metrics/prices.
 */
private val aBlue:Color @Composable get()=MaterialTheme.colorScheme.primary
private val aDeep:Color @Composable get()=MaterialTheme.colorScheme.primaryContainer
private val aInk:Color @Composable get()=MaterialTheme.colorScheme.onSurface
private val aSub:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
private val aEdge:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
private val aBg:Color @Composable get()=MaterialTheme.colorScheme.background
private val aGreen=Color(0xFF17944A)
private val aOrange=Color(0xFFF09B20)
private val aRed=Color(0xFFCF3747)
private val aPurple=Color(0xFF7657D9)
private val aGradient:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))
private val aPaleGradient:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.surfaceVariant,MaterialTheme.colorScheme.primaryContainer))

internal fun studentSourceLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "pyq","previous_year"->if(locale=="hi")"पिछला वर्ष" else "Previous Year"
    "mock","mock_test"->if(locale=="hi")"मॉक टेस्ट" else "Mock Test"
    "live","live_test"->if(locale=="hi")"लाइव टेस्ट" else "Live Test"
    "practice"->if(locale=="hi")"अभ्यास" else "Practice"
    "recovery"->if(locale=="hi")"रिकवरी" else "Recovery"
    "revision"->if(locale=="hi")"दोहराव" else "Revision"
    else->if(locale=="hi")"अन्य स्रोत" else "Other source"
}

internal fun supportStatusLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "open","new"->if(locale=="hi")"नया" else "New"
    "pending"->if(locale=="hi")"लंबित" else "Pending"
    "in_progress","processing"->if(locale=="hi")"जाँच जारी है" else "In progress"
    "resolved","closed"->if(locale=="hi")"समाधान हो गया" else "Resolved"
    else->if(locale=="hi")"अपडेट किया गया" else "Updated"
}

internal fun isUI05AccountPage(page:Page)=page in setOf(
    Page.BOOKMARKS,Page.PROFILE,Page.EDIT_PROFILE,Page.PLANS,Page.NOTIFICATIONS,Page.SETTINGS)

@Composable internal fun UI05AccountHeader(page:Page,locale:String,go:(Page)->Unit,openDevPanel:()->Unit) {
    val title=when(page){
        Page.BOOKMARKS->"मेरे बुकमार्क";Page.PROFILE->"My Profile";Page.EDIT_PROFILE->"प्रोफ़ाइल अपडेट करें"
        Page.PLANS->"प्लान और भुगतान";Page.NOTIFICATIONS->"सूचनाएँ और रिमाइंडर";else->"सेटिंग्स और सहायता"
    }
    val en=when(page){
        Page.BOOKMARKS->"Saved questions";Page.PROFILE->"Your Journey · Your Progress"
        Page.EDIT_PROFILE->"Edit Profile";Page.PLANS->"Plans & Billing"
        Page.NOTIFICATIONS->"Notifications";else->"Settings & Help"
    }
    Surface(color=aBlue,shadowElevation=3.dp) {
        Row(Modifier.fillMaxWidth().background(aGradient).heightIn(min=60.dp)
            .padding(horizontal=10.dp,vertical=7.dp),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=Arrangement.spacedBy(9.dp)) {
            Surface(shape=CircleShape,color=Color.White) {
                IconButton(onClick={go(if(page==Page.PROFILE)Page.HOME else Page.PROFILE)},
                    modifier=Modifier.size(38.dp)) {
                    Icon(Icons.Default.ArrowBack,"Back",tint=aInk)
                }
            }
            Column(Modifier.weight(1f)) {
                Text(if(locale=="hi")title else en,color=Color.White,fontWeight=FontWeight.ExtraBold,fontSize=17.sp,
                    maxLines=1,overflow=TextOverflow.Ellipsis)
            }
            if(vdaeDeveloperToolsEnabled() && page==Page.SETTINGS) {
                IconButton(onClick=openDevPanel,modifier=Modifier.size(38.dp)) {
                    Icon(Icons.Default.DeveloperMode,"Developer preview controls",tint=Color.White)
                }
            }
            Text("VertexExam",fontSize=13.sp,fontWeight=FontWeight.ExtraBold,color=Color.White)
        }
    }
}

@Composable private fun Frame05(body:@Composable ColumnScope.()->Unit) {
    BoxWithConstraints(Modifier.fillMaxSize().background(aBg)) {
        val inset=if(maxWidth<365.dp)12.dp else if(maxWidth>=600.dp)25.dp else 15.dp
        Column(Modifier.align(Alignment.TopCenter).widthIn(max=840.dp).fillMaxWidth()
            .verticalScroll(rememberScrollState())
            .padding(horizontal=inset,vertical=12.dp).navigationBarsPadding(),
            verticalArrangement=Arrangement.spacedBy(12.dp),content=body)
    }
}
@Composable private fun Card05(modifier:Modifier=Modifier,body:@Composable ColumnScope.()->Unit) {
    Surface(modifier=modifier.fillMaxWidth(),color=MaterialTheme.colorScheme.surface,shape=RoundedCornerShape(19.dp),
        shadowElevation=3.dp,border=BorderStroke(1.dp,aEdge)) {
        Column(Modifier.padding(13.dp),verticalArrangement=Arrangement.spacedBy(10.dp),content=body)
    }
}
@Composable private fun Title05(title:String,icon:ImageVector=Icons.Default.VerifiedUser,detail:String?=null){
    Row(horizontalArrangement=Arrangement.spacedBy(9.dp),verticalAlignment=Alignment.CenterVertically){
        Icon(icon,null,tint=aBlue,modifier=Modifier.size(21.dp))
        Column(Modifier.weight(1f)) {
            Text(title,color=aInk,fontWeight=FontWeight.ExtraBold,fontSize=15.sp,lineHeight=19.sp)
            if(!detail.isNullOrBlank())Text(detail,color=aSub,fontSize=11.sp)
        }
    }
}
@Composable private fun Chip05(text:String,color:Color=aBlue) {
    Surface(color=color.copy(alpha=.10f),shape=RoundedCornerShape(20.dp)) {
        Text(text,color=color,fontSize=10.sp,fontWeight=FontWeight.Bold,
            modifier=Modifier.padding(horizontal=10.dp,vertical=5.dp),maxLines=2)
    }
}
@Composable private fun Action05(label:String,modifier:Modifier=Modifier,enabled:Boolean=true,
    icon:ImageVector=Icons.Default.ArrowForward,onClick:()->Unit){
    Row(modifier.clip(RoundedCornerShape(14.dp)).background(if(enabled)aGradient
        else Brush.horizontalGradient(listOf(aSub,aSub)))
        .clickable(enabled=enabled,role=Role.Button,onClick=onClick).heightIn(min=48.dp)
        .padding(horizontal=13.dp,vertical=7.dp),
        horizontalArrangement=Arrangement.Center,verticalAlignment=Alignment.CenterVertically){
        Text(label,color=Color.White,fontWeight=FontWeight.Bold,fontSize=13.sp,
            textAlign=TextAlign.Center,modifier=Modifier.weight(1f,fill=false))
        Spacer(Modifier.width(7.dp))
        Icon(icon,null,tint=Color.White,modifier=Modifier.size(17.dp))
    }
}
@Composable private fun Quiet05(label:String,modifier:Modifier=Modifier,enabled:Boolean=true,
    icon:ImageVector=Icons.Default.ChevronRight,onClick:()->Unit){
    Surface(modifier=modifier,shape=RoundedCornerShape(13.dp),color=MaterialTheme.colorScheme.surface,
        border=BorderStroke(1.dp,aBlue.copy(alpha=.45f))){
        Row(Modifier.clickable(enabled=enabled,role=Role.Button,onClick=onClick)
            .heightIn(min=44.dp).padding(horizontal=10.dp,vertical=5.dp),
            horizontalArrangement=Arrangement.Center,verticalAlignment=Alignment.CenterVertically){
            Text(label,color=if(enabled)aBlue else aSub,fontSize=12.sp,fontWeight=FontWeight.SemiBold,
                textAlign=TextAlign.Center,modifier=Modifier.weight(1f,fill=false))
            Spacer(Modifier.width(5.dp));Icon(icon,null,tint=aBlue,modifier=Modifier.size(17.dp))
        }
    }
}
@Composable private fun Cell05(icon:ImageVector,iconColor:Color,title:String,caption:String="",
    trailing:String?=null,onClick:(()->Unit)?=null) {
    Row(Modifier.fillMaxWidth().then(if(onClick!=null)Modifier.clip(RoundedCornerShape(13.dp))
        .clickable(role=Role.Button,onClick=onClick) else Modifier)
        .padding(vertical=7.dp,horizontal=3.dp),horizontalArrangement=Arrangement.spacedBy(10.dp),
        verticalAlignment=Alignment.CenterVertically) {
        Box(Modifier.size(38.dp).clip(RoundedCornerShape(12.dp))
            .background(iconColor.copy(alpha=.12f)),contentAlignment=Alignment.Center) {
            Icon(icon,null,tint=iconColor,modifier=Modifier.size(21.dp))
        }
        Column(Modifier.weight(1f)) {
            Text(title,color=aInk,fontSize=13.sp,fontWeight=FontWeight.SemiBold,maxLines=2)
            if(caption.isNotBlank())Text(caption,color=aSub,fontSize=10.sp,maxLines=2)
        }
        if(!trailing.isNullOrBlank())Text(trailing,color=aSub,fontSize=11.sp,maxLines=1)
        if(onClick!=null)Icon(Icons.Default.ChevronRight,null,tint=aBlue,modifier=Modifier.size(20.dp))
    }
}
@Composable private fun Divider05(){HorizontalDivider(color=aEdge,thickness=.7.dp)}
@Composable private fun Avatar05(name:String,modifier:Modifier=Modifier){
    Box(modifier.size(68.dp).clip(CircleShape).background(aPaleGradient),
        contentAlignment=Alignment.Center){
        val initials=name.trim().split(Regex("\\s+")).filter{it.isNotBlank()}
            .take(2).joinToString(""){it.take(1).uppercase()}.ifBlank{"V"}
        Text(initials,color=aDeep,fontWeight=FontWeight.ExtraBold,fontSize=25.sp)
    }
}
@Composable private fun Hint05(text:String){Text(text,color=aSub,fontSize=11.sp,lineHeight=16.sp)}

/** Profile: identity and exam are real state. No simulated subscription or test statistics. */
@Composable internal fun UI05Profile(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null) {
    val me=s.me
    val name=me.string("name").ifBlank{"Student"}
    var showExamPicker by remember {mutableStateOf(false)}
    Frame05 {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("profile_header") {
                Card05 {
                    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(13.dp)) {
                        Avatar05(name)
                        Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(3.dp)){
                            Text(name,color=aInk,fontSize=19.sp,fontWeight=FontWeight.ExtraBold)
                            me.string("phone_e164").ifBlank{me.string("mobile")}.takeIf{it.isNotBlank()}?.let{
                                Text(it,color=aSub,fontSize=12.sp)
                            }
                            me.string("email").takeIf{it.isNotBlank()}?.let{Text(it,color=aSub,fontSize=11.sp)}
                        }
                        IconButton(onClick={go(Page.EDIT_PROFILE)}){Icon(Icons.Default.Edit,"Edit Profile",tint=aBlue)}
                    }
                    Divider05()
                    Row(verticalAlignment=Alignment.CenterVertically){
                        Icon(Icons.Default.TrackChanges,null,tint=aBlue)
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f)) {
                            Text("Target Exam",fontSize=10.sp,color=aSub)
                            Text(s.examName.ifBlank{"Exam not selected"},fontSize=13.sp,
                                fontWeight=FontWeight.Bold,color=aInk)
                        }
                        Quiet05("Change",icon=Icons.Default.SwapHoriz){showExamPicker=!showExamPicker}
                    }
                    if(showExamPicker){
                        Divider05()
                        if(s.exams.isEmpty())Quiet05("Load available exams",icon=Icons.Default.Refresh){vm.refreshExams()}
                        s.exams.forEach{exam ->
                            Cell05(Icons.Default.Assignment,aBlue,
                                exam.localizedName(s.locale).ifBlank{exam.slug},
                                if(exam.slug==s.examSlug)"Currently selected" else "Select target exam") {
                                vm.chooseExam(exam);showExamPicker=false
                            }
                        }
                    }
                }
            },
            NativeFunctionalSlot("statistics") {
                Card05 {
                    Title05("My Subscription",Icons.Default.WorkspacePremium)
                    Hint05("Membership और कीमत हमेशा Verified Billing System से आएँगी।")
                    Action05("View Plans & Billing",icon=Icons.Default.ChevronRight){go(Page.PLANS)}
                }
                if(s.historyRows.isNotEmpty())Card05 {
                    Title05("Loaded Test Activity",Icons.Default.AssignmentTurnedIn)
                    Chip05("${s.historyRows.size} test attempts",aGreen)
                    Hint05("पूरे टेस्ट इतिहास और सत्यापित परिणाम Results में देखें।")
                    Quiet05("Test History"){go(Page.HISTORY)}
                }
            },
            NativeFunctionalSlot("achievements") {
                Card05 {
                    Title05("Account & Activity",Icons.Default.Dashboard)
                    Cell05(Icons.Default.Edit,aBlue,"Edit Profile","Update your personal details") {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.History,aPurple,"Test History","Your previous mock and live attempts") {go(Page.HISTORY)}
                    Divider05()
                    Cell05(Icons.Default.TrackChanges,aGreen,"Weakness Progress","Review verified concept evidence") {go(Page.WEAKNESS)}
                    Divider05()
                    Cell05(Icons.Default.WorkspacePremium,aOrange,"Plans & Billing","Subscriptions and Google Play purchases") {go(Page.PLANS)}
                    Divider05()
                    Cell05(Icons.Default.Bookmark,aBlue,"My Bookmarks","Saved questions library") {go(Page.BOOKMARKS)}
                    Divider05()
                    Cell05(Icons.Default.Notifications,aRed,"Notifications","Reminders and account updates") {go(Page.NOTIFICATIONS)}
                    Divider05()
                    Cell05(Icons.Default.Settings,aSub,"Settings & Help","Preferences, privacy and support") {go(Page.SETTINGS)}
                    Divider05()
                    Cell05(Icons.Default.Place,aPurple,"Change Address","Requires admin approval") {go(Page.ADDRESS_CHANGE)}
                }
            }
        ))
        Quiet05("Refresh Profile",Modifier.fillMaxWidth(),enabled=!s.busy,icon=Icons.Default.Refresh) {
            vm.load(Page.PROFILE)
        }
    }
}

/** Only name and locale are editable with the existing PATCH auth/me endpoint.
 * Other reference-image fields are read-only, never sent as unsupported API fields.
 */
@Composable internal fun UI05EditProfile(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    var name by remember(s.me.string("name")){mutableStateOf(s.me.string("name"))}
    var locale by remember(s.locale){mutableStateOf(s.locale)}
    Frame05 {
        Card05 {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(12.dp)){
                Avatar05(name.ifBlank{"Student"},Modifier.size(86.dp))
                Column(Modifier.weight(1f)){
                    Text("प्रोफ़ाइल फोटो",color=aInk,fontSize=17.sp,fontWeight=FontWeight.ExtraBold)
                    Hint05("Profile photo update is not available yet. Your account initials are shown instead.")
                }
            }
        }
        Card05 {
            Title05("Personal Information",Icons.Default.PersonOutline)
            OutlinedTextField(value=name,onValueChange={name=it.take(100)},modifier=Modifier.fillMaxWidth(),
                singleLine=true,label={Text("Full Name *")},leadingIcon={Icon(Icons.Default.Person,null)},
                colors=vertexOutlinedFieldColors(),
                supportingText={Text("कम से कम 2 अक्षर")})
            val phone=s.me.string("phone_e164").ifBlank{s.me.string("mobile")}
            Cell05(Icons.Default.Phone,aBlue,"Mobile Number",phone.ifBlank{"Not provided"})
            Divider05()
            Cell05(Icons.Default.Email,aBlue,"Email Address",
                s.me.string("email").ifBlank{"Not provided / not verified"})
            Hint05("Mobile और Email में बदलाव के लिए अलग सुरक्षित OTP Verification आवश्यक है।")
        }
        Card05 {
            Title05("Target Exam & Address",Icons.Default.TrackChanges)
            Cell05(Icons.Default.TrackChanges,aBlue,"Selected Exam",s.examName.ifBlank{"No exam selected"}) {
                go(Page.HOME)
            }
            Divider05()
            Cell05(Icons.Default.Place,aPurple,"Address", "Address change requires admin approval") {
                go(Page.ADDRESS_CHANGE)
            }
            Hint05("Exam या Address बदलने के लिए उनके मौजूदा अलग Verified Flows इस्तेमाल होंगे।")
        }
        Card05 {
            Title05("Preferred Language",Icons.Default.Language)
            Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                listOf("hi" to "हिंदी (Hindi)","en" to "English").forEach{(key,label)->
                    FilterChip(selected=locale==key,onClick={locale=key},
                        modifier=Modifier.weight(1f),label={Text(label,fontSize=12.sp)},
                        leadingIcon=if(locale==key) {
                            { Icon(Icons.Default.Check,null,Modifier.size(16.dp)) }
                        } else null)
                }
            }
        }
        Card05 {
            Title05("Account Security",Icons.Default.VerifiedUser)
            Hint05("• मोबाइल या ईमेल बदलने पर अलग OTP Verification आवश्यक होगा।")
            Hint05("• आपके पुराने Test Results और Progress सुरक्षित रहेंगे।")
            Hint05("• Save Changes केवल Name और Preferred Language को Update करेगा।")
        }
        Action05("बदलाव सहेजें · Save Changes",Modifier.fillMaxWidth(),
            enabled=!s.busy && name.trim().length>=2,icon=Icons.Default.Save){
            vm.editProfile(name.trim(),locale)
        }
    }
}

/** Bookmarks go through the existing server-side premium entitlement gate and vm.openBookmark. */
@Composable internal fun UI05Bookmarks(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null) {
    val locked=s.payload.optBoolean("locked",false) ||
        !s.payload.optBoolean("premium",true) && s.bookmarkRows.isEmpty()
    var query by remember {mutableStateOf("")}
    val rows=s.bookmarkRows.filter { item ->
        query.isBlank() || item.optHuman("stem_hi","stem_en").contains(query,ignoreCase=true) ||
            item.string("source_kind").contains(query,ignoreCase=true)
    }
    Frame05 {
        Card05 {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)){
                Icon(Icons.Default.Bookmarks,null,tint=aBlue,modifier=Modifier.size(39.dp))
                Column(Modifier.weight(1f)){
                    Text("Saved Questions Library",color=aInk,fontSize=18.sp,fontWeight=FontWeight.ExtraBold)
                    Hint05("अपने सुरक्षित Bookmark किए प्रश्न")
                }
            }
            if(!locked)Chip05("${s.bookmarkRows.size} saved questions",aGreen)
        }
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("filters") {
                if(!locked)Card05 {
                    OutlinedTextField(value=query,onValueChange={query=it.take(80)},
                        modifier=Modifier.fillMaxWidth(),singleLine=true,
                        leadingIcon={Icon(Icons.Default.Search,null)},label={Text("Search saved questions")},
                        colors=vertexOutlinedFieldColors())
                    Hint05("Search by question text or source. Your saved questions stay available on this account.")
                }
            },
            NativeFunctionalSlot("empty_state") {
                if(locked)Card05 {
                    Title05("Premium Saved Library",Icons.Default.Lock)
                    Hint05("Free में जो प्रश्न Bookmark किए हैं, वे सुरक्षित हैं। पूरी Library देखने के लिए verified Premium आवश्यक है।")
                    Action05("View Verified Premium Plans"){go(Page.PLANS)}
                } else if(rows.isEmpty())Card05 {
                    Title05(if(query.isBlank())"No Saved Questions" else "No Search Results",Icons.Default.BookmarkBorder)
                    Hint05("${if(query.isBlank())"अभी कोई Saved Question नहीं मिला।" else "दूसरे शब्द से Search करें।"}")
                    Quiet05("Refresh Bookmarks",enabled=!s.busy,icon=Icons.Default.Refresh){vm.load(Page.BOOKMARKS)}
                }
            },
            NativeFunctionalSlot("bookmarked_questions") {
                if(!locked)rows.forEachIndexed{index,item ->
                    Card05 {
                        Row(verticalAlignment=Alignment.CenterVertically) {
                            Chip05("Question ${index+1}")
                            Spacer(Modifier.weight(1f))
                            val from=item.string("source_kind")
                            if(from.isNotBlank())Chip05(studentSourceLabel(from,s.locale),aPurple)
                        }
                        BilingualLines(item,"stem")
                        item.optInt("source_position").takeIf{it>0}?.let{Hint05("Question reference: $it")}
                        Action05("Open Saved Question",enabled=!s.busy,
                            icon=Icons.Default.OpenInNew){vm.openBookmark(item){go(it)}}
                    }
                }
            }
        ))
    }
}

/** Notifications show only real backend messages. No fake settings toggles or mark-all API. */
@Composable internal fun UI05Notifications(s:NativeUiState,vm:NativeViewModel,
    presentation:ScreenPresentation?=null){
    val notifications=s.payload.list()
    var category by remember{mutableStateOf("all")}
    val categories=notifications.map{it.string("category")}.filter{it.isNotBlank()}.distinct().take(8)
    val unreadCount=notifications.count{it.isNull("read_at") || it.string("read_at").isBlank()}
    val filtered=notifications.filter{item->
        when(category){"all"->true;"unread"->item.isNull("read_at") || item.string("read_at").isBlank()
            else->item.string("category")==category}
    }
    Frame05 {
        Card05 {
            Title05("आपकी तैयारी से जुड़ी सूचनाएँ",Icons.Default.NotificationsActive,
                "Tests, Revision, Account और Support")
            Row(horizontalArrangement=Arrangement.spacedBy(7.dp),verticalAlignment=Alignment.CenterVertically){
                if(notifications.isNotEmpty())Chip05("${unreadCount} unread",aBlue)
                    else Hint05(if(s.locale=="hi")"नई सूचनाएँ उपलब्ध होने पर यहाँ दिखेंगी।" else "New notifications will appear here when available.")
                Spacer(Modifier.weight(1f))
                Quiet05("Refresh",icon=Icons.Default.Refresh,enabled=!s.busy){vm.load(Page.NOTIFICATIONS)}
            }
        }
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("categories") {
                Row(Modifier.horizontalScroll(rememberScrollState()),
                    horizontalArrangement=Arrangement.spacedBy(7.dp)){
                    (listOf("all","unread")+categories).distinct().forEach{type->
                        FilterChip(selected=category==type,onClick={category=type},
                            label={Text(when(type){"all"->"सभी (All)";"unread"->"Unread";else->type.replaceFirstChar{it.uppercase()}},
                                fontSize=11.sp)})
                    }
                }
            },
            NativeFunctionalSlot("empty_state") {
                if(filtered.isEmpty())Card05 {
                    Title05("No notifications",Icons.Default.NotificationsNone)
                    Hint05(if(notifications.isEmpty())"आपकी सूचनाएँ अभी उपलब्ध नहीं हैं।"
                        else "इस Filter के लिए कोई सूचना नहीं मिली।")
                    Quiet05("Reload",icon=Icons.Default.Refresh,enabled=!s.busy){vm.load(Page.NOTIFICATIONS)}
                }
            },
            NativeFunctionalSlot("notification_cards") {
                filtered.forEach{n->
                    val unread=n.isNull("read_at") || n.string("read_at").isBlank()
                    val type=n.string("category")
                    val accent=when(type.lowercase()){
                        "test","tests","live"->aRed;"revision","recovery"->aPurple
                        "account","security"->aBlue;else->aGreen
                    }
                    Card05 {
                        Row(verticalAlignment=Alignment.Top,horizontalArrangement=Arrangement.spacedBy(10.dp)){
                            Box(Modifier.size(42.dp).clip(RoundedCornerShape(13.dp))
                                .background(accent.copy(alpha=.12f)),contentAlignment=Alignment.Center){
                                Icon(when(type.lowercase()){
                                    "test","tests","live"->Icons.Default.Campaign
                                    "revision","recovery"->Icons.Default.EventAvailable
                                    else->Icons.Default.NotificationsActive},null,tint=accent)
                            }
                            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(4.dp)){
                                Text(n.string("title").ifBlank{"Notification"},fontSize=14.sp,
                                    color=aInk,fontWeight=FontWeight.ExtraBold)
                                Text(n.string("message"),color=aSub,fontSize=12.sp,lineHeight=17.sp)
                                Row(verticalAlignment=Alignment.CenterVertically){
                                    n.string("created_at").takeIf{it.isNotBlank()}?.let{
                                        Text(displayDateTime(it),color=aSub,fontSize=10.sp)
                                    }
                                    Spacer(Modifier.weight(1f))
                                    if(unread)Chip05("Unread",aRed)
                                }
                            }
                        }
                        if(unread)Quiet05("Mark as Read",Modifier.fillMaxWidth(),enabled=!s.busy,
                            icon=Icons.Default.MarkEmailRead){vm.markNotification(n.long("id"))}
                    }
                }
            }
        ))
        Hint05("Notifications are verified and updated automatically.")
    }
}

/** Settings keep all existing write paths, confirmations and server-side account gates. */
@Composable internal fun UI05Settings(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null){
    var subject by remember{mutableStateOf("")}
    var detail by remember{mutableStateOf("")}
    var deletionPassword by remember{mutableStateOf("")}
    var confirmDeletion by remember{mutableStateOf(false)}
    var deleteExpanded by remember{mutableStateOf(false)}
    var signOutConfirm by remember{mutableStateOf(false)}
    Frame05 {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("preferences") {
                Card05 {
                    Title05("दिखावट और भाषा",Icons.Default.Palette,"Appearance & Language")
                    Hint05("App Theme")
                    Row(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                        listOf("system" to "System","light" to "Light","dark" to "Dark").forEach{(id,label)->
                            FilterChip(selected=s.themeMode==id,onClick={vm.setTheme(id)},
                                modifier=Modifier.weight(1f),label={Text(label,fontSize=11.sp)})
                        }
                    }
                    Divider05()
                    Cell05(Icons.Default.Language,aBlue,"Preferred Language",
                        if(s.locale=="hi")"हिंदी" else "English") {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.Person,aPurple,"Edit Profile","Name and account settings") {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.Notifications,aOrange,"Notifications","Read verified account messages") {go(Page.NOTIFICATIONS)}
                }
                Card05 {
                    Title05("Active Sessions",Icons.Default.Devices)
                    Quiet05("Load Signed-in Devices",enabled=!s.busy,icon=Icons.Default.Refresh){vm.loadSessions()}
                    s.accountSessions.filter{it.has("device_name")}.forEach{session->
                        Row(verticalAlignment=Alignment.CenterVertically,
                            horizontalArrangement=Arrangement.spacedBy(8.dp)){
                            Icon(Icons.Default.PhoneAndroid,null,tint=aBlue)
                            Column(Modifier.weight(1f)){
                                Text(session.string("device_name"),color=aInk,fontSize=12.sp)
                                if(session.optBoolean("current"))Chip05("Current",aGreen)
                            }
                            if(!session.optBoolean("current"))Quiet05("Revoke",enabled=!s.busy,
                                icon=Icons.Default.Close){vm.revokeSession(session.long("id"))}
                        }
                    }
                }
            },
            NativeFunctionalSlot("help") {
                Card05 {
                    Title05("सहायता और समर्थन",Icons.Default.SupportAgent,"Help & Support")
                    OutlinedTextField(value=subject,onValueChange={subject=it.take(120)},
                        modifier=Modifier.fillMaxWidth(),label={Text("Support ticket subject")},singleLine=true,
                        colors=vertexOutlinedFieldColors())
                    OutlinedTextField(value=detail,onValueChange={detail=it.take(2000)},
                        modifier=Modifier.fillMaxWidth(),label={Text("Describe the issue")},minLines=3,
                        colors=vertexOutlinedFieldColors())
                    Action05("Submit Support Ticket",enabled=!s.busy && subject.trim().length>=4 && detail.trim().length>=10,
                        icon=Icons.Default.Send){vm.support(subject.trim(),detail.trim())}
                    Quiet05("My Support Tickets",enabled=!s.busy,icon=Icons.Default.Refresh){vm.loadSupport()}
                    s.supportTickets.take(10).forEach{ticket->
                        if(ticket.has("subject"))Hint05("#${ticket.long("id")}  ${ticket.string("subject")} · ${supportStatusLabel(ticket.string("status"),s.locale)}")
                    }
                }
            },
            NativeFunctionalSlot("about") {
                Card05 {
                    Title05("सुरक्षा और गोपनीयता",Icons.Default.Security,"Security & Privacy")
                    Cell05(Icons.Default.Place,aBlue,"Address Change","Requires Admin Approval") {go(Page.ADDRESS_CHANGE)}
                    Divider05()
                    Cell05(Icons.Default.Lock,aGreen,"Account Data",if(s.locale=="hi")"आपके account की सुरक्षा सुरक्षित रखी गई है।" else "Your account data is securely protected.")
                    Divider05()
                    Cell05(Icons.Default.DeleteForever,aRed,"Delete Account","Requires password reauthentication") {
                        deleteExpanded=!deleteExpanded
                    }
                    if(deleteExpanded) {
                        Divider05()
                        Text("Account deletion request",color=aRed,fontWeight=FontWeight.Bold)
                        Hint05("यह कार्रवाई अपरिवर्तनीय हो सकती है। Password के बिना Request नहीं भेजी जाएगी।")
                        OutlinedTextField(value=deletionPassword,onValueChange={deletionPassword=it},
                            modifier=Modifier.fillMaxWidth(),singleLine=true,
                            visualTransformation=PasswordVisualTransformation(),
                            label={Text("Current Password")},colors=vertexOutlinedFieldColors())
                        Row(verticalAlignment=Alignment.CenterVertically){
                            Checkbox(confirmDeletion,onCheckedChange={confirmDeletion})
                            Text("I confirm the account deletion request",fontSize=12.sp,color=aInk)
                        }
                        Action05("Submit Deletion Request",Modifier.fillMaxWidth(),
                            enabled=!s.busy && deletionPassword.isNotBlank() && confirmDeletion,
                            icon=Icons.Default.DeleteForever){
                            vm.deletionRequest(deletionPassword,confirmDeletion){go(Page.WELCOME)}
                        }
                    }
                }
            }
        ))
        Card05 {
            Title05("Vertex Exam",Icons.Default.Info)
            Hint05("Practice · Analyse · Improve")
            Quiet05("Sign Out",Modifier.fillMaxWidth(),enabled=!s.busy,
                icon=Icons.Default.Logout){signOutConfirm=true}
        }
    }
    if(signOutConfirm)AlertDialog(onDismissRequest={signOutConfirm=false},
        title={Text("Sign Out?")},text={Text("आपको दोबारा Login करना होगा।")},
        confirmButton={TextButton(onClick={signOutConfirm=false;vm.logout{go(Page.LOGIN)}}){Text("Sign Out")}},
        dismissButton={TextButton(onClick={signOutConfirm=false}){Text("Cancel")}})
}

/** Google Play subscription presentation. PlayGateway/BillingViewModel are unchanged.
 * Every displayed purchase price is taken from Google Play ProductDetails, not the server.
 */
@Composable internal fun UI05Billing(locale:String="en",vm:BillingViewModel=hiltViewModel()) {
    val state by vm.state.collectAsState()
    val ctx=LocalContext.current
    val activity=ctx as? Activity
    LaunchedEffect(Unit){vm.connect()}
    val active=state.entitlement.optBoolean("premium",false)
    Frame05 {
        Card05 {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                Box(Modifier.size(57.dp).clip(RoundedCornerShape(16.dp))
                    .background(aGradient),contentAlignment=Alignment.Center) {
                    Icon(Icons.Default.WorkspacePremium,null,Modifier.size(34.dp),tint=Color.White)
                }
                Column(Modifier.weight(1f)) {
                    Text(if(active)"Premium Plan" else "VertexExam Premium",color=aInk,
                        fontSize=19.sp,fontWeight=FontWeight.ExtraBold)
                    Chip05(if(active)"Verified Premium Active" else "Free / Not Verified",
                        if(active)aGreen else aOrange)
                }
            }
            state.entitlement.string("expires_at").takeIf{it.isNotBlank()}?.let{
                Hint05("Verified valid until: ${displayDateTime(it)}")
            }
            Hint05(if(locale=="hi")"Membership केवल purchase verification के बाद सक्रिय होगी।"
                else "Membership is activated only after purchase verification.")
            if(active)Hint05(if(locale=="hi")"आपका Premium सक्रिय है। बदलाव Google Play में करें।"
                else "Your Premium membership is active. Manage changes in Google Play.")
            Quiet05("Refresh Entitlement",Modifier.fillMaxWidth(),enabled=!state.loading,
                icon=Icons.Default.Refresh){vm.refresh()}
        }
        state.message?.let{Card05 {Text(it,color=aInk,fontSize=12.sp)}}
        if(!active) Card05 {
            Title05("उपलब्ध प्लान चुनें",Icons.Default.WorkspacePremium,"Choose Your Plan")
            if(state.loading)LinearProgressIndicator(Modifier.fillMaxWidth())
            if(state.plans.isEmpty())Hint05("अभी कोई Verified Purchase Plan उपलब्ध नहीं है। Google Play और Server Connection जाँचें।")
        }
        if(!active) state.plans.forEach{plan->
            val productId=plan.string("play_product_id")
            val base=plan.string("play_base_plan_id")
            val product:ProductDetails?=state.products[productId]
            val eligible=product?.subscriptionOfferDetails.orEmpty().firstOrNull{it.basePlanId==base && it.offerId==null}
                ?:product?.subscriptionOfferDetails.orEmpty().firstOrNull{it.basePlanId==base}
            val phases=eligible?.pricingPhases?.pricingPhaseList.orEmpty()
            val price=phases.lastOrNull()?.formattedPrice
            val intro=phases.firstOrNull()?.takeIf{phases.size>1}?.formattedPrice
            Card05 {
                Row(verticalAlignment=Alignment.CenterVertically,
                    horizontalArrangement=Arrangement.spacedBy(8.dp)){
                    Icon(Icons.Default.Stars,null,tint=aBlue,modifier=Modifier.size(28.dp))
                    Column(Modifier.weight(1f)){
                        Text(billingPlanDisplayName(plan.string("name").ifBlank{plan.string("slug")}),color=aInk,
                            fontSize=16.sp,fontWeight=FontWeight.ExtraBold)
                        val days=plan.long("duration_days")
                        if(days>0)Hint05("Google Play billing cycle")
                    }
                    price?.let{Chip05(it,aGreen)}
                }
                if(intro!=null)Hint05("Introductory price: $intro · regular price: $price")
                if(price==null)Hint05("Price is available only when Google Play returns an eligible offer.")
                Action05("Subscribe with Google Play",enabled=!state.submitting && activity!=null && price!=null,
                    icon=Icons.Default.ShoppingCart){
                    val accountId=state.entitlement.obj("account").long("id")
                    if(accountId>0L)vm.buy(activity!!,productId,base,accountId)
                    else vm.refresh()
                }
            }
        } else {
            val source=state.entitlement.array("sources").objects().maxByOrNull { it.string("expires_at") }
            val sourcePlan=source?.string("plan").orEmpty()
            val catalogName=state.plans.firstOrNull{it.string("slug")==sourcePlan}?.string("name").orEmpty()
            Card05 {
                Title05("Current Plan",Icons.Default.VerifiedUser,"Active Membership")
                Text(billingPlanDisplayName(catalogName.ifBlank{sourcePlan}),color=aInk,
                    fontSize=18.sp,fontWeight=FontWeight.ExtraBold)
                state.entitlement.string("expires_at").takeIf{it.isNotBlank()}?.let{
                    Hint05("Valid until: ${displayDateTime(it)}")
                }
                Hint05("Manage or cancel your subscription in Google Play.")
            }
        }
        Card05 {
            Title05(if(locale=="hi")"Premium और Free" else "Premium & Free",Icons.Default.Star,
                if(locale=="hi")"सुरक्षित access" else "Secure access")
            Cell05(Icons.Default.VerifiedUser,aGreen,if(locale=="hi")"Premium Access" else "Premium Access",
                if(locale=="hi")"Verified Google Play purchase के बाद" else "After verified Google Play purchase")
            Divider05()
            Cell05(Icons.Default.Security,aBlue,if(locale=="hi")"सुरक्षित Billing" else "Protected Billing",
                if(locale=="hi")"Purchase status सुरक्षित रूप से verify होता है।" else "Purchase status is securely verified.")
        }
        Card05 {
            Title05("Payment & Subscription",Icons.Default.ReceiptLong)
            Quiet05("Restore Google Play Purchases",Modifier.fillMaxWidth(),enabled=!state.submitting,
                icon=Icons.Default.Restore){vm.restore()}
            Quiet05("Manage Subscription in Google Play",Modifier.fillMaxWidth(),icon=Icons.Default.OpenInNew){
                val intent=Intent(Intent.ACTION_VIEW,
                    Uri.parse("https://play.google.com/store/account/subscriptions?package=in.vertexexam.app"))
                ctx.startActivity(intent)
            }
            if(state.history.isEmpty())Hint05("No verified purchase history yet.")
            state.history.forEach{h->
                Divider05()
                Text("${billingPlanDisplayName(h.string("plan_name"))} · ${billingProviderDisplayName(h.string("provider"))} · ${billingStatusDisplayName(h.string("status"))}",
                    color=aInk,fontSize=12.sp)
            }
        }
        Hint05("Prices and billing cycles are shown by Google Play.")
    }
}
