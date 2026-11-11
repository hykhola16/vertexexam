package `in`.vertexexam.core.designsystem

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp

/** Shared tokens: see docs/UI_DESIGN_SYSTEM.md. No screenshot-as-background. */
object VertexColors {
    val RoyalBlue = Color(0xFF075BE8)
    val BlueLight = Color(0xFF3785FF)
    val DeepNavy = Color(0xFF10225B)
    val Canvas = Color(0xFFF5F7FC)
    val TextPrimary = Color(0xFF19263A)
    val Emerald = Color(0xFF0D896B)
    val Orange = Color(0xFFC2410C)
    val Danger = Color(0xFFC33243)
    val Purple = Color(0xFF7047B5)
    val Border = Color(0xFFD8E4FF)
}

object VertexShapes {
    val Button = RoundedCornerShape(16.dp)
    val Card = RoundedCornerShape(20.dp)
    val Pill = RoundedCornerShape(100.dp)
}

@Composable
fun VertexTheme(darkTheme: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    val scheme = if (darkTheme) darkColorScheme(
        primary = Color(0xFF9FC1FF), secondary = VertexColors.Emerald,
        background = Color(0xFF0B1431), surface = Color(0xFF17264B), onSurface = Color.White
    ) else lightColorScheme(
        primary = VertexColors.RoyalBlue, secondary = VertexColors.Emerald,
        background = VertexColors.Canvas, surface = Color.White,
        onSurface = VertexColors.TextPrimary, onBackground = VertexColors.TextPrimary
    )
    MaterialTheme(colorScheme = scheme, shapes = Shapes(
        small = RoundedCornerShape(10.dp),
        medium = VertexShapes.Button,
        large = VertexShapes.Card
    ), content = content)
}

@Composable
fun VertexGradientButton(
    label: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    enabled: Boolean = true
) {
    val brush = Brush.horizontalGradient(listOf(VertexColors.BlueLight, VertexColors.RoyalBlue))
    Box(
        modifier = modifier.heightIn(min = 52.dp).clip(VertexShapes.Button)
            .background(if (enabled) brush else Brush.linearGradient(listOf(Color.Gray,Color.Gray)))
            .clickable(enabled = enabled, role = Role.Button, onClick = onClick)
            .padding(horizontal = 18.dp, vertical = 13.dp),
        contentAlignment = Alignment.Center
    ) {
        Text(label, textAlign = TextAlign.Center, color = Color.White,
            style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
    }
}

@Composable
fun VertexPremiumCard(
    modifier: Modifier = Modifier,
    content: @Composable ColumnScope.() -> Unit
) {
    Card(
        modifier = modifier,
        shape = VertexShapes.Card,
        border = BorderStroke(1.dp, VertexColors.Border),
        elevation = CardDefaults.cardElevation(defaultElevation = 3.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
    ) { Column(Modifier.padding(16.dp), content = content) }
}

@Composable
fun VertexStatusPill(label: String, color: Color, modifier: Modifier = Modifier) {
    Surface(modifier, shape = VertexShapes.Pill, color = color.copy(alpha = 0.13f)) {
        Text(label, Modifier.padding(horizontal=12.dp, vertical=6.dp), color=color,
            style=MaterialTheme.typography.labelMedium, fontWeight=FontWeight.SemiBold)
    }
}
