package `in`.vertexexam.app.security

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import org.json.JSONObject
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Encrypted, device-only UNSUBMITTED answer selection draft.
 * A draft is NEVER a scored response or proof of server submission.
 * It can only be restored for the same authenticated user, session and question position.
 */
@Singleton
class ResponseDraftVault @Inject constructor(
    @dagger.hilt.android.qualifiers.ApplicationContext context:Context
) {
    private val prefs=context.getSharedPreferences("vertex_unsubmitted_draft",Context.MODE_PRIVATE)
    private val alias="vertexexam_v2_unsent_response"
    private fun key():SecretKey {
        val store=KeyStore.getInstance("AndroidKeyStore").apply{load(null)}
        (store.getKey(alias,null) as? SecretKey)?.let{return it}
        val generator=KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES,"AndroidKeyStore")
        generator.init(KeyGenParameterSpec.Builder(alias,
            KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256).build())
        return generator.generateKey()
    }
    @Synchronized fun save(userId:Long,kind:String,sessionId:Long,position:Int,label:String?,marked:Boolean) {
        if(userId<=0 || sessionId<=0 || position<=0)return
        val data=JSONObject().apply{
            put("user_id",userId);put("kind",kind);put("session_id",sessionId)
            put("position",position);put("selected_label",label ?: JSONObject.NULL)
            put("marked",marked)
        }
        val cipher=Cipher.getInstance("AES/GCM/NoPadding")
        cipher.init(Cipher.ENCRYPT_MODE,key())
        val encrypted=cipher.doFinal(data.toString().toByteArray(Charsets.UTF_8))
        // commit() so a sudden process kill does not lose a recently selected option.
        prefs.edit().putString("iv",Base64.encodeToString(cipher.iv,Base64.NO_WRAP))
            .putString("data",Base64.encodeToString(encrypted,Base64.NO_WRAP)).commit()
    }
    @Synchronized fun restore(userId:Long,kind:String,sessionId:Long,position:Int):JSONObject? {
        val iv=prefs.getString("iv",null) ?: return null
        val value=prefs.getString("data",null) ?: return null
        return try {
            val cipher=Cipher.getInstance("AES/GCM/NoPadding")
            cipher.init(Cipher.DECRYPT_MODE,key(),GCMParameterSpec(128,Base64.decode(iv,Base64.NO_WRAP)))
            val draft=JSONObject(String(cipher.doFinal(Base64.decode(value,Base64.NO_WRAP)),Charsets.UTF_8))
            if(draft.optLong("user_id")==userId && draft.optString("kind")==kind &&
                draft.optLong("session_id")==sessionId && draft.optInt("position")==position) draft else null
        } catch(_:Exception){clear();null}
    }
    @Synchronized fun clear(){prefs.edit().clear().commit()}
}
