package `in`.vertexexam.app.ui

/** Standalone JVM smoke for UI-only messages (not Android instrumented tests). */
fun main() {
    val cases = listOf(
        "PRACTICE_SESSION_EXPIRED (HTTP 410)" to "Practice Session समाप्त",
        "PRACTICE_NO_ELIGIBLE_CONCEPTS (HTTP 422)" to "योग्य Concepts",
        "Question pool पर्याप्त नहीं है: {\"available\":2}" to "Approved Questions",
        "App\\Services\\Practice\\PracticeSelector::takeAdaptive(): Argument #1" to "Practice शुरू नहीं हो सकी",
        "C:\\xampp\\htdocs\\backend\\app\\Error.php" to "अनुरोध पूरा नहीं हो सका",
        "Network unavailable" to "Network unavailable"
    )
    cases.forEachIndexed { index, (input, expected) ->
        val text = ui06StudentError(input)
        check(expected in text) {"Case $index incorrect: $text"}
    }
    println("UI06_SAFE_ERROR_MESSAGE_SMOKE=${cases.size}/${cases.size} PASS")
}
