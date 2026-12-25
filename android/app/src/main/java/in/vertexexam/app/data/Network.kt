package `in`.vertexexam.app.data

import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.app.security.TokenVault
import android.content.Context
import androidx.room.Dao
import androidx.room.Database
import androidx.room.Entity
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.PrimaryKey
import androidx.room.Query
import androidx.room.Room
import androidx.room.RoomDatabase
import androidx.room.migration.Migration
import androidx.sqlite.db.SupportSQLiteDatabase
import androidx.room.withTransaction
import okhttp3.MediaType.Companion.toMediaType
import dagger.Module
import dagger.Provides
import dagger.hilt.InstallIn
import dagger.hilt.components.SingletonComponent
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.ResponseBody
import okhttp3.MultipartBody
import org.json.JSONArray
import org.json.JSONObject
import retrofit2.Response
import retrofit2.Retrofit
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.PUT
import retrofit2.http.Url
import java.util.concurrent.TimeUnit
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import javax.inject.Singleton

interface VertexApi {
    @GET suspend fun get(@Url url: String): Response<ResponseBody>
    @POST suspend fun post(@Url url: String, @Body data: okhttp3.RequestBody): Response<ResponseBody>
    @PUT suspend fun put(@Url url: String, @Body data: okhttp3.RequestBody): Response<ResponseBody>
    @PATCH suspend fun patch(@Url url: String, @Body data: okhttp3.RequestBody): Response<ResponseBody>
    @DELETE suspend fun delete(@Url url: String): Response<ResponseBody>
}

class ApiError(val httpStatus: Int, val code: String, val recoverable: Boolean = false,
               val current: JSONObject? = null, val validation: JSONObject = JSONObject(), val shortage: JSONObject=JSONObject(),
               val serverMessage: String? = null) : Exception("$code (HTTP $httpStatus)") {
    val userMessage:String get() {
        val fields=validation.keys().asSequence().mapNotNull {field ->
            val value=validation.optJSONArray(field)?.optString(0)
                ?: validation.optString(field).takeIf{it.isNotBlank()}
            value?.let{"$field: $it"}
        }.take(2).toList()
        return if(fields.isNotEmpty())fields.joinToString(" • ")
            else if(shortage.length()>0)"Question pool पर्याप्त नहीं है: ${shortage.toString().take(150)}"
            else if(recoverable)"Server response बदल गया। Refresh करके फिर प्रयास करें ($code)."
            else serverMessage?.takeIf{it.isNotBlank()}?.take(180) ?: "$code (HTTP $httpStatus)"
    }
}

/** No arbitrary URLs, client-side scoring, or unauthenticated media shortcuts. */
@Singleton
class ApiClient @javax.inject.Inject constructor(private val api: VertexApi) {
    private fun path(value: String): String {
        require(value.matches(Regex("[a-zA-Z0-9_/?&=.%+\\-]+")) && !value.contains("..") && !value.contains("//")) {
            "Only relative allow-listed API paths are accepted"
        }
        return value
    }
    private fun body(data: JSONObject) = data.toString().toRequestBody("application/json; charset=utf-8".toMediaType())
    private suspend fun read(response: Response<ResponseBody>): JSONObject {
        val json = try { JSONObject(response.body()?.string() ?: response.errorBody()?.string() ?: "{}") }
            catch (_: Exception) { JSONObject() }
        if (!response.isSuccessful || !json.optBoolean("ok",false)) {
            throw ApiError(response.code(), json.optString("error", "REQUEST_FAILED"),
                json.optBoolean("recoverable",false),json.optJSONObject("current"),
                json.optJSONObject("errors") ?: JSONObject(),
                json.optJSONObject("shortage") ?: JSONObject(),json.optString("message"))
        }
        return json
    }
    suspend fun get(path: String) = read(api.get(path(path)))
    suspend fun post(path: String, json: JSONObject = JSONObject()) = read(api.post(path(path),body(json)))
    suspend fun put(path: String, json: JSONObject) = read(api.put(path(path),body(json)))
    suspend fun patch(path: String, json: JSONObject) = read(api.patch(path(path),body(json)))
    suspend fun delete(path: String) = read(api.delete(path(path)))
    suspend fun upload(path:String,bytes:ByteArray):JSONObject = read(api.post(path(path),
        MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart("avatar","avatar.jpg",bytes.toRequestBody("image/jpeg".toMediaType())).build()))
    suspend fun media(path: String): ByteArray = withContext(Dispatchers.IO) {
        val r=api.get(path(path))
        if(!r.isSuccessful)throw ApiError(r.code(),"PRIVATE_MEDIA_NOT_AVAILABLE")
        val type=r.headers()["Content-Type"].orEmpty().substringBefore(';').lowercase()
        if(type !in listOf("image/png","image/jpeg","image/webp"))throw IllegalStateException("Unsupported media type")
        val stream=r.body()?.byteStream() ?: throw IllegalStateException("Empty private media")
        val bytes=java.io.ByteArrayOutputStream()
        stream.use { input ->
            val chunk=ByteArray(8192)
            while(true){
                val read=input.read(chunk)
                if(read<0)break
                if(bytes.size()+read>8_388_608)throw IllegalStateException("Media exceeds 8 MB")
                bytes.write(chunk,0,read)
            }
        }
        bytes.toByteArray().also {if(it.isEmpty())throw IllegalStateException("Empty private media")}
    }
}

fun JSONObject.dataObj(): JSONObject = optJSONObject("data") ?: JSONObject()
fun JSONObject.dataList(): JSONArray = optJSONArray("data") ?: dataObj().optJSONArray("data") ?: JSONArray()
fun JSONObject.string(key: String) = optString(key, "").takeUnless { it == "null" }.orEmpty()
fun JSONObject.long(key: String) = optLong(key,0L)
fun JSONObject.obj(key: String): JSONObject = optJSONObject(key) ?: JSONObject()
fun JSONObject.array(key: String): JSONArray = optJSONArray(key) ?: JSONArray()
fun JSONArray.objects(): List<JSONObject> = (0 until length()).mapNotNull { optJSONObject(it) }
fun json(vararg fields: Pair<String, Any?>): JSONObject = JSONObject().apply {
    fields.forEach { (k,v) -> put(k, v ?: JSONObject.NULL) }
}

@Entity(tableName="exam_catalog")
data class ExamCache(@PrimaryKey val slug: String, val id: Long, val name: String,
                     val nameEn: String="",val nameHi: String="",val refreshedAt: Long){
    @field:androidx.room.Ignore var logoId:Int=0
    @field:androidx.room.Ignore var catalogVersion:String="—"
    fun localizedName(locale:String):String = if(locale=="en") nameEn.ifBlank{nameHi}.ifBlank{name}
        else nameHi.ifBlank{nameEn}.ifBlank{name}
}
data class RegistrationExam(val slug:String,val id:Long,val nameEn:String,val nameHi:String,
                            val selectable:Boolean,val availability:String){
    fun localizedName(locale:String):String = if(locale=="en") nameEn.ifBlank{nameHi}.ifBlank{slug}
        else nameHi.ifBlank{nameEn}.ifBlank{slug}
}
@Dao interface ExamDao {
    @Query("SELECT * FROM exam_catalog ORDER BY name") suspend fun all(): List<ExamCache>
    @Insert(onConflict=OnConflictStrategy.REPLACE) suspend fun put(data: List<ExamCache>)
    @Query("DELETE FROM exam_catalog") suspend fun clear()
}
@Database(entities=[ExamCache::class],version=2,exportSchema=false)
abstract class VertexDb:RoomDatabase(){abstract fun exams():ExamDao}

@Singleton class CatalogRepository @javax.inject.Inject constructor(private val api: ApiClient,private val db: VertexDb) {
    suspend fun refresh():List<ExamCache> {
        val items=api.get("exams").dataList().objects().mapNotNull { e ->
            val slug=e.string("slug")
            val en=e.string("name_en").trim()
            val hi=e.string("name_hi").trim()
            if(slug.isBlank()) null else ExamCache(slug,e.long("id"),en.ifBlank{hi},en,hi,System.currentTimeMillis()).also {
                it.logoId=e.optInt("logo_id",0)
                it.catalogVersion=e.optString("version","—")
            }
        }
        // Atomic swap: no observable empty catalog between DELETE and INSERT.
        db.withTransaction {db.exams().clear();db.exams().put(items)}
        return items
    }
    suspend fun registration():List<RegistrationExam> = api.get("exams/registration-catalog").dataList().objects().mapNotNull { e ->
        val slug=e.string("slug")
        if(slug.isBlank()) null else RegistrationExam(slug,e.long("id"),e.string("name_en"),e.string("name_hi"),
            e.optBoolean("selectable",false),e.string("availability"))
    }
    suspend fun cached()=db.exams().all()
}

@Module @InstallIn(SingletonComponent::class)
object NativeModule {
    private val catalogMigration1To2=object:Migration(1,2){
        override fun migrate(db:SupportSQLiteDatabase){
            db.execSQL("ALTER TABLE exam_catalog ADD COLUMN nameEn TEXT NOT NULL DEFAULT ''")
            db.execSQL("ALTER TABLE exam_catalog ADD COLUMN nameHi TEXT NOT NULL DEFAULT ''")
        }
    }
    @Provides @Singleton fun http(vault:TokenVault):OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(15,TimeUnit.SECONDS).readTimeout(35,TimeUnit.SECONDS)
        .followRedirects(false).followSslRedirects(false)
        .addInterceptor(Interceptor { chain ->
            val builder=chain.request().newBuilder()
                .header("Accept","application/json")
                .header("X-Requested-With","XMLHttpRequest")
            vault.read()?.let { builder.header("Authorization","Bearer $it") }
            chain.proceed(builder.build())
        }).build()
    @Provides @Singleton fun retrofit(http:OkHttpClient):VertexApi = Retrofit.Builder()
        .baseUrl(BuildConfig.API_BASE_URL).client(http).build().create(VertexApi::class.java)
    @Provides @Singleton fun db(@dagger.hilt.android.qualifiers.ApplicationContext context:Context):VertexDb =
        Room.databaseBuilder(context,VertexDb::class.java,"vertex_catalog_public.db")
            .addMigrations(catalogMigration1To2).build()
}
