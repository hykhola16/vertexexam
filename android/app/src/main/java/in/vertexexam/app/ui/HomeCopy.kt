package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import android.content.res.Configuration
import android.content.res.Resources
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import java.util.Locale

internal class HomeCopy(private val resources: Resources) {
    operator fun invoke(id: Int, vararg args: Any): String =
        if (args.isEmpty()) resources.getString(id) else resources.getString(id, *args)
}

// Follow the student preference even when the device language is different.
@Composable
internal fun rememberHomeCopy(locale: String): HomeCopy {
    val context = LocalContext.current
    val configuration = LocalConfiguration.current
    return remember(context, configuration, locale) {
        val config = Configuration(configuration).apply {
            setLocale(if (locale == "hi") Locale.forLanguageTag("hi") else Locale.ENGLISH)
        }
        HomeCopy(context.createConfigurationContext(config).resources)
    }
}


internal fun homeErrorText(message: String, copy: HomeCopy): String =
    studentErrorText(message) { key, fallback ->
        when (key) {
            "request_error" -> copy(R.string.vx_home_request_error)
            "expired" -> copy(R.string.vx_home_expired)
            "not_ready" -> copy(R.string.vx_home_not_ready)
            "ongoing" -> copy(R.string.vx_home_ongoing)
            "updating" -> copy(R.string.vx_home_updating)
            "cannot_start" -> copy(R.string.vx_home_cannot_start)
            "questions" -> copy(R.string.vx_home_questions)
            "help_error" -> copy(R.string.vx_home_help_error)
            else -> fallback
        }
    }
