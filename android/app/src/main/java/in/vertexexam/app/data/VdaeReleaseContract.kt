package `in`.vertexexam.app.data

import `in`.vertexexam.core.sdui.SduiSchema
import `in`.vertexexam.core.sdui.UiScreen
import org.json.JSONObject

/** Pure, unit-testable manifest/document boundary. No remote routes or code can be executed. */
object VdaeReleaseContract {
    data class Offer(val version: Long, val sha: String, val bytes: Int,
                     val minAppCode: Int, val capabilities: Set<String>)

    /** Null means server explicitly has no compatible published layout. */
    fun manifest(root: JSONObject, appCode: Int, supported: Set<String>): Offer? {
        require(root.optBoolean("ok", false)) { "Invalid manifest envelope" }
        val body = root.getJSONObject("data")
        if (!body.getBoolean("available")) return null
        require(body.getInt("schemaVersion") == 1) { "Unsupported schema" }
        val version = body.getLong("releaseVersion")
        require(version > 0) { "Invalid release version" }
        val screens = body.getJSONArray("screens")
        require(screens.length() == 1) { "HOME-only pilot" }
        val home = screens.getJSONObject(0)
        require(home.getString("screenId") == "HOME") { "Unknown screen" }
        val path = home.getString("path")
        require(path == "/api/v2/app/screens/HOME?release=$version") { "Unapproved manifest route" }
        val digest = home.getString("sha256")
        val size = home.getInt("bytes")
        require(digest.matches(Regex("[0-9a-f]{64}"))) { "Invalid SHA-256" }
        require(size in 1..SduiSchema.MAX_BYTES) { "Oversized screen" }
        val min = home.getInt("minAppVersionCode")
        require(min in 1..appCode) { "Client incompatible" }
        val jsonCaps = home.getJSONArray("requiredCapabilities")
        val caps = (0 until jsonCaps.length()).map { jsonCaps.getString(it) }
        require(caps.isNotEmpty() && caps.size <= 20 && caps.size == caps.toSet().size &&
            supported.containsAll(caps)) { "Unsupported capabilities" }
        return Offer(version, digest, size, min, caps.toSet())
    }

    fun verify(offer: Offer, raw: ByteArray, appCode: Int, declaredHash: String? = null): UiScreen {
        require(raw.size == offer.bytes) { "Incorrect byte length" }
        require(VdaeRemoteRepository.sha256(raw) == offer.sha) { "SHA mismatch" }
        require(declaredHash == null || declaredHash == offer.sha) { "Header SHA mismatch" }
        val parsed = SduiSchema.parse(String(raw, Charsets.UTF_8), "HOME", appCode)
        require(parsed.revision == offer.version && parsed.minAppVersionCode == offer.minAppCode &&
            parsed.requiredCapabilities == offer.capabilities) { "Manifest/document mismatch" }
        return parsed
    }
}
