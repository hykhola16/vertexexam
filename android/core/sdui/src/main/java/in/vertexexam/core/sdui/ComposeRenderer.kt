package `in`.vertexexam.core.sdui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import java.util.Locale

/** All UI is compiled Compose. Server controls only validated data and ordering. */
@Composable
fun NativeSduiScreen(screen: UiScreen, onNavigate: (String) -> Unit,
                     slot: @Composable (String) -> Unit) {
    BoxWithConstraints(Modifier.fillMaxSize()) {
        val maxContent = if(maxWidth < 600.dp) 580.dp else if(maxWidth < 840.dp) 760.dp else 1100.dp
        Column(Modifier.widthIn(max = maxContent).fillMaxWidth()
            .align(Alignment.TopCenter).verticalScroll(rememberScrollState())
            .padding(horizontal = if(maxWidth < 600.dp) 12.dp else 24.dp, vertical = 16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)) {
            screen.layout.children.forEach { node -> RenderNode(node, onNavigate, slot) }
        }
    }
}

@Composable
private fun RenderNode(node: UiNode, onNavigate: (String) -> Unit,
                       slot: @Composable (String) -> Unit) {
    val hindi = Locale.getDefault().language == "hi"
    fun local(hi: String, en: String): String = if(hindi) hi.ifBlank { en } else en.ifBlank { hi }
    when(node) {
        is UiNode.VerticalList -> Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            node.children.forEach { RenderNode(it, onNavigate, slot) }
        }
        is UiNode.Section -> Card(Modifier.fillMaxWidth(),shape=RoundedCornerShape(20.dp),
            colors=CardDefaults.cardColors(containerColor=MaterialTheme.colorScheme.surface)) {
            Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(12.dp)) {
                Text(local(node.titleHi,node.titleEn),style=MaterialTheme.typography.titleMedium,
                    fontWeight=FontWeight.SemiBold)
                node.children.forEach { RenderNode(it,onNavigate,slot) }
            }
        }
        is UiNode.Hero -> Row(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.primary,
            RoundedCornerShape(20.dp)).padding(18.dp)) {
            Column(verticalArrangement=Arrangement.spacedBy(8.dp)) {
                Text(local(node.titleHi,node.titleEn),style=MaterialTheme.typography.titleLarge,
                    color=MaterialTheme.colorScheme.onPrimary,fontWeight=FontWeight.Bold)
                Text(local(node.subtitleHi,node.subtitleEn),style=MaterialTheme.typography.bodyMedium,
                    color=MaterialTheme.colorScheme.onPrimary)
            }
        }
        is UiNode.TextLine -> Text(local(node.titleHi,node.titleEn),
            style=MaterialTheme.typography.bodyMedium,modifier=Modifier.fillMaxWidth())
        is UiNode.ExamCard -> Card(Modifier.fillMaxWidth().clickable { onNavigate(node.action.route) },
            shape=RoundedCornerShape(16.dp)) {
            Column(Modifier.padding(16.dp),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                Text(local(node.titleHi,node.titleEn),fontWeight=FontWeight.SemiBold,
                    style=MaterialTheme.typography.titleMedium)
                val sub = local(node.subtitleHi,node.subtitleEn)
                if(sub.isNotBlank()) Text(sub, style=MaterialTheme.typography.bodySmall)
            }
        }
        is UiNode.NativeSlot -> slot(node.slot)
        is UiNode.Divider -> HorizontalDivider()
        is UiNode.Spacer -> Spacer(Modifier.height(node.heightDp.dp))
    }
}
