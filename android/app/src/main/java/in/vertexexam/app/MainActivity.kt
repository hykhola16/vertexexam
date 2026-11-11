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

@AndroidEntryPoint
class MainActivity:ComponentActivity() {
    private val viewModel:NativeViewModel by viewModels()
    override fun onCreate(savedInstanceState:Bundle?) {
        super.onCreate(savedInstanceState)
        setContent {
            val ui by viewModel.ui.collectAsState()
            val dark=when(ui.themeMode){"dark"->true;"light"->false;else->isSystemInDarkTheme()}
            VertexTheme(darkTheme=dark) {NativeApp(viewModel)}
        }
    }
}
