package `in`.vertexexam.app.ui

import androidx.compose.foundation.layout.*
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
fun AddressCompletionScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,change:Boolean=false) {
    var area by remember { mutableStateOf("haryana_village") }
    var district by remember { mutableLongStateOf(0L) }
    var block by remember { mutableLongStateOf(0L) }
    var group by remember { mutableLongStateOf(0L) }
    var city by remember { mutableStateOf("") }
    var sector by remember { mutableStateOf("") }
    var otherState by remember { mutableStateOf("") }
    var otherDistrict by remember { mutableStateOf("") }
    var reason by remember { mutableStateOf("") }
    LaunchedEffect(change) {
        vm.loadAddressDistricts()
        if(change) vm.loadStudentAddress()
    }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(20.dp),verticalArrangement=Arrangement.spacedBy(14.dp)) {
        PageTitle(if(change) "Address Change Request" else "पूरा पता दर्ज करें",
            if(change) "नया पता केवल Admin approval के बाद लागू होगा।" else "Registration या Login के बाद Address पूरा किए बिना App सुविधाएँ उपलब्ध नहीं होंगी।")
        if(change) {
            Panel("Current Address · unchanged until approved") {
                val saved=s.savedAddress
                if(saved.length()==0) Text("Loading current address…",color=inkMuted)
                else {
                    Text(when(saved.optString("area")) {
                        "haryana_village" -> "Haryana · Village / Panchayat group"
                        "haryana_urban" -> "Haryana · ${saved.optString("city")}"
                        else -> "${saved.optString("other_state")} · ${saved.optString("other_district")}" },color=textInk)
                    Text("Verified address remains in use while your request is reviewed.",color=inkMuted)
                }
                if(s.addressChangePending) Badge("पहले से Address Change Request Pending है",orange)
            }
        }
        Panel("आपका क्षेत्र") {
            listOf("haryana_village" to "Haryana — गाँव",
                   "haryana_urban" to "Haryana — City / Town / Sector",
                   "other" to "Other State").forEach { (value,label) ->
                Row(Modifier.fillMaxWidth(),verticalAlignment=androidx.compose.ui.Alignment.CenterVertically){
                    RadioButton(selected=area==value,onClick={area=value;district=0L;block=0L;group=0L})
                    Text(label,color=textInk)
                }
            }
        }
        Panel("Location Details") {
            if(area!="other") {
                SearchableAddressSelect("District *",s.addressDistricts,district){district=it;block=0L;group=0L;if(it>0)vm.loadAddressBlocks(it)}
            }
            if(area=="haryana_village") {
                SearchableAddressSelect("Block *",s.addressBlocks,block){block=it;group=0L;if(it>0)vm.loadAddressVillages(it)}
                SearchableAddressSelect("Village / Panchayat Group *",s.addressVillages,group){group=it}
            } else if(area=="haryana_urban") {
                OutlinedTextField(value=city,onValueChange={city=it.take(160)},label={Text("City / Town *")},modifier=Modifier.fillMaxWidth())
                OutlinedTextField(value=sector,onValueChange={sector=it.take(160)},label={Text("Sector / Colony / Ward")},modifier=Modifier.fillMaxWidth())
            } else {
                OutlinedTextField(value=otherState,onValueChange={otherState=it.take(120)},label={Text("State *")},modifier=Modifier.fillMaxWidth())
                OutlinedTextField(value=otherDistrict,onValueChange={otherDistrict=it.take(120)},label={Text("District *")},modifier=Modifier.fillMaxWidth())
            }
        }
        if(change) {
            OutlinedTextField(value=reason,onValueChange={reason=it.take(500)},label={Text("Address बदलने का कारण *")},
                supportingText={Text("कम से कम 5 अक्षर; Admin approval required")},minLines=3,modifier=Modifier.fillMaxWidth())
        }
        Text("गाँव चुनना अपने-आप GSM Premium का प्रमाण नहीं है। Verified village coverage और Admin policy लागू होगी.",style=MaterialTheme.typography.bodySmall,color=inkMuted)
        if(change) {
            Primary("Request Admin Approval",!s.busy && !s.addressChangePending && reason.trim().length>=5) {
                vm.requestStudentAddressChange(area,district,block,group,city,sector,otherState,otherDistrict,reason){go(Page.PROFILE)}
            }
            Outline("Back to Profile"){go(Page.PROFILE)}
        } else {
            Primary("Save Address & Continue",!s.busy){vm.saveStudentAddress(area,district,block,group,city,sector,otherState,otherDistrict){go(Page.HOME)}}
            Outline("Logout",!s.busy){vm.logout{go(Page.LOGIN)}}
        }
    }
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
            singleLine=true,modifier=Modifier.fillMaxWidth())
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
