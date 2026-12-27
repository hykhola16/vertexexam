package `in`.vertexexam.app.ui

import android.app.Activity
import android.content.Intent
import android.net.Uri
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import androidx.compose.foundation.Image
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
import androidx.compose.material.icons.automirrored.filled.*
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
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
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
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
    "mock","mock_test"->if(locale=="hi")"मॉक टेस्ट" else L("Mock Test")
    "live","live_test"->if(locale=="hi")"लाइव टेस्ट" else "Live Test"
    "practice"->if(locale=="hi")"अभ्यास" else "Practice"
    "recovery"->if(locale=="hi")"रिकवरी" else "Recovery"
    "revision"->if(locale=="hi")"दोहराव" else L("Revision")
    else->if(locale=="hi")"अन्य स्रोत" else "Other source"
}

internal fun supportStatusLabel(raw:String,locale:String):String=when(raw.lowercase()){
    "open","new"->if(locale=="hi")"नया" else "New"
    "pending"->if(locale=="hi")"लंबित" else "Pending"
    "in_progress","processing"->if(locale=="hi")"जाँच जारी है" else L("In progress")
    "resolved","closed"->if(locale=="hi")"समाधान हो गया" else "Resolved"
    else->if(locale=="hi")"अपडेट किया गया" else "Updated"
}

internal fun isUI05AccountPage(page:Page)=page in setOf(
    Page.BOOKMARKS,Page.PROFILE,Page.EDIT_PROFILE,Page.PLANS,Page.NOTIFICATIONS,Page.SETTINGS)

@Composable internal fun UI05AccountHeader(page:Page,locale:String,go:(Page)->Unit,openDevPanel:()->Unit) {
    val title=when(page){
        Page.BOOKMARKS->"मेरे बुकमार्क";Page.PROFILE->L("My Profile");Page.EDIT_PROFILE->"प्रोफ़ाइल अपडेट करें"
        Page.PLANS->"प्लान और भुगतान";Page.NOTIFICATIONS->"सूचनाएँ और रिमाइंडर";else->"सेटिंग्स और सहायता"
    }
    val en=when(page){
        Page.BOOKMARKS->"Saved questions";Page.PROFILE->"Your Journey · Your Progress"
        Page.EDIT_PROFILE->L("Edit Profile");Page.PLANS->L("Plans & Billing")
        Page.NOTIFICATIONS->L("Notifications");else->L("Settings & Help")
    }
    val cashfreeEnabled=if(page==Page.PLANS)hiltViewModel<BillingViewModel>().state.collectAsState().value.cashfreeAndroidEnabled else false
    Surface(color=aBlue,shadowElevation=3.dp) {
        Row(Modifier.fillMaxWidth().background(aGradient).heightIn(min=60.dp)
            .padding(horizontal=10.dp,vertical=7.dp),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=Arrangement.spacedBy(9.dp)) {
            Surface(shape=CircleShape,color=Color.White) {
                IconButton(onClick={go(if(page==Page.PROFILE)Page.HOME else Page.PROFILE)},
                    modifier=Modifier.size(38.dp)) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack,L("Back"),tint=aInk)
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
            if(page==Page.PLANS) {
                Column(horizontalAlignment=Alignment.End,verticalArrangement=Arrangement.spacedBy(1.dp),
                    modifier=Modifier.widthIn(max=132.dp)) {
                    if(cashfreeEnabled)Text(L(UiTextKey.BILLING_CASHFREE_NO_AUTO_DEBIT),fontSize=9.sp,fontWeight=FontWeight.Bold,
                        color=Color.White,maxLines=1,overflow=TextOverflow.Ellipsis)
                    Text(L(UiTextKey.BILLING_PLAY_AUTO_RENEWS),fontSize=9.sp,fontWeight=FontWeight.Bold,
                        color=Color.White,maxLines=1,overflow=TextOverflow.Ellipsis)
                }
            } else Text("VertexExam",fontSize=13.sp,fontWeight=FontWeight.ExtraBold,color=Color.White)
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
    icon:ImageVector=Icons.AutoMirrored.Filled.ArrowForward,onClick:()->Unit){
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
@Composable private fun Avatar05(name:String,modifier:Modifier=Modifier,photo:ByteArray?=null){
    Box(modifier.size(68.dp).clip(CircleShape).background(aPaleGradient),
        contentAlignment=Alignment.Center){
        val bitmap=remember(photo){photo?.let{runCatching{BitmapFactory.decodeByteArray(it,0,it.size)?.asImageBitmap()}.getOrNull()}}
        if(bitmap!=null){Image(bitmap,null,Modifier.fillMaxSize(),contentScale=ContentScale.Crop);return@Box}
        val initials=name.trim().split(Regex("\\s+")).filter{it.isNotBlank()}
            .take(2).joinToString(""){it.take(1).uppercase()}.ifBlank{"V"}
        Text(initials,color=aDeep,fontWeight=FontWeight.ExtraBold,fontSize=25.sp)
    }
}
private suspend fun compressStudentAvatar(context:android.content.Context,uri:Uri):ByteArray=withContext(Dispatchers.IO){
    val bitmap=if(android.os.Build.VERSION.SDK_INT>=28){
        val source=android.graphics.ImageDecoder.createSource(context.contentResolver,uri)
        android.graphics.ImageDecoder.decodeBitmap(source){decoder,info,_ -> decoder.setTargetSampleSize((maxOf(info.size.width,info.size.height)/1024).coerceAtLeast(1))}
    }else context.contentResolver.openInputStream(uri)?.use{BitmapFactory.decodeStream(it)}
        ?:throw IllegalArgumentException("Unable to open selected photo")
    val side=minOf(bitmap.width,bitmap.height)
    val cropped=Bitmap.createBitmap(bitmap,(bitmap.width-side)/2,(bitmap.height-side)/2,side,side)
    val scaled=Bitmap.createScaledBitmap(cropped,512,512,true)
    val out=java.io.ByteArrayOutputStream();var result:ByteArray?=null
    for(quality in listOf(86,78,70,62,54)){out.reset();scaled.compress(Bitmap.CompressFormat.JPEG,quality,out);if(out.size()<=180*1024){result=out.toByteArray();break}}
    scaled.recycle();if(cropped!==bitmap)cropped.recycle();bitmap.recycle()
    result?:throw IllegalArgumentException("Choose a smaller photo")
}
@Composable private fun Hint05(text:String){Text(text,color=aSub,fontSize=11.sp,lineHeight=16.sp)}
private fun profileText05(locale:String,en:String,hi:String)=if(locale=="hi")hi else en
private fun profileStatus05(raw:String,locale:String)=when(raw.lowercase()){
    "active"->profileText05(locale,"Active","सक्रिय")
    "deletion_requested"->profileText05(locale,"Deletion requested","खाता हटाने का अनुरोध")
    "suspended"->profileText05(locale,"Suspended","निलंबित")
    "pending"->profileText05(locale,"Pending","लंबित")
    else->profileText05(locale,"Status unavailable","स्थिति उपलब्ध नहीं")
}

/** Profile: account, entitlement and recent result summaries come from server data. */
@Composable internal fun UI05Profile(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null) {
    val me=s.me
    val name=me.string("name").ifBlank{profileText05(s.locale,"Student","विद्यार्थी")}
    val email=me.string("email")
    val emailVerified=me.string("email_verified_at").isNotBlank()
    val emailStatus=when{emailVerified->profileText05(s.locale,"Verified","सत्यापित")
        email.isNotBlank()->profileText05(s.locale,"Not verified","सत्यापित नहीं")
        me.string("pending_email").isNotBlank()->profileText05(s.locale,"Verification pending","सत्यापन बाकी")
        else->profileText05(s.locale,"Not added","जोड़ा नहीं गया")}
    val entitlement=s.profileEntitlement
    val premium=entitlement?.optBoolean("premium")
    val recent=s.profileRecentResults.firstOrNull()
    var showExamPicker by remember {mutableStateOf(false)}
    Frame05 {
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("profile_header") {
                Card05 {
                    Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(13.dp)) {
                        Avatar05(name,photo=s.avatarBytes)
                        Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(3.dp)){
                            Text(name,color=aInk,fontSize=19.sp,fontWeight=FontWeight.ExtraBold)
                            me.string("phone_e164").ifBlank{me.string("mobile")}.takeIf{it.isNotBlank()}?.let{
                                Text(it,color=aSub,fontSize=12.sp)
                            }
                            me.string("email").takeIf{it.isNotBlank()}?.let{Text(it,color=aSub,fontSize=11.sp)}
                        }
                        IconButton(onClick={go(Page.EDIT_PROFILE)}){Icon(Icons.Default.Edit,profileText05(s.locale,"Edit Profile","प्रोफ़ाइल संपादित करें"),tint=aBlue)}
                    }
                    Divider05()
                    Row(verticalAlignment=Alignment.CenterVertically){
                        Icon(Icons.Default.TrackChanges,null,tint=aBlue)
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f)) {
                            Text(profileText05(s.locale,"Target Exam","लक्ष्य परीक्षा"),fontSize=10.sp,color=aSub)
                            Text(s.examName.ifBlank{profileText05(s.locale,"Exam not selected","परीक्षा नहीं चुनी गई")},fontSize=13.sp,
                                fontWeight=FontWeight.Bold,color=aInk)
                        }
                        Quiet05(profileText05(s.locale,"Change","बदलें"),icon=Icons.Default.SwapHoriz){showExamPicker=!showExamPicker}
                    }
                    if(showExamPicker){
                        Divider05()
                        if(s.exams.isEmpty())Quiet05(profileText05(s.locale,"Load available exams","परीक्षाएँ लोड करें"),icon=Icons.Default.Refresh){vm.refreshExams()}
                        s.exams.forEach{exam ->
                            Cell05(Icons.AutoMirrored.Filled.Assignment,aBlue,
                                exam.localizedName(s.locale).ifBlank{exam.slug},
                                if(exam.slug==s.examSlug)profileText05(s.locale,"Currently selected","अभी चुनी हुई") else profileText05(s.locale,"Select target exam","लक्ष्य परीक्षा चुनें")) {
                                vm.chooseExam(exam);showExamPicker=false
                            }
                        }
                    }
                    Divider05()
                    Title05(profileText05(s.locale,"Personal Information","व्यक्तिगत जानकारी"),Icons.Default.Person)
                    Hint05("${profileText05(s.locale,"Mobile number","मोबाइल नंबर")}: ${me.string("phone_e164").ifBlank{profileText05(s.locale,"Not available","उपलब्ध नहीं")}}")
                    Chip05("${profileText05(s.locale,"Mobile","मोबाइल")}: ${if(me.string("phone_verified_at").isNotBlank())profileText05(s.locale,"Verified","सत्यापित") else profileText05(s.locale,"Not verified","सत्यापित नहीं")}",if(me.string("phone_verified_at").isNotBlank())aGreen else aOrange)
                    Hint05("${profileText05(s.locale,"Email","ईमेल")}: ${email.ifBlank{profileText05(s.locale,"Not added","जोड़ा नहीं गया")}}")
                    Chip05("${profileText05(s.locale,"Email status","ईमेल स्थिति")}: $emailStatus",if(emailVerified)aGreen else aOrange)
                    if(me.string("pending_email").isNotBlank())Hint05("${profileText05(s.locale,"Pending email","सत्यापन बाकी ईमेल")}: ${me.string("pending_email")}")
                    Hint05("${profileText05(s.locale,"Account status","खाता स्थिति")}: ${profileStatus05(me.string("status"),s.locale)}")
                    Hint05("${profileText05(s.locale,"Preferred language","पसंदीदा भाषा")}: ${if(s.locale=="hi")"हिंदी" else "English"}")
                }
            },
            NativeFunctionalSlot("statistics") {
                Card05 {
                    Title05(profileText05(s.locale,"Membership","सदस्यता"),Icons.Default.WorkspacePremium)
                    when(premium){
                        true->{Chip05(profileText05(s.locale,"Premium active","प्रीमियम सक्रिय"),aGreen)
                            val expires=entitlement?.string("expires_at").orEmpty()
                            if(expires.isNotBlank())Hint05("${profileText05(s.locale,"Expires","समाप्ति")}: ${displayDateTime(expires,profileText05(s.locale,"Date unavailable","तारीख उपलब्ध नहीं"))}")}
                        false->Chip05(profileText05(s.locale,"Free plan","मुफ़्त प्लान"),aSub)
                        null->Hint05(profileText05(s.locale,"Membership status unavailable","सदस्यता स्थिति उपलब्ध नहीं"))
                    }
                    Action05(profileText05(s.locale,"Plans & Billing","प्लान और भुगतान"),icon=Icons.Default.ChevronRight){go(Page.PLANS)}
                }
                Card05 {
                    Title05(profileText05(s.locale,"Recent Test Activity","हाल की टेस्ट गतिविधि"),Icons.Default.AssignmentTurnedIn)
                    if(s.profileResultTotal==null)Hint05(profileText05(s.locale,"Test activity unavailable","टेस्ट गतिविधि उपलब्ध नहीं"))
                    else Chip05("${s.profileResultTotal} ${profileText05(s.locale,"results","परिणाम")}",aGreen)
                    if(recent!=null){
                        val latestLabel=if(recent.string("status")=="result_pending_release")profileText05(s.locale,"Result pending release","परिणाम जारी होना बाकी") else recent.localizedName(s.locale).ifBlank{profileText05(s.locale,"Latest result","नवीनतम परिणाम")}
                        Hint05(latestLabel)
                        Hint05(displayDateTime(recent.string("finalized_at"),profileText05(s.locale,"Date unavailable","तारीख उपलब्ध नहीं")))
                    }
                    Quiet05(profileText05(s.locale,"Test History","टेस्ट इतिहास")){go(Page.HISTORY)}
                }
            },
            NativeFunctionalSlot("achievements") {
                Card05 {
                    Title05(profileText05(s.locale,"Account & Activity","खाता और गतिविधि"),Icons.Default.Dashboard)
                    Cell05(Icons.Default.Edit,aBlue,profileText05(s.locale,"Edit Profile","प्रोफ़ाइल संपादित करें"),profileText05(s.locale,"Update your personal details","अपनी व्यक्तिगत जानकारी अपडेट करें")) {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.History,aPurple,profileText05(s.locale,"Test History","टेस्ट इतिहास"),profileText05(s.locale,"Your previous mock and live attempts","आपके पुराने मॉक और लाइव टेस्ट")) {go(Page.HISTORY)}
                    Divider05()
                    Cell05(Icons.Default.TrackChanges,aGreen,profileText05(s.locale,"Weakness Progress","कमज़ोरी की प्रगति"),profileText05(s.locale,"Your weak topics","आपके कमज़ोर विषय")) {go(Page.WEAKNESS)}
                    Divider05()
                    Cell05(Icons.Default.WorkspacePremium,aOrange,profileText05(s.locale,"Plans & Billing","प्लान और भुगतान"),profileText05(s.locale,"Subscriptions and purchases","सदस्यता और खरीदारी")) {go(Page.PLANS)}
                    Divider05()
                    Cell05(Icons.Default.Bookmark,aBlue,profileText05(s.locale,"My Bookmarks","मेरे बुकमार्क"),profileText05(s.locale,"Saved questions","सहेजे गए प्रश्न")) {go(Page.BOOKMARKS)}
                    Divider05()
                    Cell05(Icons.Default.Notifications,aRed,profileText05(s.locale,"Notifications","सूचनाएँ"),profileText05(s.locale,"Reminders and account updates","रिमाइंडर और खाते के अपडेट")) {go(Page.NOTIFICATIONS)}
                    Divider05()
                    Cell05(Icons.Default.Settings,aSub,profileText05(s.locale,"Settings & Help","सेटिंग्स और सहायता"),profileText05(s.locale,"Preferences, privacy and support","पसंद, गोपनीयता और सहायता")) {go(Page.SETTINGS)}
                }
            }
        ))
        Quiet05(profileText05(s.locale,"Refresh Profile","प्रोफ़ाइल रीफ़्रेश करें"),Modifier.fillMaxWidth(),enabled=!s.busy,icon=Icons.Default.Refresh) {
            vm.load(Page.PROFILE)
        }
    }
}

/** Only name and locale are editable with the existing PATCH auth/me endpoint.
 * Other reference-image fields are read-only, never sent as unsupported API fields.
 */
@Composable internal fun UI05EditProfile(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    val context=LocalContext.current
    var selectedPhoto by remember{mutableStateOf<Uri?>(null)}
    var showDeletePhoto by remember{mutableStateOf(false)}
    var photoError by remember{mutableStateOf<String?>(null)}
    val photoPicker=androidx.activity.compose.rememberLauncherForActivityResult(
        androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia()){uri->selectedPhoto=uri}
    LaunchedEffect(selectedPhoto){val uri=selectedPhoto?:return@LaunchedEffect;try{vm.uploadAvatar(compressStudentAvatar(context,uri))}catch(e:Exception){photoError=e.localizedMessage?:profileText05(s.locale,"Photo could not be uploaded.","फ़ोटो अपलोड नहीं हो सकी।")}finally{selectedPhoto=null}}
    var name by remember(s.me.string("name")){mutableStateOf(s.me.string("name"))}
    var locale by remember(s.locale){mutableStateOf(s.locale)}
    var showExamPicker by remember{mutableStateOf(false)}
    Frame05 {
        Card05 {
            Row(verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(12.dp)){
                Avatar05(name.ifBlank{"Student"},Modifier.size(86.dp),s.avatarBytes)
                Column(Modifier.weight(1f)){
                    Text(profileText05(s.locale,"Profile photo","प्रोफ़ाइल फ़ोटो"),color=aInk,fontSize=17.sp,fontWeight=FontWeight.ExtraBold)
                    Hint05(profileText05(s.locale,"Automatically cropped and compressed to 512 × 512 px, under 200 KB.","फ़ोटो अपने आप 512 × 512 px और 200 KB से कम आकार में संकुचित होगी।"))
                    Row(horizontalArrangement=Arrangement.spacedBy(8.dp)){
                        Quiet05(profileText05(s.locale,if(s.avatarBytes==null)"Add photo" else "Change photo",if(s.avatarBytes==null)"फ़ोटो जोड़ें" else "फ़ोटो बदलें"),icon=Icons.Default.AddAPhoto){photoPicker.launch(androidx.activity.result.PickVisualMediaRequest(androidx.activity.result.contract.ActivityResultContracts.PickVisualMedia.ImageOnly))}
                        if(s.avatarBytes!=null)Quiet05(profileText05(s.locale,"Delete photo","फ़ोटो हटाएँ"),icon=Icons.Default.Delete){showDeletePhoto=true}
                    }
                }
            }
        }
        Card05 {
            Title05(L("Personal Information"),Icons.Default.PersonOutline)
            OutlinedTextField(value=name,onValueChange={name=it.take(160)},modifier=Modifier.fillMaxWidth(),
                singleLine=true,label={Text(profileText05(s.locale,"Full name *","पूरा नाम *"))},leadingIcon={Icon(Icons.Default.Person,null)},
                colors=vertexOutlinedFieldColors(),
                supportingText={Text(profileText05(s.locale,"Enter 2 to 160 characters.","2 से 160 अक्षर लिखें।"))})
            val phone=s.me.string("phone_e164").ifBlank{s.me.string("mobile")}
            Cell05(Icons.Default.Phone,aBlue,profileText05(s.locale,"Mobile number","मोबाइल नंबर"),phone.ifBlank{profileText05(s.locale,"Not provided","उपलब्ध नहीं")})
            Divider05()
            Cell05(Icons.Default.Email,aBlue,profileText05(s.locale,"Email address","ईमेल पता"),
                s.me.string("email").ifBlank{profileText05(s.locale,"Not provided","उपलब्ध नहीं")})
            if(s.me.string("pending_email").isNotBlank())Hint05("${profileText05(s.locale,"Pending email","सत्यापन बाकी ईमेल")}: ${s.me.string("pending_email")}")
            Hint05(profileText05(s.locale,"Mobile and email changes require a separate OTP verification flow.","मोबाइल और ईमेल बदलने के लिए अलग OTP सत्यापन प्रक्रिया आवश्यक है।"))
        }
        Card05 {
            Title05(profileText05(s.locale,"Target exam","लक्ष्य परीक्षा"),Icons.Default.TrackChanges)
            Cell05(Icons.Default.TrackChanges,aBlue,profileText05(s.locale,"Selected exam","चुनी हुई परीक्षा"),s.examName.ifBlank{profileText05(s.locale,"No exam selected","परीक्षा नहीं चुनी गई")}) {}
            Quiet05(profileText05(s.locale,if(showExamPicker)"Hide exams" else "Change target exam",if(showExamPicker)"परीक्षाएँ छिपाएँ" else "लक्ष्य परीक्षा बदलें"),icon=Icons.Default.SwapHoriz){showExamPicker=!showExamPicker}
            if(showExamPicker){
                if(s.exams.isEmpty()){
                    Hint05(profileText05(s.locale,"No published exams are available yet.","अभी कोई प्रकाशित परीक्षा उपलब्ध नहीं है।"))
                    Quiet05(profileText05(s.locale,"Refresh exams","परीक्षाएँ रीफ़्रेश करें"),icon=Icons.Default.Refresh){vm.refreshExams()}
                }
                s.exams.forEach{exam->Cell05(Icons.AutoMirrored.Filled.Assignment,aBlue,exam.localizedName(s.locale).ifBlank{exam.slug},
                    if(exam.slug==s.examSlug)profileText05(s.locale,"Currently selected","अभी चुनी हुई") else profileText05(s.locale,"Select target exam","लक्ष्य परीक्षा चुनें")){
                    if(exam.slug!=s.examSlug)vm.chooseExam(exam)
                    showExamPicker=false
                }}
            }
            Divider05()
            Cell05(Icons.Default.Place,aPurple,profileText05(s.locale,"Address","पता"),if(s.addressComplete)profileText05(s.locale,"Changes require admin approval","बदलाव के लिए एडमिन की मंज़ूरी आवश्यक है") else profileText05(s.locale,"Optional · add your address","वैकल्पिक · अपना पता जोड़ें")) {
                go(Page.ADDRESS_CHANGE)
            }
        }
        Card05 {
            Title05(L("Preferred Language"),Icons.Default.Language)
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
            Title05(profileText05(s.locale,"Account security","खाता सुरक्षा"),Icons.Default.VerifiedUser)
            Hint05(profileText05(s.locale,"• Mobile or email changes require separate OTP verification.","• मोबाइल या ईमेल बदलने पर अलग OTP सत्यापन आवश्यक होगा।"))
            Hint05(profileText05(s.locale,"• Your previous results and progress remain unchanged.","• आपके पुराने परिणाम और प्रगति सुरक्षित रहेंगे।"))
            Hint05(profileText05(s.locale,"• Save Changes updates your name and preferred language. Exam preference saves separately.","• बदलाव सहेजें से नाम और भाषा अपडेट होंगे। परीक्षा प्राथमिकता अलग से सहेजी जाएगी।"))
        }
        Action05(profileText05(s.locale,"Save changes","बदलाव सहेजें"),Modifier.fillMaxWidth(),
            enabled=!s.busy && name.trim().length>=2,icon=Icons.Default.Save){
            vm.editProfile(name.trim(),locale)
        }
    }
    if(showDeletePhoto)AlertDialog(onDismissRequest={showDeletePhoto=false},title={Text(profileText05(s.locale,"Remove profile photo?","प्रोफ़ाइल फ़ोटो हटाएँ?"))},text={Text(profileText05(s.locale,"Your initials will be shown again.","इसके बाद आपके नाम के शुरुआती अक्षर दिखेंगे।"))},confirmButton={TextButton(onClick={showDeletePhoto=false;vm.deleteAvatar()}){Text(profileText05(s.locale,"Remove","हटाएँ"))}},dismissButton={TextButton(onClick={showDeletePhoto=false}){Text(profileText05(s.locale,"Cancel","रद्द करें"))}})
    if(photoError!=null)AlertDialog(onDismissRequest={photoError=null},title={Text(profileText05(s.locale,"Photo not updated","फ़ोटो अपडेट नहीं हुई"))},text={Text(photoError.orEmpty())},confirmButton={TextButton(onClick={photoError=null}){Text(profileText05(s.locale,"OK","ठीक है"))}})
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
                            icon=Icons.AutoMirrored.Filled.OpenInNew){vm.openBookmark(item){go(it)}}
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
            if(notifications.isEmpty()){
                Hint05(if(s.locale=="hi")"अभी कोई सूचना नहीं है। नई सूचनाएँ उपलब्ध होने पर यहाँ दिखेंगी।"
                    else "No notifications yet. New updates will appear here when available.")
                Quiet05(L("Refresh"),Modifier.align(Alignment.End),enabled=!s.busy,
                    icon=Icons.Default.Refresh){vm.load(Page.NOTIFICATIONS)}
            }else{
                Row(horizontalArrangement=Arrangement.spacedBy(7.dp),verticalAlignment=Alignment.CenterVertically){
                    Chip05("${unreadCount} unread",aBlue)
                    Spacer(Modifier.weight(1f))
                    Quiet05(L("Refresh"),icon=Icons.Default.Refresh,enabled=!s.busy){vm.load(Page.NOTIFICATIONS)}
                }
            }
        }
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("categories") {
                if(notifications.isNotEmpty())Row(Modifier.horizontalScroll(rememberScrollState()),
                    horizontalArrangement=Arrangement.spacedBy(7.dp)){
                    (listOf("all","unread")+categories).distinct().forEach{type->
                        FilterChip(selected=category==type,onClick={category=type},
                            label={Text(when(type){"all"->"सभी (All)";"unread"->"Unread";else->type.replaceFirstChar{it.uppercase()}},
                                fontSize=11.sp)})
                    }
                }
            },
            NativeFunctionalSlot("empty_state") {
                if(notifications.isNotEmpty()&&filtered.isEmpty())Card05 {
                    Title05(L("No notifications"),Icons.Default.NotificationsNone)
                    Hint05("इस Filter के लिए कोई सूचना नहीं मिली।")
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
                        if(unread)Quiet05(L("Mark as Read"),Modifier.fillMaxWidth(),enabled=!s.busy,
                            icon=Icons.Default.MarkEmailRead){vm.markNotification(n.long("id"))}
                    }
                }
            }
        ))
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
                    Title05("दिखावट और भाषा",Icons.Default.Palette,L("Appearance & Language"))
                    Hint05(L("App Theme"))
                    Row(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                        listOf("system" to L("System"),"light" to L("Light"),"dark" to L("Dark")).forEach{(id,label)->
                            FilterChip(selected=s.themeMode==id,onClick={vm.setTheme(id)},
                                modifier=Modifier.weight(1f),label={Text(label,fontSize=11.sp)})
                        }
                    }
                    Divider05()
                    Cell05(Icons.Default.Language,aBlue,L("Preferred Language"),
                        if(s.locale=="hi")"हिंदी" else "English") {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.Person,aPurple,L("Edit Profile"),"Name and account settings") {go(Page.EDIT_PROFILE)}
                    Divider05()
                    Cell05(Icons.Default.Notifications,aOrange,L("Notifications"),"Your messages") {go(Page.NOTIFICATIONS)}
                }
                Card05 {
                    Title05(L("Active Sessions"),Icons.Default.Devices)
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
                    Title05("सहायता और समर्थन",Icons.Default.SupportAgent,L("Help & Support"))
                    OutlinedTextField(value=subject,onValueChange={subject=it.take(120)},
                        modifier=Modifier.fillMaxWidth(),label={Text("Support ticket subject")},singleLine=true,
                        colors=vertexOutlinedFieldColors())
                    OutlinedTextField(value=detail,onValueChange={detail=it.take(2000)},
                        modifier=Modifier.fillMaxWidth(),label={Text("Describe the issue")},minLines=3,
                        colors=vertexOutlinedFieldColors())
                    Action05("Submit Support Ticket",enabled=!s.busy && subject.trim().length>=4 && detail.trim().length>=10,
                        icon=Icons.AutoMirrored.Filled.Send){vm.support(subject.trim(),detail.trim())}
                    Quiet05("My Support Tickets",enabled=!s.busy,icon=Icons.Default.Refresh){vm.loadSupport()}
                    s.supportTickets.take(10).forEach{ticket->
                        if(ticket.has("subject"))Hint05("#${ticket.long("id")}  ${ticket.string("subject")} · ${supportStatusLabel(ticket.string("status"),s.locale)}")
                    }
                }
            },
            NativeFunctionalSlot("about") {
                Card05 {
                    Title05("सुरक्षा और गोपनीयता",Icons.Default.Security,L("Security & Privacy"))
                    Cell05(Icons.Default.Lock,aGreen,"Account Data",if(s.locale=="hi")"आपके account की सुरक्षा सुरक्षित रखी गई है।" else "Your account data is securely protected.")
                    Divider05()
                    Cell05(Icons.Default.DeleteForever,aRed,L("Delete Account"),"Requires password reauthentication") {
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
            Quiet05(L("Sign Out"),Modifier.fillMaxWidth(),enabled=!s.busy,
                icon=Icons.AutoMirrored.Filled.Logout){signOutConfirm=true}
        }
    }
    if(signOutConfirm)AlertDialog(onDismissRequest={signOutConfirm=false},
        title={Text(L("Sign Out?"))},text={Text("आपको दोबारा Login करना होगा।")},
        confirmButton={TextButton(onClick={signOutConfirm=false;vm.logout{go(Page.LOGIN)}}){Text(L("Sign Out"))}},
        dismissButton={TextButton(onClick={signOutConfirm=false}){Text(L("Cancel"))}})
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
                    }
                    price?.let{Chip05(it,aGreen)}
                }
                if(intro!=null)Hint05("Introductory price: $intro · regular price: $price")
                if(price==null)Hint05("Price is available only when Google Play returns an eligible offer.")
                Action05(L(UiTextKey.BILLING_UNLOCK_PREMIUM),enabled=!state.submitting && activity!=null && price!=null,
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
            Title05("Payment & Subscription",Icons.AutoMirrored.Filled.ReceiptLong)
            Quiet05("Restore Google Play Purchases",Modifier.fillMaxWidth(),enabled=!state.submitting,
                icon=Icons.Default.Restore){vm.restore()}
            Quiet05("Manage Subscription in Google Play",Modifier.fillMaxWidth(),icon=Icons.AutoMirrored.Filled.OpenInNew){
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
    }
}
