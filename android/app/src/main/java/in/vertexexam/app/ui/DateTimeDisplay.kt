package `in`.vertexexam.app.ui

import java.time.Instant
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

private val vertexIstZone: ZoneId = ZoneId.of("Asia/Kolkata")
private val vertexDateTimeFormat: DateTimeFormatter =
    DateTimeFormatter.ofPattern("dd/MM/yyyy, hh:mm a", Locale.ENGLISH).withZone(vertexIstZone)
private val vertexDateFormat: DateTimeFormatter =
    DateTimeFormatter.ofPattern("dd/MM/yyyy", Locale.ENGLISH)
private val vertexDateOnly = Regex("^\\d{4}-\\d{2}-\\d{2}$")

/** Formats API timestamps for students/admins without changing the UTC wire value. */
fun displayDateTime(raw: String?, fallback: String = "—"): String {
    val value = raw?.trim().orEmpty()
    if (value.isEmpty()) return fallback
    if (vertexDateOnly.matches(value)) {
        return runCatching { LocalDate.parse(value).format(vertexDateFormat) }.getOrDefault(value)
    }

    val normalized = value.replace(' ', 'T')
    val instant = runCatching { Instant.parse(normalized) }
        .recoverCatching { OffsetDateTime.parse(normalized).toInstant() }
        // A zone-less database/API value is an IST wall-clock value. Explicit
        // Z/offset values above remain true instants and are converted to IST.
        .recoverCatching { LocalDateTime.parse(normalized).atZone(vertexIstZone).toInstant() }
        .getOrElse { return value }
    return vertexDateTimeFormat.format(instant).uppercase(Locale.ENGLISH)
}
