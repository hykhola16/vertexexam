package `in`.vertexexam.app.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.ui.graphics.Color
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowDropDown
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import org.json.JSONObject

/** GSM supporter registration/checkout stays web-only; only student address is native. */
@Composable
fun AddressCompletionScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,change:Boolean=false,profileMode:Boolean=false) {
    var area by remember { mutableStateOf("haryana_village") }
    var district by remember { mutableLongStateOf(0L) }
    var block by remember { mutableLongStateOf(0L) }
    var group by remember { mutableLongStateOf(0L) }
    var city by remember { mutableStateOf("") }
    var sector by remember { mutableStateOf("") }
    var otherState by remember { mutableStateOf("") }
    var otherDistrict by remember { mutableStateOf("") }
    var reason by remember { mutableStateOf("") }
    val locationValid=isStudentAddressValid(area,district,block,group,city,otherState,otherDistrict)
    BackHandler(enabled=!change&&!profileMode) {}
    LaunchedEffect(change) {
        vm.loadAddressDistricts()
        if(change) vm.loadStudentAddress()
    }
    UI01Scaffold {
        UI01BrandHeader(onBack=if(change) ({go(Page.PROFILE)}) else null)
        Row(Modifier.fillMaxWidth(),verticalAlignment=androidx.compose.ui.Alignment.CenterVertically) {
            Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                Text(if(change)"Change Your" else "Complete Your",color=ui01Navy,
                    fontWeight=androidx.compose.ui.text.font.FontWeight.ExtraBold,
                    style=MaterialTheme.typography.headlineMedium)
                Text(L("Address"),color=ui01Blue,fontWeight=androidx.compose.ui.text.font.FontWeight.ExtraBold,
                    style=MaterialTheme.typography.headlineMedium)
                Text(if(change) "Changes become active only after Admin approval."
                    else "One last step to personalize your exam preparation.",
                    color=ui01Muted,style=MaterialTheme.typography.bodySmall)
            }
            Icon(Icons.Default.LocationOn,null,Modifier.size(74.dp),tint=ui01Blue)
        }
        if(!change&&!profileMode) UI01Progress(listOf("Register","Verify OTP",L("Address")),2)
        else UI01Progress(listOf("Current Address","Request Change","Admin Review"),1)
        if(change) {
            UI01Card {
                Text("Your Current Verified Address",color=ui01Navy,
                    fontWeight=androidx.compose.ui.text.font.FontWeight.Bold,
                    style=MaterialTheme.typography.titleMedium)
                val saved=s.savedAddress
                if(saved.length()==0)Text("Loading current address…",color=ui01Muted)
                else Text(when(saved.optString("area")) {
                    "haryana_village" -> "Haryana · Village / Panchayat group"
                    "haryana_urban" -> "Haryana · ${saved.optString("city")}" 
                    else -> "${saved.optString("other_state")} · ${saved.optString("other_district")}" },color=ui01Navy)
                if(s.addressChangePending) {
                    Text("An address change request is already awaiting approval.",color=Color(0xFFAE6000))
                } else Text("Your verified address remains active until the request is approved.",color=ui01Muted)
            }
        }
        UI01Card {
            Text("Choose Your Area",color=ui01Navy,fontWeight=androidx.compose.ui.text.font.FontWeight.Bold,
                style=MaterialTheme.typography.titleMedium)
            listOf("haryana_village" to "Haryana · Village",
                "haryana_urban" to "Haryana · City / Town",
                "other" to "Other State").forEach { (value,label) ->
                Row(Modifier.fillMaxWidth()
                    .border(1.dp,if(area==value)ui01Blue else ui01Border,androidx.compose.foundation.shape.RoundedCornerShape(12.dp))
                    .clickable {area=value;district=0L;block=0L;group=0L}
                    .padding(horizontal=8.dp,vertical=3.dp),
                    verticalAlignment=androidx.compose.ui.Alignment.CenterVertically) {
                    RadioButton(selected=area==value,onClick={area=value;district=0L;block=0L;group=0L})
                    Text(label,color=ui01Navy)
                }
            }
        }
        UI01Card {
            Text("Location Details",color=ui01Navy,
                fontWeight=androidx.compose.ui.text.font.FontWeight.Bold,
                style=MaterialTheme.typography.titleMedium)
            if(area!="other") {
                SearchableAddressSelect("District *",s.addressDistricts,district){district=it;block=0L;group=0L;if(it>0)vm.loadAddressBlocks(it)}
            }
            if(area=="haryana_village") {
                SearchableAddressSelect("Block *",s.addressBlocks,block){block=it;group=0L;if(it>0)vm.loadAddressVillages(it)}
                SearchableAddressSelect("Village / Panchayat Group *",s.addressVillages,group){group=it}
            } else if(area=="haryana_urban") {
                OutlinedTextField(value=city,onValueChange={city=it.take(160)},label={Text("City / Town *")},
                    shape=androidx.compose.foundation.shape.RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
                OutlinedTextField(value=sector,onValueChange={sector=it.take(160)},label={Text("Sector / Colony / Ward")},
                    shape=androidx.compose.foundation.shape.RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
            } else {
                OutlinedTextField(value=otherState,onValueChange={otherState=it.take(120)},label={Text("State *")},
                    shape=androidx.compose.foundation.shape.RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
                OutlinedTextField(value=otherDistrict,onValueChange={otherDistrict=it.take(120)},label={Text("District *")},
                    shape=androidx.compose.foundation.shape.RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
            }
            if(change) {
                OutlinedTextField(value=reason,onValueChange={reason=it.take(500)},label={Text("Address बदलने का कारण *")},
                    supportingText={Text("कम से कम 5 अक्षर; Admin approval required")},minLines=3,
                    shape=androidx.compose.foundation.shape.RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
                    colors=vertexOutlinedFieldColors())
            }
        }
        UI01SecurityNote("Address Verification",
            "गाँव चुनना GSM Premium का प्रमाण नहीं है। Verified coverage और Admin policy लागू होगी।")
        if(change) {
            UI01Action("Request Admin Approval",!s.busy && locationValid && !s.addressChangePending && reason.trim().length>=5) {
                vm.requestStudentAddressChange(area,district,block,group,city,sector,otherState,otherDistrict,reason){go(if(profileMode)Page.EDIT_PROFILE else Page.PROFILE)}
            }
            UI01OutlineAction(if(profileMode)"Back to Edit Profile" else "Back to Profile"){go(if(profileMode)Page.EDIT_PROFILE else Page.PROFILE)}
        } else {
            UI01Action(if(profileMode)"Save Address" else "Save Address & Continue",!s.busy && locationValid){
                vm.saveStudentAddress(area,district,block,group,city,sector,otherState,otherDistrict){go(if(profileMode)Page.EDIT_PROFILE else Page.HOME)}
            }
            UI01OutlineAction(if(profileMode)"Back to Edit Profile" else "Logout",!s.busy){if(profileMode)go(Page.EDIT_PROFILE) else vm.logout{go(Page.LOGIN)}}
        }
        UI01Footer("Your verified address keeps exam recommendations relevant")
    }
}

internal fun isStudentAddressValid(area:String,district:Long,block:Long,group:Long,city:String,
                                   otherState:String,otherDistrict:String):Boolean = when(area) {
    "haryana_village" -> district>0L && block>0L && group>0L
    "haryana_urban" -> district>0L && city.isNotBlank()
    "other" -> otherState.isNotBlank() && otherDistrict.isNotBlank()
    else -> false
}

/** Searchable, cascading dropdown. ID, not text, is submitted to the existing verified API. */
@Composable
internal fun SearchableAddressSelect(title:String,items:List<JSONObject>,selected:Long,onSelect:(Long)->Unit) {
    var expanded by remember { mutableStateOf(false) }
    var query by remember(items) { mutableStateOf("") }
    var editing by remember(items) { mutableStateOf(false) }
    val selectedName=items.firstOrNull{it.optLong("id")==selected}?.optString("name").orEmpty()
    LaunchedEffect(selectedName) { if(selected>0L) {query=selectedName;editing=false} else if(!editing) query="" }
    val matches=remember(items,query) { items.filter { it.optString("name").contains(query.trim(),ignoreCase=true) }.take(100) }
    Box(Modifier.fillMaxWidth()) {
        OutlinedTextField(value=query,onValueChange={newText->
                query=newText.take(120)
                editing=true
                if(selected>0L && query!=selectedName)onSelect(0L)
                expanded=true
            },
            enabled=items.isNotEmpty(),
            leadingIcon={Icon(Icons.Default.Search,null)},
            trailingIcon={IconButton(onClick={expanded=!expanded},enabled=items.isNotEmpty()) {Icon(Icons.Default.ArrowDropDown,"Show options")}},
            label={Text(title)},placeholder={Text(if(items.isEmpty())"पहले पिछला विकल्प चुनें" else "नाम टाइप कर खोजें")},
             singleLine=true,modifier=Modifier.fillMaxWidth(),colors=vertexOutlinedFieldColors())
        DropdownMenu(expanded=expanded && items.isNotEmpty(),onDismissRequest={expanded=false},
            modifier=Modifier.heightIn(max=300.dp)) {
            if(matches.isEmpty())DropdownMenuItem(text={Text("कोई मिलान नहीं · दूसरा नाम खोजें")},enabled=false,onClick={})
            else matches.forEach {row->
                DropdownMenuItem(text={Text(row.optString("name"))},onClick={
                    query=row.optString("name");editing=false;expanded=false;onSelect(row.optLong("id"))
                })
            }
        }
    }
}
