package `in`.vertexexam.app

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
                window.statusBarColor=android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                window.navigationBarColor=android.graphics.Color.parseColor(if(dark)"#0B1431" else "#F5F7FC")
                val controller=WindowCompat.getInsetsController(window,window.decorView)
                controller.isAppearanceLightStatusBars=!dark
                controller.isAppearanceLightNavigationBars=!dark
            }
            VertexTheme(darkTheme=dark) {NativeApp(viewModel)}
        }
    }
}
