package `in`.vertexexam.app.data

import org.junit.Assert.assertEquals
import org.junit.Test

class ExamLocaleTest {
    @Test fun selected_locale_controls_exam_name_with_safe_fallback() {
        val bilingual=ExamCache("exam",1,"English Exam","English Exam","हिन्दी परीक्षा",1)
        assertEquals("English Exam",bilingual.localizedName("en"))
        assertEquals("हिन्दी परीक्षा",bilingual.localizedName("hi"))

        val englishOnly=ExamCache("english",2,"English only","English only","",1)
        assertEquals("English only",englishOnly.localizedName("hi"))
        val hindiOnly=ExamCache("hindi",3,"केवल हिन्दी","","केवल हिन्दी",1)
        assertEquals("केवल हिन्दी",hindiOnly.localizedName("en"))
    }
}
