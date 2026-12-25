package `in`.vertexexam.app.security

import android.content.Context
import dagger.hilt.android.qualifiers.ApplicationContext
import javax.inject.Inject
import javax.inject.Singleton

@Singleton class UiPreferences @Inject constructor(@ApplicationContext context:Context) {
    private val settings=context.getSharedPreferences("vertex_ui_only",Context.MODE_PRIVATE)
    fun locale():String=if(settings.getString("locale","hi")=="en")"en" else "hi"
    fun saveLocale(value:String) {settings.edit().putString("locale",if(value=="en")"en" else "hi").apply()}
    fun theme():String=settings.getString("theme","system")?.takeIf{it in setOf("system","light","dark")}?:"system"
    fun saveTheme(value:String) {
        require(value in setOf("system","light","dark"))
        settings.edit().putString("theme",value).apply()
    }
}
