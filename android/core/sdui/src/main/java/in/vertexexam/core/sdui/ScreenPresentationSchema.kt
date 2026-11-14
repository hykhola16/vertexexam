package `in`.vertexexam.core.sdui

import org.json.JSONObject

/** Strict, typed V4 projection. No routes, callbacks, scripts or scores cross this boundary. */
data class PresentationMedia(val id: Int, val sha256: String, val bytes: Int,
                             val width: Int, val height: Int, val mime: String)
data class PresentationVisibility(val audience: String, val device: String, val language: String)
data class ScreenPresentation(
    val screenId: String, val mode: String,
    val titleHi: String, val titleEn: String, val subtitleHi: String, val subtitleEn: String,
    val accent: String, val density: String, val widgets: List<PresentationWidget>
)
data class PresentationWidget(
    val id: String, val visible: Boolean,
    val titleHi: String, val titleEn: String, val subtitleHi: String, val subtitleEn: String,
    val accent: String, val variant: String, val density: String, val align: String,
    val paddingDp: Int, val radiusDp: Int,
    val visibility: PresentationVisibility, val dataSource: String, val media: PresentationMedia?
)
data class PresentationBundle(val version: Long, val screens: Map<String, ScreenPresentation>)

object ScreenPresentationSchema {
    const val MAX_BYTES = 262144
    const val MIN_ANDROID_VERSION = 39
    const val CAPABILITY = "screen_widgets.v3"
    private val widgets: Map<String, Set<String>> = mapOf(
        "CENTER" to setOf("categories", "filters", "exam_cards", "help"),
        "MOCKS" to setOf("live_tests", "filters", "mock_cards", "premium_lock"),
        "RESULT" to setOf("score", "analysis", "chart", "actions"),
        "LEADERBOARD" to setOf("rank", "leaders", "filters"),
        "HISTORY" to setOf("attempts", "filters", "empty_state"),
        "WEAKNESS" to setOf("weak_topics", "evidence", "practice_cta"),
        "CONCEPT" to setOf("concept", "evidence", "learning_cta"),
        "PRACTICE" to setOf("mode_select", "subjects", "practice_cta"),
        "RECOVERY" to setOf("recovery_cards", "progress", "actions"),
        "REVISION" to setOf("due_items", "timeline", "progress"),
        "ANALYTICS" to setOf("metrics", "charts", "filters"),
        "BOOKMARKS" to setOf("bookmarked_questions", "filters", "empty_state"),
        "PROFILE" to setOf("profile_header", "statistics", "achievements"),
        "PLANS" to setOf("plan_cards", "benefits", "comparison"),
        "NOTIFICATIONS" to setOf("categories", "notification_cards", "empty_state"),
        "SETTINGS" to setOf("preferences", "help", "about")
    )
    val protectedScreens: Set<String> = setOf("WELCOME","LOGIN","REGISTER","OTP","FORGOT",
        "ADDRESS","ADDRESS_CHANGE","INSTRUCTIONS","PLAYER","REVIEW","EDIT_PROFILE")
    val supportedScreens: Set<String> = widgets.keys + protectedScreens
    private val accents = setOf("primary", "secondary", "teal", "indigo", "neutral")
    private val densities = setOf("compact", "balanced", "spacious")
    private val variants = setOf("card", "flat", "outlined", "filled")
    private val aligns = setOf("start", "center", "end")
    private val audiences = setOf("all", "free", "premium")
    private val devices = setOf("all", "compact", "expanded")
    private val languages = setOf("all", "hi", "en")
    private val sources = mapOf(
        "categories" to "exam_catalog", "exam_picker" to "exam_catalog", "exam_cards" to "exam_catalog",
        "active_mocks" to "mock_catalog", "live_tests" to "mock_catalog", "mock_cards" to "mock_catalog",
        "attempts" to "attempt_summary", "scores" to "attempt_summary", "score" to "attempt_summary",
        "weak_topics" to "weakness_summary", "evidence" to "weakness_summary", "concept" to "weakness_summary",
        "due_items" to "revision_summary", "timeline" to "revision_summary",
        "progress" to "progress_summary", "metrics" to "progress_summary", "charts" to "progress_summary",
        "plan_cards" to "plans_summary", "benefits" to "plans_summary",
        "bookmarked_questions" to "bookmark_summary", "leaders" to "leaderboard_summary",
        "notification_cards" to "notification_summary"
    )
    private val shaRegex = Regex("[a-f0-9]{64}")

    private fun keyNames(obj: JSONObject): Set<String> {
        val names = mutableSetOf<String>()
        val iterator = obj.keys()
        while (iterator.hasNext()) names += iterator.next()
        return names
    }
    private fun keys(obj: JSONObject, vararg expected: String) =
        require(keyNames(obj) == expected.toSet()) { "Unknown presentation keys" }
    private fun text(obj:JSONObject,key:String,max:Int):String {
        val value=obj.getString(key)
        require(value.length<=max && value.none { it.isISOControl() }) { "Invalid text" }
        return value
    }
    private fun choice(obj:JSONObject,key:String,valid:Set<String>):String {
        val value=obj.getString(key); require(value in valid) { "Unsupported token" }; return value
    }
    private fun even(obj:JSONObject,key:String):Int {
        val n=obj.getInt(key); require(n in 0..32 && n%2==0); return n
    }
    private fun media(widget:JSONObject):PresentationMedia? {
        if(widget.isNull("media"))return null
        val obj=widget.getJSONObject("media")
        keys(obj,"id","sha256","bytes","width","height","mime")
        val id=obj.getInt("id"); val sha=obj.getString("sha256")
        val bytes=obj.getInt("bytes"); val w=obj.getInt("width"); val h=obj.getInt("height")
        val mime=obj.getString("mime")
        require(id>0 && shaRegex.matches(sha) && bytes in 1..2097152 && w in 1..4096 && h in 1..4096
            && w.toLong()*h.toLong()<=16000000L && mime in setOf("image/jpeg","image/png","image/webp"))
        return PresentationMedia(id,sha,bytes,w,h,mime)
    }
    /** Both public immutable releases and one-time test projections use this parser. */
    fun parse(raw:String,appCode:Int):PresentationBundle {
        require(raw.toByteArray(Charsets.UTF_8).size in 1..MAX_BYTES)
        val root=JSONObject(raw)
        keys(root,"schemaVersion","releaseVersion","minAppVersionCode","screens")
        require(root.getInt("schemaVersion")==4 && appCode>=MIN_ANDROID_VERSION &&
            root.getInt("minAppVersionCode")==MIN_ANDROID_VERSION)
        val version=root.getLong("releaseVersion");require(version>0)
        val items=root.getJSONObject("screens");require(items.length() in 1..27)
        val screens=mutableMapOf<String,ScreenPresentation>()
        for(id in keyNames(items)) {
            require(id in supportedScreens)
            val doc=items.getJSONObject(id)
            keys(doc,"screenId","mode","settings","widgets","sourceDraftRevision")
            require(doc.getString("screenId")==id && doc.getInt("sourceDraftRevision")>=1)
            val mode=doc.getString("mode")
            require(mode==if(id in protectedScreens)"protected" else "widgets")
            val settings=doc.getJSONObject("settings")
            if(mode=="protected")keys(settings,"accent","layoutPreset")
            else keys(settings,"titleHi","titleEn","subtitleHi","subtitleEn","accent","layoutPreset")
            val accent=choice(settings,"accent",accents)
            val density=choice(settings,"layoutPreset",densities)
            val view=doc.getJSONArray("widgets")
            if(mode=="protected")require(view.length()==0)
            else require(view.length()==widgets[id]!!.size)
            val seen=mutableSetOf<String>()
            val cards=(0 until view.length()).map { i ->
                val widget=view.getJSONObject(i)
                keys(widget,"id","visible","content","style","visibilityRule","dataSource","media")
                val wid=widget.getString("id")
                require(wid in widgets[id]!! && seen.add(wid))
                val content=widget.getJSONObject("content")
                keys(content,"titleHi","titleEn","subtitleHi","subtitleEn")
                val style=widget.getJSONObject("style")
                keys(style,"variant","accent","density","align","paddingDp","radiusDp")
                val rules=widget.getJSONObject("visibilityRule")
                keys(rules,"audience","device","language")
                val visible=widget.getBoolean("visible")
                val src=widget.getString("dataSource")
                require(src=="sample" || src==sources[wid]) { "Unapproved data binding" }
                PresentationWidget(wid,visible,text(content,"titleHi",100),text(content,"titleEn",100),
                    text(content,"subtitleHi",180),text(content,"subtitleEn",180),
                    choice(style,"accent",accents),choice(style,"variant",variants),
                    choice(style,"density",densities),choice(style,"align",aligns),
                    even(style,"paddingDp"),even(style,"radiusDp"),
                    PresentationVisibility(choice(rules,"audience",audiences),choice(rules,"device",devices),
                        choice(rules,"language",languages)),src,media(widget))
            }
            screens[id]=ScreenPresentation(id,mode,
                if(mode=="protected")"" else text(settings,"titleHi",100),
                if(mode=="protected")"" else text(settings,"titleEn",100),
                if(mode=="protected")"" else text(settings,"subtitleHi",180),
                if(mode=="protected")"" else text(settings,"subtitleEn",180),accent,density,cards)
        }
        return PresentationBundle(version,screens)
    }
}
