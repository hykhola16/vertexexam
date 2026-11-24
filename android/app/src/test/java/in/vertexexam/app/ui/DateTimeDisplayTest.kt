package `in`.vertexexam.app.ui

import org.junit.Assert.assertEquals
import org.junit.Test

class DateTimeDisplayTest {
    @Test
    fun utcApiTimestampIsDisplayedInIstWithoutSeconds() {
        assertEquals(
            "14/11/2026, 02:25 PM",
            displayDateTime("2026-11-14T08:55:14.000000Z")
        )
    }

    @Test
    fun dateOnlyValueKeepsItsCalendarDate() {
        assertEquals("14/11/2026", displayDateTime("2026-11-14"))
    }

    @Test
    fun zoneLessDatabaseTimestampIsAnIstWallClockValue() {
        assertEquals(
            "14/11/2026, 08:55 AM",
            displayDateTime("2026-11-14 08:55:14")
        )
    }
}
