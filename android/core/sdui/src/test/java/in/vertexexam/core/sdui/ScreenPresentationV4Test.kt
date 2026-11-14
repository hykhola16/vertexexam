package `in`.vertexexam.core.sdui

import org.json.JSONObject
import org.json.JSONArray
import org.junit.Assert.*
import org.junit.Test

/** Contract regression; runs only when Android Gradle test dependencies are available. */
class ScreenPresentationV4Test {
    private fun bundle(): JSONObject {
        fun content()=JSONObject().put("titleHi","कमजोर विषय").put("titleEn","Weak topics")
            .put("subtitleHi","अध्ययन सारांश").put("subtitleEn","Practice summary")
        fun style()=JSONObject().put("variant","outlined").put("accent","teal")
            .put("density","balanced").put("align","start")
            .put("paddingDp",12).put("radiusDp",12)
        fun visible()=JSONObject().put("audience","all").put("device","all").put("language","all")
        fun widget(id:String):JSONObject=JSONObject().put("id",id).put("visible",true)
            .put("content",content()).put("style",style()).put("visibilityRule",visible())
            .put("dataSource",if(id=="weak_topics")"weakness_summary" else "sample")
            .put("media",JSONObject.NULL)
        val settings=JSONObject().put("titleHi","कमजोरी").put("titleEn","Weakness")
            .put("subtitleHi","").put("subtitleEn","").put("accent","teal").put("layoutPreset","balanced")
        val widgets=JSONArray().put(widget("weak_topics")).put(widget("evidence")).put(widget("practice_cta"))
        val weakness=JSONObject().put("screenId","WEAKNESS").put("mode","widgets")
            .put("settings",settings).put("widgets",widgets).put("sourceDraftRevision",1)
        val login=JSONObject().put("screenId","LOGIN").put("mode","protected")
            .put("settings",JSONObject().put("accent","indigo").put("layoutPreset","compact"))
            .put("widgets",JSONArray()).put("sourceDraftRevision",1)
        return JSONObject().put("schemaVersion",4).put("releaseVersion",1)
            .put("minAppVersionCode",37).put("screens",JSONObject().put("WEAKNESS",weakness).put("LOGIN",login))
    }
    private fun rejected(obj:JSONObject) {
        try {ScreenPresentationSchema.parse(obj.toString(),37);fail("Must reject invalid projection")}
        catch(_:IllegalArgumentException) { }
        catch(_:IllegalStateException) { }
    }
    @Test fun validProtectedAndHybrid() {
        val parsed=ScreenPresentationSchema.parse(bundle().toString(),37)
        assertEquals(2,parsed.screens.size)
        assertEquals("protected",parsed.screens["LOGIN"]!!.mode)
        assertTrue(parsed.screens["LOGIN"]!!.widgets.isEmpty())
        assertEquals("weakness_summary",parsed.screens["WEAKNESS"]!!.widgets[0].dataSource)
    }
    @Test fun oldBuildRejected() {
        try { ScreenPresentationSchema.parse(bundle().toString(),36);fail("Old app") }
        catch(_:IllegalArgumentException) { }
    }
    @Test fun unapprovedRouteRejected() {
        val b=bundle();b.getJSONObject("screens").put("HOME",b.getJSONObject("screens").getJSONObject("LOGIN"))
        rejected(b)
    }
    @Test fun remoteDataUrlRejected() {
        val b=bundle();b.getJSONObject("screens").getJSONObject("WEAKNESS").getJSONArray("widgets")
            .getJSONObject(0).put("dataSource","https://danger.example")
        rejected(b)
    }
    @Test fun protectedUiInjectionRejected() {
        val b=bundle();val login=b.getJSONObject("screens").getJSONObject("LOGIN")
        login.put("widgets",JSONArray().put(JSONObject().put("id","password")))
        rejected(b)
    }
    @Test fun oversizedMediaRejected() {
        val b=bundle(); val widget=b.getJSONObject("screens").getJSONObject("WEAKNESS")
            .getJSONArray("widgets").getJSONObject(0)
        widget.put("media",JSONObject().put("id",1).put("sha256","a".repeat(64))
            .put("bytes",3000000).put("width",200).put("height",200).put("mime","image/png"))
        rejected(b)
    }
}
