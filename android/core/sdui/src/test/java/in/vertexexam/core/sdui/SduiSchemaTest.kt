package `in`.vertexexam.core.sdui

import org.junit.Assert.*
import org.junit.Test

class SduiSchemaTest {
    private val base = """{
      "schemaVersion":1,"screenId":"HOME","revision":1,"minAppVersionCode":36,
      "requiredCapabilities":["vertical_list.v1","hero.v1","exam_card.v1","navigate.v1"],
      "layout":{"type":"vertical_list","id":"root","children":[
        {"type":"hero","id":"hello","titleHi":"नमस्ते","titleEn":"Hello"},
        {"type":"exam_card","id":"mock","titleEn":"Mock","action":{"type":"navigate","route":"CENTER"}}
      ]}}
    """.trimIndent()

    @Test fun validNativeTree() {
        val parsed = SduiSchema.parse(base,"HOME",36)
        assertEquals(2,parsed.layout.children.size)
        assertEquals("CENTER",(parsed.layout.children.last() as UiNode.ExamCard).action.route)
    }
    @Test fun wrongScreenFails() { assertRejected(base,"PLAYER",36) }
    @Test fun tooOldAppFails() { assertRejected(base,"HOME",35) }
    @Test fun forbiddenPlayerRouteFails() {
        assertRejected(base.replace("\"CENTER\"","\"PLAYER\""),"HOME",36)
    }
    @Test fun remoteCodeIsNotAnAction() {
        assertRejected(base.replace("\"navigate\"","\"javascript\""),"HOME",36)
    }
    @Test fun duplicateIdsFail() { assertRejected(base.replace("\"id\":\"mock\"","\"id\":\"hello\""),"HOME",36) }
    @Test fun unknownComponentFails() { assertRejected(base.replace("\"hero\"","\"webview\""),"HOME",36) }
    @Test fun unknownCapabilityFails() {
        assertRejected(base.replace("\"hero.v1\"","\"remote_script.v1\""),"HOME",36)
    }
    @Test fun invalidJsonFails() { assertRejected("{broken", "HOME",36) }
    @Test fun oversizeDocumentFails() { assertRejected(base+" ".repeat(SduiSchema.MAX_BYTES),"HOME",36) }
    private fun assertRejected(input: String, screen: String, appCode: Int) {
        try { SduiSchema.parse(input,screen,appCode);fail("Expected schema rejection") }
        catch (_: SduiRejected) { /* expected */ }
    }
}
