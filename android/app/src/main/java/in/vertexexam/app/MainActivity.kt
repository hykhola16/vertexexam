package `in`.vertexexam.app

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.viewModels
import `in`.vertexexam.app.ui.NativeApp
import `in`.vertexexam.app.ui.NativeViewModel
import `in`.vertexexam.core.designsystem.VertexTheme
import dagger.hilt.android.AndroidEntryPoint
import androidx.compose.runtime.getValue
import androidx.compose.runtime.collectAsState
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.runtime.SideEffect
import androidx.core.view.WindowCompat

@AndroidEntryPoint
class MainActivity:ComponentActivity() {
    private val viewModel:NativeViewModel by viewModels()
    override fun onCreate(savedInstanceState:Bundle?) {
        super.onCreate(savedInstanceState)
        setContent {
            val ui by viewModel.ui.collectAsState()
            val dark=when(ui.themeMode){"dark"->true;"light"->false;else->isSystemInDarkTheme()}
            SideEffect {
                `in`.vertexexam.app.ui.UiLocale.code=ui.locale
                window.statusBarColor=android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                window.navigationBarColor=android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                val controller=WindowCompat.getInsetsController(window,window.decorView)
                controller.isAppearanceLightStatusBars=!dark
                controller.isAppearanceLightNavigationBars=!dark
            }
            VertexTheme(darkTheme=dark) {
                if(ui.sessionChecking) SessionGate(ui.locale,ui.busy,viewModel::restoreSession)
                else NativeApp(viewModel)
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
