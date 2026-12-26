package `in`.vertexexam.app

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import android.os.Bundle
import android.content.Intent
import android.net.Uri
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.viewModels
import androidx.activity.result.contract.ActivityResultContracts
import `in`.vertexexam.app.ui.NativeApp
import `in`.vertexexam.app.ui.NativeViewModel
import `in`.vertexexam.core.designsystem.VertexTheme
import dagger.hilt.android.AndroidEntryPoint
import androidx.compose.runtime.collectAsState
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import androidx.core.view.WindowCompat
import androidx.compose.ui.window.Dialog
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Download
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.lifecycle.lifecycleScope
import `in`.vertexexam.app.data.ApiClient
import `in`.vertexexam.app.data.dataObj
import com.google.android.play.core.appupdate.AppUpdateInfo
import com.google.android.play.core.appupdate.AppUpdateManager
import com.google.android.play.core.appupdate.AppUpdateManagerFactory
import com.google.android.play.core.appupdate.AppUpdateOptions
import com.google.android.play.core.install.model.AppUpdateType
import com.google.android.play.core.install.model.UpdateAvailability
import javax.inject.Inject
import kotlinx.coroutines.Job
import kotlinx.coroutines.launch
import kotlinx.coroutines.withTimeoutOrNull

@AndroidEntryPoint
class MainActivity:ComponentActivity() {
    private val viewModel:NativeViewModel by viewModels()
    @Inject lateinit var api:ApiClient
    private val updateManager:AppUpdateManager by lazy {AppUpdateManagerFactory.create(this)}
    private var updateGate by mutableStateOf(UpdateGateState())
    private var updateCheck:Job?=null
    private var updateFlowStarted=false
    private var dismissedUntilBackground=false
    private var firstUpdateCheck=true
    private var pendingUpdateInfo:AppUpdateInfo?=null
    private val updateLauncher=registerForActivityResult(ActivityResultContracts.StartIntentSenderForResult()){result->
        updateFlowStarted=false
        if(result.resultCode!=RESULT_OK){
            updateGate=updateGate.copy(checking=false,required=true,popupVisible=true)
        }else checkMandatoryUpdate()
    }
    override fun onCreate(savedInstanceState:Bundle?) {
        super.onCreate(savedInstanceState)
        setContent {
            val ui by viewModel.ui.collectAsState()
            val pushUserId=if(ui.signedIn)ui.me.optLong("id",0L).takeIf{it>0L}?.toString() else null
            SideEffect { (application as VertexApplication).bindPushUser(pushUserId) }
            val dark=when(ui.themeMode){"dark"->true;"light"->false;else->isSystemInDarkTheme()}
            val homeStatusBar=ui.currentPage==`in`.vertexexam.app.ui.Page.HOME
            SideEffect {
                `in`.vertexexam.app.ui.UiLocale.code=ui.locale
                // Android 15+ enforces edge-to-edge for targetSdk 35+. Keep the status bar
                // transparent over a white decor surface and use dark, readable system icons.
                window.statusBarColor=if(homeStatusBar)android.graphics.Color.TRANSPARENT else
                    android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                window.decorView.setBackgroundColor(if(homeStatusBar)android.graphics.Color.WHITE else
                    android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC"))
                if(android.os.Build.VERSION.SDK_INT>=29)window.isStatusBarContrastEnforced=!homeStatusBar
                window.navigationBarColor=android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                val controller=WindowCompat.getInsetsController(window,window.decorView)
                controller.isAppearanceLightStatusBars=homeStatusBar||!dark
                controller.isAppearanceLightNavigationBars=!dark
            }
            VertexTheme(darkTheme=dark) {
                if(updateGate.checking)UpdateCheckingScreen(ui.locale)
                else {
                    if(ui.sessionChecking) SessionGate(ui.locale,ui.busy,viewModel::restoreSession)
                    else NativeApp(viewModel)
                    if(updateGate.required&&updateGate.popupVisible)UpdateRequiredDialog(
                        ui.locale,BuildConfig.VERSION_NAME,updateGate.requiredVersionName,
                        updateGate.requiredVersionCode,updateGate.storeOnly,
                        onClose={dismissUpdateForThisForeground()},onUpdate={startRequiredUpdate()})
                }
            }
        }
    }
    override fun onResume(){
        super.onResume()
        (application as VertexApplication).initializePush()
        if(updateFlowStarted)return
        resumeInterruptedImmediateUpdate()
        checkMandatoryUpdate()
    }
    override fun onStop(){super.onStop();dismissedUntilBackground=false}

    private fun dismissUpdateForThisForeground(){
        dismissedUntilBackground=true
        updateGate=updateGate.copy(popupVisible=false)
    }
    private fun checkMandatoryUpdate(){
        if(isFinishing||isDestroyed||updateFlowStarted||dismissedUntilBackground||updateCheck?.isActive==true)return
        if(firstUpdateCheck)updateGate=updateGate.copy(checking=true)
        updateCheck=lifecycleScope.launch {
            val prefs=getSharedPreferences("app_update_policy",MODE_PRIVATE)
            var minimumCode=prefs.getInt("minimum_android_version_code",0)
            var minimumName=prefs.getString("minimum_android_version_name","").orEmpty()
            var storeUrl=prefs.getString("play_store_url",DEFAULT_PLAY_URL)?:DEFAULT_PLAY_URL
            val remote=withTimeoutOrNull(7_000){runCatching{
                api.get("system/version?app_version_code=${BuildConfig.VERSION_CODE}").dataObj()
            }.getOrNull()}
            if(remote!=null){
                minimumCode=remote.optInt("minimum_android_version_code",0).coerceAtLeast(0)
                minimumName=remote.optString("minimum_android_version_name","")
                storeUrl=remote.optString("play_store_url",DEFAULT_PLAY_URL).ifBlank{DEFAULT_PLAY_URL}
                prefs.edit().putInt("minimum_android_version_code",minimumCode)
                    .putString("minimum_android_version_name",minimumName).putString("play_store_url",storeUrl).apply()
            }
            val required=minimumCode>BuildConfig.VERSION_CODE
            if(!required){firstUpdateCheck=false;updateGate=UpdateGateState(checking=false);return@launch}
            updateManager.appUpdateInfo.addOnCompleteListener {task->
                if(isFinishing||isDestroyed)return@addOnCompleteListener
                val info=if(task.isSuccessful)task.result else null
                pendingUpdateInfo=info
                val available=info!=null&&info.updateAvailability()==UpdateAvailability.UPDATE_AVAILABLE&&
                    info.availableVersionCode()>=minimumCode&&info.isUpdateTypeAllowed(AppUpdateType.IMMEDIATE)
                firstUpdateCheck=false
                updateGate=UpdateGateState(checking=false,required=true,popupVisible=true,
                    requiredVersionCode=minimumCode,requiredVersionName=minimumName,storeUrl=storeUrl,
                    storeOnly=!available)
            }
        }
    }
    private fun resumeInterruptedImmediateUpdate(){
        if(updateFlowStarted)return
        updateManager.appUpdateInfo.addOnSuccessListener {info->
            if(info.updateAvailability()==UpdateAvailability.DEVELOPER_TRIGGERED_UPDATE_IN_PROGRESS){
                if(!info.isUpdateTypeAllowed(AppUpdateType.IMMEDIATE))return@addOnSuccessListener
                updateFlowStarted=true
                runCatching{updateManager.startUpdateFlowForResult(info,updateLauncher,
                    AppUpdateOptions.newBuilder(AppUpdateType.IMMEDIATE).build())}
                    .onFailure{updateFlowStarted=false;updateGate=updateGate.copy(checking=false,required=true,popupVisible=true,storeOnly=true)}
            }
        }
    }
    private fun startRequiredUpdate(){
        val info=pendingUpdateInfo
        if(!updateGate.storeOnly&&info!=null&&info.isUpdateTypeAllowed(AppUpdateType.IMMEDIATE)){
            updateFlowStarted=true
            runCatching{updateManager.startUpdateFlowForResult(info,updateLauncher,
                AppUpdateOptions.newBuilder(AppUpdateType.IMMEDIATE).build())}
                .onFailure{updateFlowStarted=false;openPlayListing()}
        }else openPlayListing()
    }
    private fun openPlayListing(){
        val url=updateGate.storeUrl.ifBlank{DEFAULT_PLAY_URL}
        try{startActivity(Intent(Intent.ACTION_VIEW,Uri.parse("market://details?id=in.vertexexam.app")))}
        catch(_:Exception){startActivity(Intent(Intent.ACTION_VIEW,Uri.parse(url)))}
    }
    private companion object {const val DEFAULT_PLAY_URL="https://play.google.com/store/apps/details?id=in.vertexexam.app"}
}

private data class UpdateGateState(val checking:Boolean=true,val required:Boolean=false,val popupVisible:Boolean=false,
    val requiredVersionCode:Int=0,val requiredVersionName:String="",val storeUrl:String="",val storeOnly:Boolean=true)

@Composable private fun UpdateCheckingScreen(locale:String){
    val en=locale!="hi"
    Surface(Modifier.fillMaxSize()){
        Column(Modifier.fillMaxSize().padding(24.dp),Arrangement.Center,Alignment.CenterHorizontally){
            CircularProgressIndicator();Spacer(Modifier.height(16.dp))
            Text(if(en)"Checking for app updates…" else "ऐप अपडेट जाँचा जा रहा है…",textAlign=TextAlign.Center)
        }
    }
}

@Composable private fun UpdateRequiredDialog(locale:String,currentVersion:String,requiredVersion:String,requiredCode:Int,
    storeOnly:Boolean,onClose:()->Unit,onUpdate:()->Unit){
    val en=locale!="hi"
    val versionLabel=requiredVersion.ifBlank{"versionCode $requiredCode"}
    Dialog(onDismissRequest=onClose){
        Surface(Modifier.fillMaxWidth().widthIn(max=520.dp),shape=RoundedCornerShape(26.dp),color=MaterialTheme.colorScheme.surface,
            shadowElevation=14.dp){
            Column(Modifier.verticalScroll(rememberScrollState()).padding(horizontal=20.dp,vertical=14.dp),
                verticalArrangement=Arrangement.spacedBy(13.dp),horizontalAlignment=Alignment.CenterHorizontally){
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.End){
                    IconButton(onClick=onClose){Icon(Icons.Default.Close,if(en)"Close for now" else "अभी बंद करें")}
                }
                Surface(shape=RoundedCornerShape(24.dp),color=MaterialTheme.colorScheme.primaryContainer){
                    Icon(Icons.Default.Download,null,tint=MaterialTheme.colorScheme.primary,modifier=Modifier.padding(20.dp).size(46.dp))
                }
                Text(if(en)"Update required" else "अपडेट ज़रूरी है",style=MaterialTheme.typography.headlineSmall,
                    fontWeight=FontWeight.ExtraBold,textAlign=TextAlign.Center)
                Text(if(en)"A new version of Vertex Exam is ready. Update the app to continue." else "Vertex Exam का नया version उपलब्ध है। ऐप अपडेट करके आगे बढ़ें।",
                    color=MaterialTheme.colorScheme.onSurfaceVariant,textAlign=TextAlign.Center)
                Row(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.secondaryContainer,RoundedCornerShape(16.dp)).padding(13.dp),
                    horizontalArrangement=Arrangement.SpaceEvenly){
                    Column(horizontalAlignment=Alignment.CenterHorizontally){Text(if(en)"Current version" else "मौजूदा वर्ज़न",style=MaterialTheme.typography.labelMedium);Text(currentVersion,fontWeight=FontWeight.Bold)}
                    Column(horizontalAlignment=Alignment.CenterHorizontally){Text(if(en)"Required version" else "ज़रूरी वर्ज़न",style=MaterialTheme.typography.labelMedium);Text(versionLabel,fontWeight=FontWeight.ExtraBold,color=MaterialTheme.colorScheme.primary)}
                }
                listOf(if(en)"Improved app stability" else "ऐप की स्थिरता बेहतर",if(en)"Updated mock result analysis" else "मॉक परिणाम विश्लेषण अपडेट",if(en)"Better performance" else "बेहतर प्रदर्शन").forEach{line->
                    Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(9.dp),verticalAlignment=Alignment.CenterVertically){
                        Text("✓",color=MaterialTheme.colorScheme.primary,fontWeight=FontWeight.ExtraBold);Text(line,modifier=Modifier.weight(1f))
                    }
                }
                Button(onClick=onUpdate,modifier=Modifier.fillMaxWidth()){
                    Icon(Icons.Default.Download,null);Spacer(Modifier.width(8.dp));Text(if(en)"Update now" else "अभी अपडेट करें",fontWeight=FontWeight.Bold)
                }
                Text(if(storeOnly){if(en)"Play update is not available in-app on this device. Open the Play Store listing to update." else "इस डिवाइस पर in-app update उपलब्ध नहीं है। अपडेट के लिए Play Store खोलें।"}
                    else if(en)"Close this notice to use the app for now. It will return the next time you reopen the app." else "अभी के लिए इस सूचना को बंद कर सकते हैं। ऐप दोबारा खोलने पर यह फिर दिखेगी।",
                    color=MaterialTheme.colorScheme.onSurfaceVariant,style=MaterialTheme.typography.bodySmall,textAlign=TextAlign.Center)
            }
        }
    }
}

/** Single loading screen while the saved session is verified; offers retry when offline. */
@Composable private fun SessionGate(locale:String,busy:Boolean,retry:()->Unit) {
    val en=locale=="en"
    Surface(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize().padding(24.dp),Arrangement.Center,Alignment.CenterHorizontally) {
            Text("Vertex Exam",style=MaterialTheme.typography.headlineMedium)
            Spacer(Modifier.height(20.dp))
            if(busy) CircularProgressIndicator()
            else {
                Text(if(en)"Could not connect. Check your internet." else "कनेक्ट नहीं हो पाया। इंटरनेट जाँचें।")
                Button(onClick=retry) {Text(if(en)"Retry" else "फिर कोशिश करें")}
            }
        }
    }
}
