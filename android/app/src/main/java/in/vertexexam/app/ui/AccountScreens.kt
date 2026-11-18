package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.designsystem.*
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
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

@Composable internal fun ProfileScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val me=s.me
    ScrollPage {
        Hero("Student Profile","Personal details और परीक्षा प्राथमिकता",R.drawable.feature_analytics)
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("profile_header") {
                Panel("") {
                    Icon(Icons.Default.AccountCircle,null,Modifier.size(68.dp),tint=brightBlue)
                    Text(me.string("name"),color=textInk,fontWeight=FontWeight.Bold,style=MaterialTheme.typography.titleLarge)
                    Text(me.string("phone_e164"),color=inkMuted)
                    Text(me.string("email").ifBlank{"Email not verified/added"},color=inkMuted)
                    Badge(s.examName.ifBlank{"No exam selected"},green)
                    Primary("Edit Profile"){go(Page.EDIT_PROFILE)}
                    Outline("Change Address · Admin Approval"){go(Page.ADDRESS_CHANGE)}
                    Outline("Plans & Billing"){go(Page.PLANS)}
                    Outline("My Bookmarks"){go(Page.BOOKMARKS)}
                }
            },
            NativeFunctionalSlot("statistics") {
                ExamPicker(s,vm)
            },
            NativeFunctionalSlot("achievements") {
                Outline("Notifications"){go(Page.NOTIFICATIONS)}
                Outline("Account Settings"){go(Page.SETTINGS)}
            }
        ))
    }
}
@Composable internal fun EditProfileScreen(s:NativeUiState,vm:NativeViewModel){
    var name by remember(s.me.string("name")){mutableStateOf(s.me.string("name"))}
    var locale by remember(s.locale){mutableStateOf(s.locale)}
    ScrollPage {
        Hero("Edit Profile","खाता जानकारी सुरक्षित रूप से अपडेट करें")
        Panel("Personal Information") {
            SecureInput(name,{name=it},"Full name")
            Row(verticalAlignment=Alignment.CenterVertically){
                RadioButton(locale=="hi",{locale="hi"});Text("हिन्दी")
                Spacer(Modifier.width(12.dp));RadioButton(locale=="en",{locale="en"});Text("English")
            }
            Text("Mobile number और email verification के लिए अलग secure flow आवश्यक है।",color=inkMuted)
            Primary("Save Changes",!s.busy && name.length>=2){vm.editProfile(name,locale)}
        }
    }
}
@Composable internal fun NotificationsScreen(s:NativeUiState,vm:NativeViewModel,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    val rows=s.payload.list()
    var selected by remember {mutableStateOf("all")}
    val categories=rows.map{it.string("category")}.filter{it.isNotBlank()}.distinct().take(8)
    val shown=if(selected=="all")rows else rows.filter{it.string("category")==selected}
    ScrollPage {
        Hero("Notifications","Account, tests और support updates")
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("categories") {
                if(categories.isNotEmpty()) Row(Modifier.horizontalScroll(rememberScrollState()),
                    horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                    (listOf("all")+categories).forEach{type ->
                        FilterChip(selected=selected==type,onClick={selected=type},
                            label={Text(type.replaceFirstChar{it.uppercase()})})
                    }
                }
            },
            NativeFunctionalSlot("empty_state") {
                if(shown.isEmpty())EmptyState("नई notifications उपलब्ध नहीं हैं",{vm.load(Page.NOTIFICATIONS)})
            },
            NativeFunctionalSlot("notification_cards") {
                shown.forEach {n ->
                    Panel(n.string("title")) {
                        Text(n.string("message"),color=textInk)
                        Text(displayDateTime(n.string("created_at")),color=inkMuted,style=MaterialTheme.typography.labelSmall)
                        if(n.isNull("read_at") || n.string("read_at").isBlank()) {
                            Badge("Unread",orange)
                            Outline("Mark as Read",!s.busy){vm.markNotification(n.long("id"))}
                        }
                    }
                }
            }
        ))
    }
}
@Composable internal fun SettingsScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:`in`.vertexexam.core.sdui.ScreenPresentation?=null){
    var subject by remember{mutableStateOf("")}
    var detail by remember{mutableStateOf("")}
    var deletionPassword by remember{mutableStateOf("")}
    var confirmDeletion by remember{mutableStateOf(false)}
    var deleteExpanded by remember{mutableStateOf(false)}
    ScrollPage {
        Hero("Settings & Help","खाते की सुरक्षा, support और preferences")
        NativeFunctionalSections(presentation,s,listOf(
            NativeFunctionalSlot("preferences") {
                Panel("Account") {
                            Outline("Edit Profile & Language"){go(Page.EDIT_PROFILE)}
                            Outline("View Active Sessions"){vm.loadSessions()}
                            s.accountSessions.filter{it.has("device_name")}.forEach{session ->
                                val id=session.long("id")
                                Row(verticalAlignment=Alignment.CenterVertically){
                                    Text(session.string("device_name"),Modifier.weight(1f),color=textInk)
                                    if(session.optBoolean("current"))Badge("Current",green)
                                    else TextButton(onClick={vm.revokeSession(id)},enabled=!s.busy){Text("Revoke")}
                                }
                            }
                            Outline("Notifications"){go(Page.NOTIFICATIONS)}
                            Text("Appearance",color=textInk,fontWeight=FontWeight.SemiBold)
                            Row(horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                                listOf("system" to "System","light" to "Light","dark" to "Dark").forEach{(key,label)->
                                    FilterChip(selected=s.themeMode==key,onClick={vm.setTheme(key)},label={Text(label)})
                                }
                            }
                            Outline("Sign Out",!s.busy){vm.logout{go(Page.LOGIN)}}
                        }
            },
            NativeFunctionalSlot("help") {
                Panel("Help & Support") {
                            SecureInput(subject,{subject=it},"Ticket subject")
                            OutlinedTextField(value=detail,onValueChange={detail=it},label={Text("Describe the issue")},
                                minLines=3,modifier=Modifier.fillMaxWidth(),colors=vertexOutlinedFieldColors())
                            Primary("Submit Support Ticket",!s.busy && subject.length>=4 && detail.length>=10){
                                vm.support(subject,detail)
                            }
                            Outline("My Support Tickets"){vm.loadSupport()}
                            val rows=s.supportTickets
                            rows.take(10).forEach{r->
                                if(r.has("subject"))Text("#${r.long("id")} ${r.string("subject")}: ${supportStatusLabel(r.string("status"),s.locale)}",color=inkMuted)
                            }
                        }
            },
            NativeFunctionalSlot("about") {
                Panel("Privacy & Security") {
                            Text("Account deletion requires password reauthentication. This action cannot be undone in the app.",color=inkMuted)
                            Outline(if(deleteExpanded)"Hide Deletion Request" else "Request Account Deletion"){deleteExpanded=!deleteExpanded}
                            if(deleteExpanded){
                                SecureInput(deletionPassword,{deletionPassword=it},"Current password",hidden=true)
                                Row(verticalAlignment=Alignment.CenterVertically){Checkbox(confirmDeletion,{confirmDeletion=it});Text("I confirm account deletion request")}
                                Primary("Submit Deletion Request",!s.busy && deletionPassword.isNotBlank() && confirmDeletion){
                                    vm.deletionRequest(deletionPassword,confirmDeletion){go(Page.WELCOME)}
                                }
                            }
                        }
            }
        ))
    }
}
