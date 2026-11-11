package `in`.vertexexam.app.ui

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp

/** Draws only backend-confirmed values. Does not calculate an exam result or fabricate ranks. */
@Composable internal fun VerifiedScoreRing(score:String,maxScore:String) {
    val earned=score.toFloatOrNull()
    val maximum=maxScore.toFloatOrNull()
    val fraction=if(earned!=null && maximum!=null && maximum>0f)
        (earned/maximum).coerceIn(0f,1f) else null
    if(fraction==null) {
        Text("Verified score unavailable",color=inkMuted)
        return
    }
    Box(Modifier.fillMaxWidth(),contentAlignment=Alignment.Center) {
        Box(Modifier.size(176.dp),contentAlignment=Alignment.Center) {
            Canvas(Modifier.fillMaxSize()) {
                drawArc(Color(0xFFE4EDFE),0f,360f,false,style=Stroke(width=14.dp.toPx()))
                drawArc(brightBlue,-90f,360f*fraction,false,style=Stroke(width=14.dp.toPx()))
            }
            Column(horizontalAlignment=Alignment.CenterHorizontally) {
                Text(score,style=MaterialTheme.typography.headlineMedium,
                    fontWeight=FontWeight.ExtraBold,color=brightBlue)
                Text("/ $maxScore marks",style=MaterialTheme.typography.labelMedium,color=inkMuted)
            }
        }
    }
}

@Composable internal fun VerifiedAccuracyTrend(values:List<Float>) {
    if(values.size<2){Text("Trend के लिए कम से कम दो verified results चाहिए",color=inkMuted);return}
    Canvas(Modifier.fillMaxWidth().height(110.dp)) {
        val path=Path()
        values.forEachIndexed{idx,pct ->
            val x=size.width*idx/(values.size-1).toFloat()
            val y=size.height*(1f-pct.coerceIn(0f,100f)/100f)
            if(idx==0)path.moveTo(x,y) else path.lineTo(x,y)
        }
        drawPath(path,brightBlue,style=Stroke(width=3.dp.toPx()))
    }
}
