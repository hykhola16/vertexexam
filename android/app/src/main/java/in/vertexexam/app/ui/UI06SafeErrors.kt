package `in`.vertexexam.app.ui

/**
 * Presentation-only conversion of unsafe backend diagnostics to student-facing text.
 * Do not change API errors, retry rules, eligibility or player/review UI logic here.
 * Backend exception traces are retained only in the server logs.
 */
internal fun ui06StudentError(raw: String): String = studentErrorText(raw) { _, fallback -> fallback }

internal fun studentErrorText(raw: String, translate: (String,String) -> String): String {
    val value = raw.trim()
    if (value.isBlank()) return translate("request_error", "अनुरोध पूरा नहीं हो सका। कृपया दोबारा प्रयास करें।")
    val code = value.uppercase(java.util.Locale.ROOT)
    return when {
        "PRACTICE_SESSION_EXPIRED" in code || "HTTP 410" in code ->
            translate("expired", "Practice Session समाप्त हो गया है। कृपया नई Practice शुरू करें।")
        "PRACTICE_NO_ELIGIBLE_CONCEPTS" in code ->
            translate("not_ready", "इस Practice Mode के लिए अभी योग्य Topics उपलब्ध नहीं हैं। पहले Mock Test या Subject Practice पूरी करें।")
        "PRACTICE_ACTIVE_SESSION_RESUME_OR_FINISH" in code ->
            translate("ongoing", "आपकी एक Practice अभी चल रही है। पहले उसे Resume करके पूरा करें।")
        "PRACTICE_WEAKNESS_REFRESH_REQUIRED" in code ->
            translate("updating", "आपका Weakness Analysis अपडेट हो रहा है। थोड़ी देर बाद दोबारा प्रयास करें।")
        "PRACTICE_START_FAILED" in code ->
            translate("cannot_start", "Practice अभी शुरू नहीं हो सकी। कृपया दोबारा प्रयास करें।")
        "INSUFFICIENT_FRESH_APPROVED_QUESTIONS" in code ||
            "QUESTION POOL" in code || "प्रश्न पूल" in value ->
            translate("questions", "चुने गए विषय में अभी पर्याप्त Approved Questions उपलब्ध नहीं हैं। दूसरा विषय चुनें।")
        "TAKEADAPTIVE" in code || "TYPEERROR" in code ||
            "ARGUMENT #" in code || "EXCEPTION" in code ->
            translate("help_error", "अभी Practice शुरू नहीं हो सकी। कृपया दोबारा प्रयास करें या सहायता से संपर्क करें।")
        // Never display raw JSON, server paths, PHP locations, stack traces, or large payloads.
        value.length > 220 || value.contains("\\\\") || value.contains("C:\\",true) ||
            value.contains(".PHP",true) || value.contains("{\"") ||
            value.contains("STACK TRACE",true) || value.startsWith("{") || value.startsWith("[") ->
            translate("help_error", "अनुरोध पूरा नहीं हो सका। कृपया दोबारा प्रयास करें या सहायता से संपर्क करें।")
        else -> value
    }
}
