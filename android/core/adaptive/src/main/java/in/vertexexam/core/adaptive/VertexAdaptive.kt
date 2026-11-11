package `in`.vertexexam.core.adaptive

import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.BoxScope
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalConfiguration

/** Window policy is based on CURRENT available width, not device manufacturer/resolution. */
enum class VertexSizeClass { Compact, Medium, Expanded }

@Immutable
data class VertexWindowInfo(val widthDp: Int, val heightDp: Int, val sizeClass: VertexSizeClass)

object VertexAdaptivePolicy {
    fun sizeClass(widthDp: Int) = when {
        widthDp < 600 -> VertexSizeClass.Compact
        widthDp < 840 -> VertexSizeClass.Medium
        else -> VertexSizeClass.Expanded
    }
    fun columnsFor(widthDp: Int) = when(sizeClass(widthDp)) {
        VertexSizeClass.Compact -> 1
        VertexSizeClass.Medium -> 2
        VertexSizeClass.Expanded -> 3
    }
}

@Composable
fun rememberVertexWindowInfo(): VertexWindowInfo {
    val configuration = LocalConfiguration.current
    val w = configuration.screenWidthDp
    val h = configuration.screenHeightDp
    return remember(w, h) { VertexWindowInfo(w, h, VertexAdaptivePolicy.sizeClass(w)) }
}

/** Recompute layout on width changes incl. foldable, split-screen and resize. */
@Composable
fun VertexAdaptiveContent(
    modifier: Modifier = Modifier,
    content: @Composable BoxScope.(widthDp: Int, sizeClass: VertexSizeClass) -> Unit
) {
    BoxWithConstraints(modifier.fillMaxWidth()) {
        val widthDp = maxWidth.value.toInt()
        content(widthDp, VertexAdaptivePolicy.sizeClass(widthDp))
    }
}
