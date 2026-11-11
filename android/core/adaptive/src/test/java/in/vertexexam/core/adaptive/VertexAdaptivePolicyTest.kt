package `in`.vertexexam.core.adaptive

import org.junit.Assert.assertEquals
import org.junit.Test

class VertexAdaptivePolicyTest {
    @Test fun widthClasses() {
        assertEquals(VertexSizeClass.Compact, VertexAdaptivePolicy.sizeClass(320))
        assertEquals(VertexSizeClass.Compact, VertexAdaptivePolicy.sizeClass(599))
        assertEquals(VertexSizeClass.Medium, VertexAdaptivePolicy.sizeClass(600))
        assertEquals(VertexSizeClass.Expanded, VertexAdaptivePolicy.sizeClass(840))
    }
    @Test fun safeColumnCounts() {
        assertEquals(1, VertexAdaptivePolicy.columnsFor(360))
        assertEquals(2, VertexAdaptivePolicy.columnsFor(700))
        assertEquals(3, VertexAdaptivePolicy.columnsFor(1280))
    }
}
