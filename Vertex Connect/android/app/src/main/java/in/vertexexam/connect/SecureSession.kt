package `in`.vertexexam.connect

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

internal class SecureSession(context: Context) {
    private val prefs = context.getSharedPreferences("vertex_connect_session", Context.MODE_PRIVATE)
    private val alias = "vertex_connect_operator_v1"
    private fun key(): SecretKey {
        val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (store.getKey(alias, null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").apply {
            init(KeyGenParameterSpec.Builder(alias, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).build())
        }.generateKey()
    }
    fun save(token: String) {
        val cipher = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, key()) }
        val value = Base64.encodeToString(cipher.iv + cipher.doFinal(token.toByteArray(Charsets.UTF_8)), Base64.NO_WRAP)
        check(prefs.edit().putString("cipher", value).commit())
    }
    fun load(): String = runCatching {
        val value = Base64.decode(prefs.getString("cipher", "").orEmpty(), Base64.NO_WRAP)
        if (value.size <= 12) return ""
        val cipher = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, value.copyOfRange(0, 12))) }
        cipher.doFinal(value.copyOfRange(12, value.size)).toString(Charsets.UTF_8)
    }.getOrDefault("")
    fun clear() { prefs.edit().clear().commit(); runCatching { KeyStore.getInstance("AndroidKeyStore").apply { load(null); deleteEntry(alias) } } }
}
