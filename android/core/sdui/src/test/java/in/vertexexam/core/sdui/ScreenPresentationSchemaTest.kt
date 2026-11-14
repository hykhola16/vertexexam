package `in`.vertexexam.core.sdui

import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.*
import org.junit.Test

class ScreenPresentationSchemaTest {
    private fun valid(): String {
        val widgets = JSONArray()
        for (id in listOf("weak_topics","evidence","practice_cta")) {
            val text = JSONObject().put("titleHi","मेरी तैयारी").put("titleEn","My preparation")
                .put("subtitleHi","").put("subtitleEn","")
            val style = JSONObject().put("variant","card").put("accent","teal")
                .put("density","balanced").put("align","start").put("paddingDp",12).put("radiusDp",12)
            val visibility = JSONObject().put("audience","all").put("device","all").put("language","all")
            widgets.put(JSONObject().put("id",id).put("visible",true).put("content",text).put("style",style)
                .put("visibilityRule",visibility)
                .put("dataSource",if(id=="weak_topics" || id=="evidence")"weakness_summary" else "sample")
                .put("media",JSONObject.NULL))
        }
        val settings=JSONObject().put("titleHi","कमजोर विषय").put("titleEn","Weak Topics")
            .put("subtitleHi","").put("subtitleEn","").put("accent","teal").put("layoutPreset","balanced")
        val doc=JSONObject().put("screenId","WEAKNESS").put("mode","widgets").put("settings",settings)
            .put("widgets",widgets).put("sourceDraftRevision",1)
        return JSONObject().put("schemaVersion",4).put("releaseVersion",1)
            .put("minAppVersionCode",37).put("screens",JSONObject().put("WEAKNESS",doc)).toString()
    }
    private fun reject(raw:String) {
        try { ScreenPresentationSchema.parse(raw,37); fail("Expected rejection") }
        catch (_:IllegalArgumentException) { /* pass */ }
        catch (_:IllegalStateException) { /* pass */ }
    }
    @Test fun acceptsPublishedSafePresentation() {
        val parsed=ScreenPresentationSchema.parse(valid(),37)
        assertEquals(1L,parsed.version)
        assertEquals("कमजोर विषय",parsed.screens["WEAKNESS"]?.titleHi)
        assertEquals(3,parsed.screens["WEAKNESS"]?.widgets?.size)
    }
    @Test fun rejectsOldAppAndUnknownScreen() {
        try { ScreenPresentationSchema.parse(valid(),36); fail("old version accepted") }
        catch (_:IllegalArgumentException) { }
        reject(valid().replace("WEAKNESS","PLAYER"))
    }
    @Test fun rejectsUnknownFieldsAndUnsafeVisualValues() {
        reject(valid().replace("\"accent\":\"teal\"","\"accent\":\"javascript\""))
        reject(valid().replace("\"sourceDraftRevision\":1","\"sourceDraftRevision\":1,\"action\":\"delete\""))
        reject(valid().replace("\"weak_topics\"","\"unapproved\""))
        reject(valid().replace("\"radiusDp\":12","\"radiusDp\":1000"))
    }
    @Test fun rejectsUnboundedOrOversizedData() {
        reject(valid().replace("My preparation", "X".repeat(200)))
        reject(valid()+" ".repeat(ScreenPresentationSchema.MAX_BYTES))
    }
}
