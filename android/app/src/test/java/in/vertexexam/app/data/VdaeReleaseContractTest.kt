package `in`.vertexexam.app.data

import org.json.JSONObject
import org.junit.Assert.*
import org.junit.Test

/** Executes on a real JVM with org.json; no emulator/network needed. */
class VdaeReleaseContractTest {
    private val caps = setOf("vertical_list.v1", "text.v1")
    private val document = """{"schemaVersion":1,"screenId":"HOME","revision":42,"minAppVersionCode":36,"requiredCapabilities":["vertical_list.v1","text.v1"],"layout":{"id":"root","type":"vertical_list","children":[{"id":"hi","type":"text","titleHi":"स्वागत","titleEn":"Welcome"}]}}"""
    private fun envelope(data: ByteArray): JSONObject {
        val digest = VdaeRemoteRepository.sha256(data)
        return JSONObject().put("ok", true).put("data", JSONObject().put("available", true)
            .put("schemaVersion", 1).put("releaseVersion", 42).put("screens", org.json.JSONArray()
                .put(JSONObject().put("screenId", "HOME")
                    .put("path", "/api/v2/app/screens/HOME?release=42").put("sha256", digest)
                    .put("bytes", data.size).put("minAppVersionCode", 36)
                    .put("requiredCapabilities", org.json.JSONArray().put("vertical_list.v1").put("text.v1")))))
    }
    private fun rejected(block: () -> Unit) {
        try { block(); fail("Expected contract rejection") } catch (_: IllegalArgumentException) { }
    }
    @Test fun approvedImmutableHomeIsVerified() {
        val raw = document.toByteArray(Charsets.UTF_8)
        val offer = VdaeReleaseContract.manifest(envelope(raw),36,caps)!!
        assertEquals(42L,VdaeReleaseContract.verify(offer,raw,36).revision)
    }
    @Test fun rejectsDifferentOriginOrPathEvenWithValidHash() {
        val raw = document.toByteArray(Charsets.UTF_8)
        val env=envelope(raw)
        env.getJSONObject("data").getJSONArray("screens").getJSONObject(0)
            .put("path","https://evil.example/config")
        rejected {VdaeReleaseContract.manifest(env,36,caps)}
    }
    @Test fun rejectsTamperedBytes() {
        val raw=document.toByteArray(Charsets.UTF_8)
        val offer=VdaeReleaseContract.manifest(envelope(raw),36,caps)!!
        rejected {VdaeReleaseContract.verify(offer,raw+byteArrayOf(1),36)}
    }
    @Test fun rejectsHeaderMismatch() {
        val raw=document.toByteArray(Charsets.UTF_8)
        val offer=VdaeReleaseContract.manifest(envelope(raw),36,caps)!!
        rejected {VdaeReleaseContract.verify(offer,raw,36,"0".repeat(64))}
    }
    @Test fun rejectsUnsupportedClientAndCapabilities() {
        val raw=document.toByteArray(Charsets.UTF_8)
        rejected {VdaeReleaseContract.manifest(envelope(raw),35,caps)}
        rejected {VdaeReleaseContract.manifest(envelope(raw),36,setOf("text.v1"))}
    }
    @Test fun explicitUnavailableFallsBackToBundled() {
        val env=JSONObject().put("ok",true).put("data",JSONObject().put("available",false))
        assertNull(VdaeReleaseContract.manifest(env,36,caps))
    }
}
