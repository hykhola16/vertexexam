package `in`.vertexexam.app.ui

import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.sdui.NativeSduiScreen
import `in`.vertexexam.core.sdui.SduiSchema
import `in`.vertexexam.core.sdui.UiScreen
import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.platform.LocalContext

/** SDUI-05: published HOME only, checksum-validated and atomically cached.
 * The old Native HOME remains the fallback. Draft preview exists ONLY in debug builds.
 */
@Composable
internal fun SduiHomeHost(s: NativeUiState, vm: NativeViewModel, go: (Page) -> Unit) {
    val host: VdaeHomeViewModel = androidx.hilt.navigation.compose.hiltViewModel()
    val current by host.repository.active.collectAsState()
    val draft by host.preview.collectAsState()
    val error by host.previewError.collectAsState()
    val context = LocalContext.current
    val lifecycle = androidx.lifecycle.compose.LocalLifecycleOwner.current.lifecycle
    androidx.compose.runtime.DisposableEffect(lifecycle, host) {
        val listener = androidx.lifecycle.LifecycleEventObserver { _, event ->
            if (event == androidx.lifecycle.Lifecycle.Event.ON_RESUME) host.onResume()
        }
        lifecycle.addObserver(listener)
        onDispose { lifecycle.removeObserver(listener) }
    }
    val pilot: UiScreen? = remember(context) {
        if (BuildConfig.DEBUG && BuildConfig.VDAE_HOME_PILOT) runCatching {
            val json = context.assets.open("vdae/home_pilot.json").bufferedReader().use { it.readText() }
            SduiSchema.parse(json, "HOME", BuildConfig.VERSION_CODE)
        }.getOrNull() else null
    }
    // Production remote HOME is gated by the explicit Gradle property; never implicitly switched on.
    val screen = draft ?: if (BuildConfig.VDAE_REMOTE_HOME) current.document else pilot
    var showPreviewDialog by remember { mutableStateOf(false) }
    var code by remember { mutableStateOf("") }
    Column(Modifier.fillMaxSize()) {
        if (vdaeDeveloperToolsEnabled() && LocalUI02DeveloperTools.current) {
            Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 3.dp),
                verticalAlignment = Alignment.CenterVertically) {
                Text(if (draft != null) "VDAE draft preview · NOT LIVE" else
                    "VDAE ${current.origin} v${current.version}",
                    modifier = Modifier.weight(1f), style = MaterialTheme.typography.labelSmall)
                TextButton(onClick = { showPreviewDialog = true }) { Text("Preview code") }
                if (draft != null) TextButton(onClick = host::closePreview) { Text("Exit") }
            }
            if (error != null) Text(error!!, Modifier.padding(horizontal = 12.dp),
                color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.labelSmall)
        }
        if (screen == null) {
            HomeScreen(s, vm, go)
        } else {
            NativeSduiScreen(screen, onNavigate = { route ->
                // Draft preview cannot navigate into real student flows.
                if (draft == null) {
                    val target = runCatching { Page.valueOf(route) }.getOrNull()
                    if (target in setOf(Page.HOME, Page.CENTER, Page.MOCKS, Page.WEAKNESS, Page.PRACTICE,
                            Page.RECOVERY, Page.REVISION, Page.ANALYTICS, Page.HISTORY, Page.BOOKMARKS,
                            Page.PROFILE, Page.NOTIFICATIONS, Page.SETTINGS, Page.PLANS)) go(target!!)
                }
            }, slot = { name ->
                // Preview uses inert placeholders; never trigger exam sessions or student API requests.
                if (draft != null) Text("Native slot: $name (preview only)")
                else when (name) {
                    "home_exam_picker" -> ExamPicker(s, vm)
                    "home_active_mocks" -> HomeActiveAttempts(s, vm, go)
                    "home_continue_learning" -> HomeContinueLearning(s, go)
                    "home_learning_tools" -> HomeLearningTools(s.locale, go)
                    else -> Unit
                }
            })
        }
    }
    if (vdaeDeveloperToolsEnabled() && showPreviewDialog) AlertDialog(
        onDismissRequest = { showPreviewDialog = false },
        title = { Text("Native HOME draft preview") },
        text = { Column {
            Text("App Builder → HOME → Generate Test Code. Enter once in this DEBUG build.")
            OutlinedTextField(value = code, onValueChange = { code = it.take(37) },
                label = { Text("One-time preview code") }, singleLine = true)
        } },
        confirmButton = { TextButton(onClick = {
            showPreviewDialog = false
            host.openPreview(code.trim())
            code = ""
        }) { Text("Open preview") } },
        dismissButton = { TextButton(onClick = { showPreviewDialog = false }) { Text(L("Cancel")) } }
    )
}

@Composable
private fun HomeActiveAttempts(s: NativeUiState, vm: NativeViewModel, go: (Page) -> Unit) {
    val copy = rememberHomeCopy(s.locale)
    LaunchedEffect(s.signedIn, s.examSlug) {
        if(s.signedIn && s.examSlug.isNotBlank()) vm.refreshActiveMocks()
    }
    if(s.activeMocks.isNotEmpty()) Panel(copy(R.string.vx_home_active_mock)) {
        s.activeMocks.take(3).forEach { attempt ->
            val id=attempt.long("id")
            val name=attempt.localizedName(s.locale).ifBlank{copy(R.string.vx_home_mock)}
            Text(name,fontWeight=FontWeight.SemiBold)
            Primary(copy(R.string.vx_home_resume_mock),!s.busy && id>0) {
                vm.resume(SessionKind.MOCK,id){go(Page.PLAYER)}
            }
        }
    }
}

@Composable
private fun HomeContinueLearning(s: NativeUiState, go: (Page) -> Unit) {
    val copy = rememberHomeCopy(s.locale)
    Panel(copy(R.string.vx_home_learning)) {
        Primary(copy(R.string.vx_home_open_center), enabled=s.examSlug.isNotBlank()) { go(Page.CENTER) }
        Outline(copy(R.string.vx_home_analysis)) { go(Page.ANALYTICS) }
    }
}

@Composable
private fun HomeLearningTools(locale: String, go: (Page) -> Unit) {
    val copy = rememberHomeCopy(locale)
    Panel(copy(R.string.vx_home_tools)) {
        listOf(Triple(copy(R.string.vx_home_recovery),R.drawable.feature_revision,Page.RECOVERY),
            Triple(copy(R.string.vx_home_revision),R.drawable.feature_revision,Page.REVISION),
            Triple(copy(R.string.vx_home_results),R.drawable.feature_analytics,Page.HISTORY)).forEach { (name, asset, page) ->
            Row(Modifier.fillMaxWidth().clickable { go(page) }.padding(vertical=8.dp),
                verticalAlignment=Alignment.CenterVertically) {
                Image(painterResource(asset),null,Modifier.size(40.dp))
                Spacer(Modifier.width(12.dp))
                Text(name,Modifier.weight(1f),fontWeight=FontWeight.Medium)
            }
        }
    }
}
