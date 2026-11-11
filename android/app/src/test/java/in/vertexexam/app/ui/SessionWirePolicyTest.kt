package `in`.vertexexam.app.ui

import org.junit.Assert.*
import org.junit.Test

class SessionWirePolicyTest {
    @Test fun officialReviewMediaPaths() {
        assertEquals("attempts/10/review/2/media/8",SessionWirePolicy.reviewMedia(SessionKind.MOCK,10,2,8))
        assertEquals("student/practice/sessions/10/questions/2/media/8",SessionWirePolicy.reviewMedia(SessionKind.PRACTICE,10,2,8))
        assertEquals("student/recovery/sessions/10/questions/2/media/8",SessionWirePolicy.reviewMedia(SessionKind.RECOVERY,10,2,8))
    }
    @Test fun fifthOptionIsRoleSpecific() {
        assertTrue(SessionWirePolicy.explicitSkip("decline_to_attempt","E"))
        assertFalse(SessionWirePolicy.explicitSkip("answer","E"))
        assertFalse(SessionWirePolicy.explicitSkip("decline_to_attempt","D"))
    }
    @Test fun submissionRequiresActiveAndSavedState() {
        assertTrue(SessionWirePolicy.canSubmit("active",false))
        assertFalse(SessionWirePolicy.canSubmit("active",true))
        assertFalse(SessionWirePolicy.canSubmit("expired",false))
    }
    @Test fun sequenceNeverReusesPreviousValue() {
        assertEquals(15,SessionWirePolicy.nextSequence(14,7))
        assertEquals(15,SessionWirePolicy.nextSequence(7,14))
    }
}
