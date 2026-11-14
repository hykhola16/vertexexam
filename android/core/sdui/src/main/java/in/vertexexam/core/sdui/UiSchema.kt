package `in`.vertexexam.core.sdui

import org.json.JSONObject

/** This module reads declarative presentation only; no executable code, endpoints or scoring. */
sealed interface UiNode { val id: String
    data class VerticalList(override val id: String, val children: List<UiNode>) : UiNode
    data class Section(override val id: String, val titleHi: String, val titleEn: String,
                       val children: List<UiNode>) : UiNode
    data class Hero(override val id: String, val titleHi: String, val titleEn: String,
                    val subtitleHi: String, val subtitleEn: String) : UiNode
    data class TextLine(override val id: String, val titleHi: String, val titleEn: String) : UiNode
    data class ExamCard(override val id: String, val titleHi: String, val titleEn: String,
                        val subtitleHi: String, val subtitleEn: String, val action: UiAction.Navigate) : UiNode
    data class NativeSlot(override val id: String, val slot: String) : UiNode
    data class Divider(override val id: String) : UiNode
    data class Spacer(override val id: String, val heightDp: Int) : UiNode
}

sealed interface UiAction {
    // Navigation to a safe, already-compiled destination, NEVER invoke arbitrary methods.
    data class Navigate(val route: String) : UiAction
}

data class UiScreen(
    val schemaVersion: Int, val screenId: String, val revision: Long,
    val minAppVersionCode: Int, val requiredCapabilities: Set<String>, val layout: UiNode.VerticalList
)

class SduiRejected(message: String) : IllegalArgumentException(message)

/** Fail closed on corrupt/untrusted JSON BEFORE a tree is passed to Compose. */
object SduiSchema {
    const val MAX_BYTES = 131_072
    const val MAX_NODES = 96
    const val MAX_DEPTH = 7
    private val supportedCapabilities = setOf(
        "vertical_list.v1", "section.v1", "hero.v1", "text.v1", "exam_card.v1",
        "native_slot.v1", "divider.v1", "spacer.v1", "navigate.v1")
    // Security-sensitive player/auth/payment navigation is not controllable by UI JSON.
    private val allowedDestinations = setOf(
        "HOME", "CENTER", "MOCKS", "WEAKNESS", "PRACTICE", "RECOVERY", "REVISION",
        "ANALYTICS", "HISTORY", "BOOKMARKS", "PROFILE", "NOTIFICATIONS", "SETTINGS", "PLANS")
    private val approvedNativeSlots = setOf(
        "home_exam_picker", "home_active_mocks", "home_continue_learning", "home_learning_tools")
    private val ids = Regex("[A-Za-z][A-Za-z0-9_-]{0,63}")

    fun parse(raw: String, expectedScreenId: String, runningAppVersionCode: Int): UiScreen {
        if(raw.toByteArray(Charsets.UTF_8).size > MAX_BYTES) throw SduiRejected("Oversize document")
        val root = try { JSONObject(raw) } catch (_: Exception) { throw SduiRejected("Invalid JSON") }
        if(root.optInt("schemaVersion", -1) != 1) throw SduiRejected("Unknown schema")
        val screen = root.optString("screenId")
        if(screen != expectedScreenId || screen != "HOME") throw SduiRejected("Unexpected screen")
        val revision = root.optLong("revision", -1)
        if(revision < 1L) throw SduiRejected("Invalid revision")
        val minCode = root.optInt("minAppVersionCode", -1)
        if(minCode < 1 || minCode > runningAppVersionCode) throw SduiRejected("App too old")
        val capsJson = root.optJSONArray("requiredCapabilities") ?: throw SduiRejected("Missing capabilities")
        if(capsJson.length() > 20) throw SduiRejected("Too many capabilities")
        val caps = (0 until capsJson.length()).map { capsJson.optString(it, "") }.toSet()
        if(!supportedCapabilities.containsAll(caps)) throw SduiRejected("Unsupported capability")
        val seen = mutableSetOf<String>()
        var count = 0
        fun localized(o: JSONObject, key: String) : String {
            val s = o.optString(key, "").trim()
            if(s.length > 180 || s.any { it.isISOControl() && it != '\n' }) throw SduiRejected("Unsafe label")
            return s
        }
        fun parseNode(o: JSONObject, depth: Int): UiNode {
            if(depth > MAX_DEPTH) throw SduiRejected("Excessive depth")
            count++
            if(count > MAX_NODES) throw SduiRejected("Too many components")
            val id = o.optString("id", "")
            if(!ids.matches(id) || !seen.add(id)) throw SduiRejected("Duplicate or invalid node id")
            val type = o.optString("type", "")
            fun children(): List<UiNode> {
                val array = o.optJSONArray("children") ?: throw SduiRejected("Missing children")
                return (0 until array.length()).map { index ->
                    val item = array.optJSONObject(index) ?: throw SduiRejected("Invalid child")
                    parseNode(item, depth + 1)
                }
            }
            fun hi() = localized(o, "titleHi")
            fun en() = localized(o, "titleEn")
            fun subHi() = localized(o, "subtitleHi")
            fun subEn() = localized(o, "subtitleEn")
            val node = when(type) {
                "vertical_list" -> UiNode.VerticalList(id, children())
                "section" -> UiNode.Section(id, hi(), en(), children())
                "hero" -> UiNode.Hero(id, hi(), en(), subHi(), subEn())
                "text" -> UiNode.TextLine(id, hi(), en())
                "exam_card" -> {
                    val action = o.optJSONObject("action") ?: throw SduiRejected("Missing action")
                    if(action.optString("type") != "navigate") throw SduiRejected("Unknown action")
                    val route = action.optString("route", "")
                    if(route !in allowedDestinations) throw SduiRejected("Forbidden route")
                    UiNode.ExamCard(id, hi(), en(), subHi(), subEn(), UiAction.Navigate(route))
                }
                "native_slot" -> {
                    val slot = o.optString("slot", "")
                    if(slot !in approvedNativeSlots) throw SduiRejected("Unknown native slot")
                    UiNode.NativeSlot(id, slot)
                }
                "divider" -> UiNode.Divider(id)
                "spacer" -> {
                    val height = o.optInt("heightDp", -1)
                    if(height !in 0..64) throw SduiRejected("Invalid spacer height")
                    UiNode.Spacer(id, height)
                }
                else -> throw SduiRejected("Unknown component")
            }
            val necessary = "${type}.v1"
            if(necessary !in caps) throw SduiRejected("Undeclared component capability")
            if(node is UiNode.ExamCard && "navigate.v1" !in caps) throw SduiRejected("Undeclared action capability")
            return node
        }
        val layout = root.optJSONObject("layout") ?: throw SduiRejected("Missing layout")
        val parsed = parseNode(layout, 0)
        if(parsed !is UiNode.VerticalList) throw SduiRejected("Wrong root component")
        return UiScreen(1, screen, revision, minCode, caps, parsed)
    }
}
