package `in`.vertexexam.app.ui

import `in`.vertexexam.app.data.*
import `in`.vertexexam.app.security.TokenVault
import `in`.vertexexam.app.security.UiPreferences
import `in`.vertexexam.app.security.ResponseDraftVault
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.Job
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID
import javax.inject.Inject

enum class Page(val title:String) {
    WELCOME("शुरू करें"), LOGIN("Login"), REGISTER("Registration"), OTP("OTP Verification"), FORGOT("Password Reset"),
    ADDRESS("Complete Address"), ADDRESS_CHANGE("Change Address"), HOME("Home"), CENTER("Test Center"), MOCKS("Mock Tests"), INSTRUCTIONS("Instructions"), PLAYER("Test Player"),
    RESULT("Mock Result"), REVIEW("Answer Review"), LEADERBOARD("Live Leaderboard"), HISTORY("Test History"),
    WEAKNESS("Weakness"), CONCEPT("Weak Concept"), PRACTICE("Smart Practice"), RECOVERY("Recovery"), REVISION("Smart Revision"),
    ANALYTICS("Performance"), BOOKMARKS("My Bookmarks"), PROFILE("Profile"), EDIT_PROFILE("Edit Profile"), PLANS("Plans & Billing"),
    NOTIFICATIONS("Notifications"), SETTINGS("Settings & Help")
}

data class NativeUiState(
    val signedIn:Boolean=false, val addressComplete:Boolean=false, val busy:Boolean=false, val error:String?=null, val info:String?=null,
    val locale:String="hi",
    val examSlug:String="",val examName:String="",val examId:Long=0,
    val exams:List<ExamCache> = emptyList(), val registrationExams:List<RegistrationExam> = emptyList(),
    val subjects:List<JSONObject> = emptyList(), val topics:List<JSONObject> = emptyList(),
    val mockFilter:String="", val activeMocks:List<JSONObject> = emptyList(),
    val payload:JSONObject=JSONObject(), val me:JSONObject=JSONObject(),
    val addressDistricts:List<JSONObject> = emptyList(),val addressBlocks:List<JSONObject> = emptyList(),
    val addressVillages:List<JSONObject> = emptyList(),
    val addressChangePending:Boolean=false,val savedAddress:JSONObject=JSONObject(),
    val session:JSONObject=JSONObject(), val question:JSONObject=JSONObject(),
    val sessionKind:SessionKind=SessionKind.MOCK, val selectedMock:JSONObject=JSONObject(),
    val position:Int=1, val choice:String?=null, val marked:Boolean=false,
    val dirty:Boolean=false, val pendingSaveKey:String?=null,
    val reviewPosition:Int=1, val review:JSONObject=JSONObject(),
    val reviewPositions:List<Int> = emptyList(), val reviewLimited:Boolean=false,
    val feedback:JSONObject=JSONObject(),val premiumAccess:Boolean=false, val bookmarkSaved:Boolean=false, val bookmarkRows:List<JSONObject> = emptyList(),
    val selectedConcept:Long=0, val questionImages:Map<Long,ByteArray> = emptyMap(),
    val otpChallenge:String="",val otpPhone:String="",val otpPurpose:String="",
    val accessTokenPresent:Boolean=false,
    val currentPage:Page=Page.WELCOME, val pagePayloads:Map<Page,JSONObject> = emptyMap(),
    val reviewImages:Map<Long,ByteArray> = emptyMap(),
    val practiceHistory:List<JSONObject> = emptyList(), val recoveryActive:JSONObject=JSONObject(),
    val practiceModePreset:String?=null, val practiceConceptId:Long=0L,
    val historyRows:List<JSONObject> = emptyList(), val nextHistoryPage:Int?=null,
    val resultRows:List<JSONObject> = emptyList(), val showResultHistory:Boolean=false,
    val supportTickets:List<JSONObject> = emptyList(), val accountSessions:List<JSONObject> = emptyList(),
    val leaderboardRows:List<JSONObject> = emptyList(), val nextLeaderboardPage:Int?=null,
    val otpResendAfter:Long=0L, val themeMode:String="system"
)

@HiltViewModel
class NativeViewModel @Inject constructor(private val api:ApiClient,private val catalog:CatalogRepository,
                                          private val vault:TokenVault,private val preferences:UiPreferences,
                                          private val drafts:ResponseDraftVault):ViewModel() {
    private val _ui=MutableStateFlow(NativeUiState())
    val ui=_ui.asStateFlow()
    private var sequenceFloor=0
    private val sessionWrite=Mutex()
    private var requestsInFlight=0
    private var pageEpoch=0L
    private var pageJob:Job?=null
    /** Navigation identity changes synchronously; old page responses cannot become current UI data. */
    fun onPage(page:Page) {
        pageEpoch++
        pageJob?.cancel()
        set { it.copy(currentPage=page,payload=it.pagePayloads[page] ?: JSONObject(),error=null,info=null) }
        pageJob=if(page==Page.REVIEW && sessionId()>0)openReviewLanding()
        else if(page !in setOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT,Page.ADDRESS) && _ui.value.addressComplete)load(page)
        else null
    }
    private fun storePage(page:Page,value:JSONObject) {
        set{st->st.copy(pagePayloads=st.pagePayloads + (page to value),
            payload=if(st.currentPage==page)value else st.payload)}
    }
    private fun clearPrivateState() {
        pageEpoch++
        pageJob?.cancel()
        drafts.clear()
        val old=_ui.value
        set { NativeUiState(exams=old.exams,registrationExams=old.registrationExams,locale=old.locale,themeMode=old.themeMode,currentPage=old.currentPage) }
    }
    private fun paginatorRows(container:JSONObject):List<JSONObject> =
        container.array("data").objects().ifEmpty {container.array("items").objects()}
    private fun nextPage(container:JSONObject):Int? {
        val current=container.optInt("current_page",1)
        val last=container.optInt("last_page",1)
        return if(current<last) current+1 else null
    }
    private fun set(change:(NativeUiState)->NativeUiState){_ui.value=change(_ui.value)}
    private fun task(run:suspend ()->Unit):Job = viewModelScope.launch {
        requestsInFlight++
        set {it.copy(busy=requestsInFlight>0,error=null,info=null)}
        try { run() }
        catch(e:CancellationException) { throw e }
        catch(e:ApiError) {
            if(e.httpStatus==401) {vault.clear();clearPrivateState()}
            else set {it.copy(error=e.userMessage)}
        } catch(e:Exception) { set{it.copy(error=e.localizedMessage?.take(180) ?: "Network unavailable. Retry safely.")} }
        finally { requestsInFlight=(requestsInFlight-1).coerceAtLeast(0);set{it.copy(busy=requestsInFlight>0)} }
    }
    fun setTheme(mode:String) {preferences.saveTheme(mode);set{it.copy(themeMode=mode)}}
    fun setLocale(locale:String){set{it.copy(locale=if(locale=="en")"en" else "hi")}}
    init {
        set{it.copy(themeMode=preferences.theme())}
        viewModelScope.launch {
            runCatching{catalog.cached()}.getOrNull()?.let{list->set{it.copy(exams=list)}}
            runCatching{catalog.registration()}.getOrNull()?.let{list->set{it.copy(registrationExams=list)}}
            if(vault.read()!=null) {
                task {
                    val me=api.get("auth/me").dataObj()
                    val chosen=me.array("exam_preferences").optString(0,"")
                    val locale=if(me.string("locale")=="en")"en" else "hi"
                    set{it.copy(signedIn=true,addressComplete=me.optBoolean("address_completed",false),
                        accessTokenPresent=true,me=me,locale=locale,examSlug=chosen)}
                    loadExams()
                }
            } else task{loadExams()}
        }
    }
    private suspend fun loadExams() {
        val items=catalog.refresh()
        set {it.copy(exams=items)}
        val slug=_ui.value.examSlug
        if(slug.isNotBlank())items.find{it.slug==slug}?.let{e->set{it.copy(
            examName=e.localizedName(it.locale),examId=e.id)}}
    }
    private var blockLoadEpoch=0
    private var villageLoadEpoch=0
    // Address completion blocks every private student API until accepted by the Laravel server.
    /** Existing verified address stays active until staff approve a change request. */
    fun loadStudentAddress()=task {
        val response=api.get("auth/address").dataObj()
        set{it.copy(savedAddress=response.optJSONObject("address") ?: JSONObject(),
            addressChangePending=response.optBoolean("change_pending",false))}
    }
    fun loadAddressDistricts()=task {
        val ds=api.get("gsm/districts").dataList().objects()
        set{it.copy(addressDistricts=ds,addressBlocks=emptyList(),addressVillages=emptyList())}
    }
    fun loadAddressBlocks(districtId:Long):Job {
        val epoch=++blockLoadEpoch
        ++villageLoadEpoch
        set{it.copy(addressBlocks=emptyList(),addressVillages=emptyList())}
        return task {
            require(districtId>0)
            val rows=api.get("gsm/blocks?district_id=$districtId").dataList().objects()
            if(epoch==blockLoadEpoch)set{it.copy(addressBlocks=rows,addressVillages=emptyList())}
        }
    }
    fun loadAddressVillages(blockId:Long):Job {
        val epoch=++villageLoadEpoch
        set{it.copy(addressVillages=emptyList())}
        return task {
            require(blockId>0)
            val rows=api.get("gsm/villages?block_id=$blockId").dataList().objects()
            if(epoch==villageLoadEpoch)set{it.copy(addressVillages=rows)}
        }
    }
    fun saveStudentAddress(area:String,districtId:Long,blockId:Long,groupId:Long,
                           city:String,sector:String,otherState:String,otherDistrict:String,done:()->Unit)=task {
        val payload=when(area){
            "haryana_village" -> {require(districtId>0&&blockId>0&&groupId>0){"District, Block और Village जरूरी हैं"}
                json("area" to area,"district_id" to districtId,"block_id" to blockId,"village_group_id" to groupId)}
            "haryana_urban" -> {require(districtId>0&&city.trim().isNotEmpty()){ "District and City required" }
                json("area" to area,"district_id" to districtId,"city" to city.trim(),"sector" to sector.trim())}
            "other" -> {require(otherState.isNotBlank()&&otherDistrict.isNotBlank()){ "State and District required" }
                json("area" to area,"other_state" to otherState.trim(),"other_district" to otherDistrict.trim())}
            else -> throw IllegalArgumentException("Invalid Address Area")
        }
        val response=api.post("auth/address",payload).dataObj()
        if(response.string("status")!="saved")throw IllegalStateException("Address needs review")
        val me=api.get("auth/me").dataObj()
        val completed=me.optBoolean("address_completed",false)
        if(!completed)throw IllegalStateException("Address save was not confirmed. Please retry.")
        set{it.copy(addressComplete=true,me=me,info="Address saved successfully")}
        done()
    }
    fun requestStudentAddressChange(area:String,districtId:Long,blockId:Long,groupId:Long,
        city:String,sector:String,otherState:String,otherDistrict:String,reason:String,done:()->Unit)=task {
        require(_ui.value.addressComplete){"Complete initial address first"}
        require(!_ui.value.addressChangePending){"Your earlier request is still under review"}
        val detail=reason.trim()
        require(detail.length in 5..500){"कम से कम 5 अक्षरों में पता बदलने का कारण लिखें"}
        val payload=when(area){
            "haryana_village" -> {require(districtId>0 && blockId>0 && groupId>0){"District, Block और Village जरूरी हैं"}
                json("area" to area,"district_id" to districtId,"block_id" to blockId,"village_group_id" to groupId)}
            "haryana_urban" -> {require(districtId>0 && city.isNotBlank()){ "District and City required" }
                json("area" to area,"district_id" to districtId,"city" to city.trim(),"sector" to sector.trim())}
            "other" -> {require(otherState.isNotBlank() && otherDistrict.isNotBlank()){ "State and District required" }
                json("area" to area,"other_state" to otherState.trim(),"other_district" to otherDistrict.trim())}
            else -> throw IllegalArgumentException("Invalid Address Area")
        }
        payload.put("reason",detail)
        val response=api.post("auth/address",payload).dataObj()
        if(response.string("status")!="pending_admin_approval")throw IllegalStateException("Request was not accepted")
        set{it.copy(addressChangePending=true,info="Address change pending Admin approval")}
        done()
    }
    fun refreshExams()=task{loadExams()}
    fun chooseMockType(type:String){
        require(type.isBlank() || type in listOf("full","subject","topic","expert","pyq","live"))
        set{it.copy(mockFilter=type,payload=JSONObject())}
    }
    fun refreshActiveMocks()=task {
        val rows=api.get("attempts?status=active").dataList().objects()
        val examId=_ui.value.examId
        set{it.copy(activeMocks=rows.filter{r->examId>0 && r.long("exam_id")==examId})}
    }
    fun refreshSubjects()=task {
        val slug=_ui.value.examSlug
        if(slug.isBlank())throw IllegalStateException("Choose exam first")
        val subjects=api.get("exams/$slug/subjects").dataList().objects()
        if(_ui.value.examSlug==slug)set{it.copy(subjects=subjects,topics=emptyList())}
    }
    fun refreshTopics(subjectId:Long)=task {
        require(subjectId>0)
        // Published syllabus includes Master -> Category. Practice `topic_id` is CATEGORY ID,
        // not the Master ID returned by the public /subjects/{code}/topics catalog.
        val slug=_ui.value.examSlug
        val syllabus=api.get("exams/$slug/syllabus").dataObj().obj("syllabus")
        val subject=syllabus.array("subjects").objects().firstOrNull{it.long("id")==subjectId}
        val items=subject?.array("masters")?.objects()?.flatMap{it.array("categories").objects()} ?: emptyList()
        if(_ui.value.examSlug==slug)set{it.copy(topics=items)}
    }

    fun chooseExam(e:ExamCache) = task {
        if(_ui.value.signedIn) {
            val result=api.put("auth/exam-preferences",json("exam_slug" to e.slug))
            set{it.copy(me=result.dataObj())}
        }
        drafts.clear()
        set{it.copy(examSlug=e.slug,examId=e.id,examName=e.localizedName(it.locale),payload=JSONObject(),
            pagePayloads=emptyMap(),subjects=emptyList(),topics=emptyList(),
            selectedConcept=0,selectedMock=JSONObject(),practiceHistory=emptyList(),
            recoveryActive=JSONObject(),activeMocks=emptyList())}
    }
    fun chooseRegistrationExam(e:RegistrationExam) {
        if(!e.selectable)return
        set{it.copy(examSlug=e.slug,examId=e.id,examName=e.localizedName(it.locale))}
    }
    fun load(page:Page):Job = task {
        val requestEpoch=pageEpoch
        if(page in listOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT))return@task
        if(!_ui.value.signedIn) {set{it.copy(error="Login करना आवश्यक है")};return@task}
        val slug=_ui.value.examSlug
        val examPages=setOf(Page.CENTER,Page.MOCKS,Page.WEAKNESS,Page.CONCEPT,
            Page.PRACTICE,Page.RECOVERY,Page.REVISION)
        if(page in examPages && slug.isBlank()){
            storePage(page,JSONObject());return@task
        }
        if(page==Page.INSTRUCTIONS && _ui.value.selectedMock.long("id")<=0){
            storePage(page,JSONObject());return@task
        }
        if(page in setOf(Page.PLAYER,Page.RESULT,Page.LEADERBOARD) &&
            (sessionId()<=0 || (page==Page.LEADERBOARD && _ui.value.sessionKind!=SessionKind.MOCK))){
            storePage(page,JSONObject());return@task
        }
        val p=when(page){
            Page.HOME -> "auth/me"
            Page.CENTER,Page.MOCKS -> if(slug.isNotBlank())"exams/$slug/mocks" +
                (if(page==Page.MOCKS && _ui.value.mockFilter.isNotBlank())"?type=${_ui.value.mockFilter}" else "") else "auth/me"
            Page.INSTRUCTIONS -> if(slug.isNotBlank()&&_ui.value.selectedMock.long("id")>0)
                "exams/$slug/mocks/${_ui.value.selectedMock.long("id")}/instructions" else "auth/me"
            Page.RESULT -> resultPath()
            Page.REVIEW -> reviewPath()
            Page.LEADERBOARD -> "attempts/${sessionId()}/leaderboard"
            Page.HISTORY -> "attempts"
            Page.WEAKNESS -> if(slug.isNotBlank())"exams/$slug/weakness" else "auth/me"
            Page.CONCEPT -> if(slug.isNotBlank()&&_ui.value.selectedConcept>0)"exams/$slug/weakness/concepts/${_ui.value.selectedConcept}" else "auth/me"
            Page.PRACTICE -> if(slug.isNotBlank())"exams/$slug/practice/modes" else "auth/me"
            Page.RECOVERY -> if(slug.isNotBlank())"exams/$slug/recovery" else "auth/me"
            Page.REVISION -> if(slug.isNotBlank())"exams/$slug/revision/due" else "auth/me"
            Page.ANALYTICS -> "student/analytics/progress" + (if(_ui.value.examId>0)"?exam_id=${_ui.value.examId}" else "")
            Page.PROFILE,Page.EDIT_PROFILE,Page.SETTINGS -> "auth/me"
            Page.BOOKMARKS -> "billing/entitlement"
            Page.NOTIFICATIONS -> "student/notifications"
            Page.PLANS -> "billing/entitlement" // Part 15: verified central premium access
            Page.PLAYER -> if(sessionId()>0)sessionStatePath() else "auth/me"
            else -> "auth/me"
        }
        // A submitted live exam may intentionally embargo scores until release.
        val payload=try {api.get(p).dataObjOrArray()}
        catch(e:ApiError) {
            if(page==Page.RESULT && e.httpStatus==423 && e.code=="RESULT_NOT_RELEASED")
                json("status" to "result_pending_release")
            else if(page==Page.LEADERBOARD && e.httpStatus==423 &&
                e.code in setOf("LEADERBOARD_NOT_PUBLISHED","LEADERBOARD_REPUBLISH_REQUIRED"))
                json("status" to "leaderboard_pending_release")
            else throw e
        }
        if(requestEpoch!=pageEpoch || _ui.value.currentPage!=page)return@task
        if(page in setOf(Page.MOCKS,Page.INSTRUCTIONS)) {
            val entitled=api.get("billing/entitlement").dataObj().optBoolean("premium",false)
            if(requestEpoch==pageEpoch && _ui.value.currentPage==page)set{it.copy(premiumAccess=entitled)}
        }
        if(page==Page.BOOKMARKS) {
            if(payload.optBoolean("premium")) {
                val bookmarks=api.get("student/bookmarks").dataObj()
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page){
                    storePage(page,bookmarks)
                    set{it.copy(bookmarkRows=paginatorRows(bookmarks))}
                }
            } else {
                storePage(page,json("premium" to false,"locked" to true))
                set{it.copy(bookmarkRows=emptyList())}
            }
            return@task
        }
        storePage(page,payload)
        when(page){
            Page.HOME,Page.PROFILE,Page.EDIT_PROFILE,Page.SETTINGS -> set{it.copy(
                me=payload,locale=if(payload.string("locale")=="en")"en" else "hi")}
            Page.REVIEW -> set{it.copy(review=payload,reviewImages=emptyMap())}
            Page.PLAYER -> {set{it.copy(session=payload)};fetchQuestionInternal()}
            Page.HISTORY -> {
                val paginator=payload
                set{it.copy(historyRows=paginatorRows(paginator),nextHistoryPage=nextPage(paginator))}
            }
            Page.LEADERBOARD -> {
                val paginator=payload.obj("entries")
                set{it.copy(leaderboardRows=paginatorRows(paginator),nextLeaderboardPage=nextPage(paginator))}
            }
            Page.PRACTICE -> {
                val history=api.get("student/practice/history").dataObj()
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)
                    set{it.copy(practiceHistory=paginatorRows(history))}
            }
            Page.RECOVERY -> {
                val active=api.get("exams/$slug/recovery/active").dataObj()
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)
                    set{it.copy(recoveryActive=active)}
            }
            else -> Unit
        }
    }
    fun passwordLogin(identifier:String,password:String,done:(Boolean)->Unit)=task{
        val answer=api.post("auth/login/password",json("identifier" to identifier.trim(),"password" to password,"device_name" to "Vertex Exam Kotlin"))
        done(signedIn(answer.dataObj()))
    }
    /** Returns the server-authoritative address state used for the immediate post-auth route. */
    private suspend fun signedIn(data:JSONObject):Boolean {
        val token=data.string("access_token")
        if(token.isBlank())throw IllegalStateException("Server did not issue an access token")
        vault.store(token)
        val me=api.get("auth/me").dataObj()
        val slug=me.array("exam_preferences").optString(0,"")
        val addressComplete=me.optBoolean("address_completed",false)
        val locale=if(me.string("locale")=="en")"en" else "hi"
        set{it.copy(signedIn=true,addressComplete=addressComplete,accessTokenPresent=true,
            me=me,locale=locale,examSlug=slug)}
        loadExams()
        return addressComplete
    }
    fun registerStart(name:String,phone:String,password:String,exam:String,locale:String,done:()->Unit)=task{
        val a=api.post("auth/register/start",json("name" to name,"phone" to phone,"password" to password,
            "password_confirmation" to password,"exam_slug" to exam.takeIf{it.isNotBlank()},
            "locale" to if(locale=="en")"en" else "hi","accepted_terms" to true)).dataObj()
        set{it.copy(otpChallenge=a.string("challenge_id"),otpPhone=phone,otpPurpose="register",
            otpResendAfter=System.currentTimeMillis()+a.optLong("resend_after_seconds",30L).coerceAtLeast(0L)*1_000L)};done()
    }
    fun beginOtp(phone:String,purpose:String,done:()->Unit)=task{
        val p=when(purpose){"forgot"->"auth/password/forgot";else->"auth/login/otp/start"}
        val d=api.post(p,json("phone" to phone)).dataObj()
        set{it.copy(otpChallenge=d.string("challenge_id"),otpPhone=phone,otpPurpose=purpose,
            otpResendAfter=System.currentTimeMillis()+d.optLong("resend_after_seconds",30L).coerceAtLeast(0L)*1_000L)};done()
    }
    fun verifyOtp(code:String,done:(Boolean)->Unit)=task{
        require(code.matches(Regex("[0-9]{6}"))) {"6 digit OTP डालें"}
        val s=_ui.value
        val p=when(s.otpPurpose){"register"->"auth/register/verify";"forgot"->"auth/password/verify";else->"auth/login/otp/verify"}
        val d=api.post(p,json("challenge_id" to s.otpChallenge,"otp" to code,"device_name" to "Vertex Exam Kotlin")).dataObj()
        if(s.otpPurpose=="forgot")set{it.copy(payload=d,info="OTP verified. New password सेट करें.")}
        else done(signedIn(d))
    }
    fun resendOtp()=task{
        require(System.currentTimeMillis()>=_ui.value.otpResendAfter){"OTP resend के लिए countdown पूरा होने दें"}
        val d=api.post("auth/otp/resend",json("challenge_id" to _ui.value.otpChallenge)).dataObj()
        set{it.copy(otpChallenge=d.string("challenge_id").ifBlank{it.otpChallenge},
            otpResendAfter=System.currentTimeMillis()+d.optLong("resend_after_seconds",30L).coerceAtLeast(0L)*1_000L,info="OTP resend requested")}
    }
    fun finishPasswordReset(newPassword:String,done:()->Unit)=task{
        val d=_ui.value.payload
        api.post("auth/password/reset",json("reset_token" to d.string("reset_token"),
            "password" to newPassword,"password_confirmation" to newPassword))
        set{it.copy(info="Password changed. Sign in now.")};done()
    }
    fun logout(done:()->Unit)=task{
        // Never claim remote logout on an HTTP failure. Token remains until confirmed.
        api.post("auth/logout")
        vault.clear();clearPrivateState();done()
    }
    fun editProfile(name:String,locale:String)=task{
        val d=api.patch("auth/me",json("name" to name,"locale" to locale)).dataObj()
        set{it.copy(me=d,locale=if(d.string("locale")=="en")"en" else "hi",info="Profile updated")}
        loadExams()
    }
    fun selectConcept(conceptId:Long) {
        require(conceptId>0)
        set{it.copy(selectedConcept=conceptId,pagePayloads=it.pagePayloads - Page.CONCEPT)}
    }
    /** Direct retry, not a competing fetch before the concept route becomes current. */
    fun loadConcept(conceptId:Long) { selectConcept(conceptId);load(Page.CONCEPT) }
    fun openFinishedAttempt(id:Long, done:()->Unit) = task {
        require(id>0)
        set{it.copy(sessionKind=SessionKind.MOCK,session=json("attempt_id" to id),
            position=1,dirty=false,reviewPosition=1,review=JSONObject(),reviewImages=emptyMap(),
            leaderboardRows=emptyList(),nextLeaderboardPage=null)}
        val result=try {api.get("attempts/$id/result").dataObj()}
        catch(e:ApiError) {
            if(e.httpStatus==423 && e.code=="RESULT_NOT_RELEASED")
                json("status" to "result_pending_release")
            else throw e
        }
        storePage(Page.RESULT,result)
        done()
    }
    fun loadResults() = task {
        val query=if(_ui.value.examId>0) "?exam_id=${_ui.value.examId}" else ""
        val paginator=api.get("student/results$query").dataObjOrArray()
        set{it.copy(resultRows=paginatorRows(paginator),showResultHistory=true)}
    }
    fun loadMoreHistory()=task {
        val next=_ui.value.nextHistoryPage ?: return@task
        val paginator=api.get("attempts?page=$next").dataObj()
        if(_ui.value.currentPage==Page.HISTORY)set{it.copy(
            historyRows=it.historyRows+paginatorRows(paginator),nextHistoryPage=nextPage(paginator))}
    }
    fun loadMoreLeaderboard()=task {
        val next=_ui.value.nextLeaderboardPage ?: return@task
        val id=sessionId();if(id<=0 || _ui.value.sessionKind!=SessionKind.MOCK)return@task
        val paginator=api.get("attempts/$id/leaderboard?page=$next").dataObj()
        if(_ui.value.currentPage==Page.LEADERBOARD && id==sessionId())set{it.copy(
            leaderboardRows=it.leaderboardRows+paginatorRows(paginator.obj("entries")),
            nextLeaderboardPage=nextPage(paginator.obj("entries")))}
    }
    fun refreshPracticeHistory()=task {
        val paginator=api.get("student/practice/history").dataObj()
        set{it.copy(practiceHistory=paginatorRows(paginator))}
    }
    fun refreshRecoveryActive()=task {
        val slug=_ui.value.examSlug.takeIf{it.isNotBlank()}?:return@task
        val active=api.get("exams/$slug/recovery/active").dataObj()
        if(_ui.value.examSlug==slug)set{it.copy(recoveryActive=active)}
    }
    fun loadSupport() = task {
        val data=api.get("student/support/tickets").dataObjOrArray()
        set{it.copy(supportTickets=paginatorRows(data))}
    }
    fun loadSessions()=task {
        val data=api.get("auth/sessions").dataObjOrArray()
        set{it.copy(accountSessions=paginatorRows(data))}
    }
    fun revokeSession(id:Long)=task {
        require(id>0)
        api.delete("auth/sessions/$id")
        val data=api.get("auth/sessions").dataObjOrArray()
        set{it.copy(accountSessions=paginatorRows(data))}
    }
    fun openMock(mock:JSONObject) { set{it.copy(selectedMock=mock)} }
    fun startMock(done:()->Unit)=task{
        val s=_ui.value;require(s.examSlug.isNotBlank()&&s.selectedMock.long("id")>0)
        val d=api.post("exams/${s.examSlug}/mocks/${s.selectedMock.long("id")}/attempts").dataObj()
        enterSession(d,SessionKind.MOCK);done()
    }
    /** Starts a fresh attempt for the released result's mock; server cooling/eligibility still applies. */
    fun retryMock(mockId:Long,done:()->Unit)=task{
        val s=_ui.value
        require(s.examSlug.isNotBlank()&&mockId>0)
        val d=api.post("exams/${s.examSlug}/mocks/$mockId/attempts").dataObj()
        enterSession(d,SessionKind.MOCK);done()
    }
    fun preparePractice(mode:String="weakness",conceptId:Long=0L){
        if(mode !in listOf("weakness","coverage_gap","smart_mixed","subject","topic"))return
        set{it.copy(practiceModePreset=mode,practiceConceptId=conceptId.coerceAtLeast(0L))}
    }
    fun startPractice(mode:String,subject:Long?,topic:Long?,concept:Long?=null,done:()->Unit)=task{
        val exam=_ui.value.examSlug;require(exam.isNotBlank())
        if(mode=="subject"&&subject==null)throw IllegalArgumentException("Select a subject first")
        if(mode=="topic"&&topic==null)throw IllegalArgumentException("Select a topic first")
        val d=api.post("exams/$exam/practice/sessions",json("mode" to mode,
            "subject_id" to subject,"topic_id" to topic,"concept_id" to concept,"difficulty" to "adaptive")).dataObj().obj("session")
        enterSession(d,SessionKind.PRACTICE);done()
    }
    fun startRecovery(concept:Long,mode:String,done:()->Unit)=task {
        require(concept>0);require(mode in listOf("recovery","revision"))
        val d=api.post("exams/${_ui.value.examSlug}/recovery/sessions",json("concept_id" to concept,"mode" to mode)).dataObj().obj("session")
        enterSession(d,SessionKind.RECOVERY);done()
    }
    fun resume(kind:SessionKind,id:Long,done:()->Unit)=task{
        require(id>0)
        val path=when(kind){SessionKind.MOCK->"attempts/$id";SessionKind.PRACTICE->"student/practice/sessions/$id";SessionKind.RECOVERY->"student/recovery/sessions/$id"}
        val current=api.get(path).dataObj()
        // Paused sessions are intentionally resumed through the server command so
        // their stored remaining time is converted into a fresh deadline atomically.
        val d=if(current.string("status")=="paused" && kind!=SessionKind.RECOVERY)
            api.post("$path/resume").dataObj() else current
        enterSession(d,kind);done()
    }
    private suspend fun enterSession(data:JSONObject,kind:SessionKind){
        val pos=data.optInt("last_position",1).coerceAtLeast(1)
        sequenceFloor=0
        set{it.copy(session=data,sessionKind=kind,position=pos,choice=null,marked=false,dirty=false,
            review=JSONObject(),reviewImages=emptyMap(),reviewPosition=1,
            reviewPositions=emptyList(),reviewLimited=false,
            leaderboardRows=emptyList(),nextLeaderboardPage=null,pendingSaveKey=null)}
        fetchQuestionInternal()
    }
    fun sessionId()=if(_ui.value.sessionKind==SessionKind.MOCK)_ui.value.session.long("attempt_id") else _ui.value.session.long("id")
    private fun sessionBase():String {
        val id=sessionId();require(id>0){"No active server session"}
        return SessionWirePolicy.base(_ui.value.sessionKind,id)
    }
    private fun sessionStatePath()=sessionBase()
    private fun resultPath()=SessionWirePolicy.result(_ui.value.sessionKind,sessionId())
    private fun reviewPath()=SessionWirePolicy.review(_ui.value.sessionKind,sessionId(),_ui.value.reviewPosition)
    private suspend fun fetchQuestionInternal() {
        val s=_ui.value;val originalId=sessionId()
        val data=api.get(SessionWirePolicy.question(s.sessionKind,originalId,s.position)).dataObj()
        if(originalId!=sessionId() || s.position!=_ui.value.position || s.sessionKind!=_ui.value.sessionKind)return
        val palette=s.session.array("palette").objects().firstOrNull{it.optInt("position")==s.position}
        val saved=if(s.sessionKind==SessionKind.MOCK)data.obj("saved") else palette ?: JSONObject()
        sequenceFloor=maxOf(sequenceFloor,saved.optInt("client_sequence",0))
        val savedChoice=saved.string("selected_label").ifBlank{null}
        val savedMark=saved.optBoolean("marked_for_review")
        val draft=if(s.session.string("status")=="active")
            drafts.restore(_ui.value.me.long("id"),s.sessionKind.name,originalId,s.position) else null
        val draftChoice=draft?.optString("selected_label")?.takeUnless{it=="null" || it.isBlank()}
        val draftMarked=draft?.optBoolean("marked") ?: savedMark
        val hasLocalChange=draft!=null && (draftChoice!=savedChoice || draftMarked!=savedMark)
        if(draft!=null && !hasLocalChange)drafts.clear()
        set{it.copy(question=data,choice=if(hasLocalChange)draftChoice else savedChoice,
            marked=if(hasLocalChange)draftMarked else savedMark,dirty=hasLocalChange,
            pendingSaveKey=null,questionImages=emptyMap(),feedback=JSONObject(),bookmarkSaved=false,
            info=if(hasLocalChange)"Unsaved local selection restored. Save to server to confirm." else it.info)}
        // Private media are loaded from bearer-protected endpoints only.
        val all = (data.array("media").objects()+data.array("options").objects())
            .map{it.long("media_asset_id")}.filter{it>0}.distinct()
        for(mediaId in all) {
            try {
                val bytes=api.media(SessionWirePolicy.media(s.sessionKind,originalId,s.position,mediaId))
                if(originalId==sessionId() && s.position==_ui.value.position)
                    set{it.copy(questionImages=it.questionImages + (mediaId to bytes))}
            }catch(e:CancellationException){throw e}
            catch(_ :Exception){set{it.copy(info="Question image नहीं खुल सकी; Retry Question करें।")}}
        }
        // Language and feedback are server-driven. No answer key enters the mock player.
        if(originalId==sessionId() && s.position==_ui.value.position) {
            val kind=sourceKind(s.sessionKind)
            runCatching {api.get("student/bookmarks/status?source_kind=$kind&session_id=$originalId&position=${s.position}").dataObj()}
                .getOrNull()?.let{value->set{it.copy(bookmarkSaved=value.optBoolean("bookmarked"))}}
            val responseStatus=saved.string("state").ifBlank{saved.string("status")}.ifBlank{saved.string("response_state")}
            if(s.sessionKind==SessionKind.PRACTICE && responseStatus=="answered") {
                try {
                    val feedback=api.get("student/practice/sessions/$originalId/feedback/${s.position}").dataObj()
                    if(originalId==sessionId() && s.position==_ui.value.position)
                        set{it.copy(feedback=feedback)}
                }catch(_:Exception){ /* Feedback remains locked if not accepted by server. */ }
            }
        }
    }
    private fun sourceKind(kind:SessionKind)=when(kind){
        SessionKind.MOCK->"mock";SessionKind.PRACTICE->"practice";SessionKind.RECOVERY->"recovery"
    }
    fun toggleBookmark()=task {
        val s=_ui.value
        val position=if(s.currentPage==Page.REVIEW)s.reviewPosition else s.position
        val result=api.post("student/bookmarks/toggle",json(
            "source_kind" to sourceKind(s.sessionKind),"session_id" to sessionId(),"position" to position)).dataObj()
        set{it.copy(bookmarkSaved=result.optBoolean("bookmarked"),
            info=if(result.optBoolean("bookmarked"))"Bookmark saved" else "Bookmark removed")}
    }
    fun reportQuestion(reason:String,description:String)=task {
        require(reason in listOf("wrong_answer","translation","explanation","typo","image","other"))
        val s=_ui.value
        require(s.sessionKind==SessionKind.PRACTICE || (s.sessionKind==SessionKind.MOCK && s.currentPage==Page.REVIEW)){
            "Question reports are available in Practice and released Mock Review only"
        }
        val position=if(s.currentPage==Page.REVIEW)s.reviewPosition else s.position
        api.post("student/question-reports",json("source_kind" to sourceKind(s.sessionKind),
            "session_id" to sessionId(),"position" to position,"reason" to reason,
            "description" to description.trim().take(2000)))
        set{it.copy(info="Question report submitted for review")}
    }
    fun refreshQuestionFromServer() = task {
        // Deliberate conflict recovery: discard unsaved local selection only on user action.
        val state=api.get(sessionStatePath()).dataObj()
        set{it.copy(session=state,dirty=false,pendingSaveKey=null)}
        fetchQuestionInternal()
    }
    /** Only the in-memory selection is discarded; server-scored state is unchanged. */
    fun discardUnsavedSelection(){
        drafts.clear()
        val s=_ui.value
        val entry=s.session.array("palette").objects().firstOrNull{it.optInt("position")==s.position}
        val saved=if(s.sessionKind==SessionKind.MOCK)s.question.obj("saved") else entry ?: JSONObject()
        set{it.copy(choice=saved.string("selected_label").ifBlank{null},
            marked=saved.optBoolean("marked_for_review"),dirty=false,pendingSaveKey=null)}
    }
    private fun persistLocalDraft(){
        val s=_ui.value
        if(s.session.string("status")=="active")
            drafts.save(s.me.long("id"),s.sessionKind.name,sessionId(),s.position,s.choice,s.marked)
    }
    fun select(label:String?){
        if(_ui.value.sessionKind==SessionKind.PRACTICE &&
            _ui.value.session.array("palette").objects().firstOrNull {it.optInt("position")==_ui.value.position}
                ?.string("state") in listOf("answered","explicit_skip"))return
        set{it.copy(choice=label,dirty=true,pendingSaveKey=null)}
        persistLocalDraft()
        // Practice follows the legacy single-tap answer flow. Server acceptance is mandatory
        // before feedback is shown; Mock and Recovery remain manually saved.
        if(label!=null && _ui.value.sessionKind==SessionKind.PRACTICE)save(next=false)
    }
    fun mark(value:Boolean){set{it.copy(marked=value,dirty=true,pendingSaveKey=null)};persistLocalDraft()}
    fun save(next:Boolean=false,done:(()->Unit)?=null)=task{sessionWrite.withLock {
        val s=_ui.value
        if(s.dirty){
            val palette=s.session.array("palette").objects().firstOrNull{it.optInt("position")==s.position}
            val saved=if(s.sessionKind==SessionKind.MOCK)s.question.obj("saved") else palette ?: JSONObject()
            val rev=saved.optInt("revision",saved.optInt("response_revision",0))
            val seq=SessionWirePolicy.nextSequence(saved.optInt("client_sequence",0),sequenceFloor)
            val key=s.pendingSaveKey ?: UUID.randomUUID().toString()
            set{it.copy(pendingSaveKey=key)}
            try {
                api.put(SessionWirePolicy.response(s.sessionKind,sessionId(),s.position),json(
                    "idempotency_key" to key,"expected_revision" to rev,"client_sequence" to seq,
                    "selected_label" to s.choice,"marked_for_review" to s.marked
                ))
            } catch(e:ApiError) {
                if(e.httpStatus==409 && e.recoverable) {
                    set{it.copy(error="Server response conflict: refresh the question before retrying. A local choice was not submitted.")}
                }
                throw e
            }
            sequenceFloor=seq
            // Server is the source of the next revision, palette and response state.
            val current=api.get(sessionStatePath()).dataObj()
            drafts.clear()
            set{it.copy(session=current,dirty=false,pendingSaveKey=null)}
        }
        if(!next && s.dirty){fetchQuestionInternal()}
        if(next){
            val total=_ui.value.session.array("palette").length().coerceAtLeast(_ui.value.question.optInt("total_questions",1))
            val at=_ui.value.position
            if(at<total){set{it.copy(position=at+1)};fetchQuestionInternal()}
            else set{it.copy(info="Last question. Review or submit when ready.")}
        }
        done?.invoke()
    }}
    fun jump(position:Int)=task{sessionWrite.withLock {
        if(_ui.value.dirty)throw IllegalStateException("Save the current answer before changing questions")
        val n=_ui.value.session.array("palette").length()
        require(position in 1..n)
        set{it.copy(position=position)};fetchQuestionInternal()
    }}
    fun submit(done:()->Unit)=task{sessionWrite.withLock {
        if(_ui.value.dirty)throw IllegalStateException("Save the current answer before submitting")
        if(!SessionWirePolicy.canSubmit(_ui.value.session.string("status"),_ui.value.dirty))
            throw IllegalStateException("Session is not active. Refresh before submitting")
        api.post(SessionWirePolicy.submit(_ui.value.sessionKind,sessionId()))
        val result=try {api.get(resultPath()).dataObj()}
        catch(e:ApiError) {
            if(e.httpStatus==423 && e.code=="RESULT_NOT_RELEASED")
                json("status" to "result_pending_release")
            else throw e
        }
        drafts.clear()
        storePage(Page.RESULT,result)
        set{it.copy(dirty=false,info="Submitted to server")};done()
    }}
    /** Review index is explicitly released and may be Free-tier filtered to wrong answers.
     * Never assume position #1 is reviewable when Free can inspect only 5 wrong answers.
     */
    private fun openReviewLanding():Job=task {
        val id=sessionId()
        if(id<=0)return@task
        if(_ui.value.sessionKind!=SessionKind.MOCK) {
            reviewAt(_ui.value.reviewPosition)
            return@task
        }
        // A bookmark opens exactly its saved question, not the whole mock review index.
        if(_ui.value.reviewPositions.size==1 && _ui.value.reviewPositions[0]==_ui.value.reviewPosition) {
            reviewAt(_ui.value.reviewPosition)
            return@task
        }
        val index=api.get("attempts/$id/review?per_page=100").dataObj()
        if(id!=sessionId() || _ui.value.currentPage!=Page.REVIEW)return@task
        val entries=index.array("questions").objects()
        val limited=index.optBoolean("limited",false)
        val positions=entries.map{it.optInt("position")}.filter{it>0}
        set{it.copy(reviewPositions=positions,reviewLimited=limited)}
        if(positions.isNotEmpty())reviewAt(positions.first())
        else set{it.copy(review=JSONObject(),info=if(limited)"No wrong questions available for Free review" else "Review currently unavailable")}
    }
    fun openBookmark(item:JSONObject,done:(Page)->Unit)=task {
        val kind=when(item.string("source_kind")) {
            "mock"->SessionKind.MOCK
            "practice"->SessionKind.PRACTICE
            "recovery"->SessionKind.RECOVERY
            else->throw IllegalArgumentException("Invalid bookmark source")
        }
        val id=item.long("source_session_id")
        val pos=item.optInt("source_position")
        require(id>0 && pos>0)
        val path=when(kind){SessionKind.MOCK->"attempts/$id";SessionKind.PRACTICE->"student/practice/sessions/$id";SessionKind.RECOVERY->"student/recovery/sessions/$id"}
        val session=api.get(path).dataObj()
        set{it.copy(sessionKind=kind,session=session,position=pos,reviewPosition=pos,
            reviewPositions=if(session.string("status")=="active")emptyList() else listOf(pos),review=JSONObject())}
        if(session.string("status")=="active") {
            fetchQuestionInternal()
            done(Page.PLAYER)
        } else {
            // Answer review applies all release and entitlement restrictions independently.
            done(Page.REVIEW)
        }
    }
    fun reviewAt(position:Int)=task{
        require(position in 1..1000)
        set{it.copy(reviewPosition=position,review=JSONObject(),reviewImages=emptyMap())}
        val kind=_ui.value.sessionKind;val id=sessionId()
        val d=api.get(SessionWirePolicy.review(kind,id,position)).dataObj()
        if(sessionId()!=id || _ui.value.reviewPosition!=position)return@task
        val item=d.array("questions").optJSONObject(0) ?: d.obj("question").takeIf{it.length()>0} ?: d
        set{it.copy(review=d,reviewImages=emptyMap(),bookmarkSaved=false)}
        runCatching {api.get("student/bookmarks/status?source_kind=${sourceKind(kind)}&session_id=$id&position=$position").dataObj()}
            .getOrNull()?.let{result->set{it.copy(bookmarkSaved=result.optBoolean("bookmarked"))}}
        val assetIds=(item.array("media").objects()+item.array("options").objects())
            .map{it.long("media_asset_id")}.filter{it>0}.distinct()
        assetIds.forEach {assetId->
            try{
                val bytes=api.media(SessionWirePolicy.reviewMedia(kind,id,position,assetId))
                if(sessionId()==id && _ui.value.reviewPosition==position)
                    set{it.copy(reviewImages=it.reviewImages+(assetId to bytes))}
            }catch(e:CancellationException){throw e}
            catch(_:Exception){set{it.copy(info="Review diagram unavailable; Retry करें")}}
        }
    }
    fun heartbeat() {
        if(_ui.value.sessionKind!=SessionKind.MOCK || sessionId()<=0L)return
        viewModelScope.launch {
            try {
                val hb=api.post("attempts/${sessionId()}/heartbeat").dataObj()
                if(hb.string("status")!="active")set{it.copy(session=JSONObject(it.session.toString()).apply{
                    put("status",hb.string("status"))},info="Test ended on server. Refresh result before continuing.")}
                else set{it.copy(session=JSONObject(it.session.toString()).apply {
                    put("deadline_at",hb.string("deadline_at"));put("server_now",hb.string("server_now"))
                })}
            } catch (_:Exception) { /* Preserve current response; no client-side auto-submit */ }
        }
    }
    fun togglePause()=task{
        val kind=_ui.value.sessionKind;val id=sessionId();require(id>0)
        val paused=_ui.value.session.string("status")=="paused"
        val path=when(kind){SessionKind.MOCK->"attempts/$id/${if(paused)"resume" else "pause"}"
            SessionKind.PRACTICE->"student/practice/sessions/$id/${if(paused)"resume" else "pause"}"
            else->throw IllegalStateException("Pause is not available for this session")}
        val data=api.post(path).dataObj()
        set{it.copy(session=data,choice=null,marked=false,dirty=false)}
    }
    fun markNotification(id:Long)=task{
        api.post("student/notifications/$id/read")
        val data=api.get("student/notifications").dataObjOrArray()
        storePage(Page.NOTIFICATIONS,data)
    }
    fun support(subject:String,description:String)=task{
        api.post("student/support/tickets",json("subject" to subject,"description" to description))
        val data=api.get("student/support/tickets").dataObjOrArray()
        set{it.copy(supportTickets=paginatorRows(data),info="Support ticket received")}
    }
    fun deletionRequest(password:String,confirmed:Boolean,done:()->Unit)=task{
        require(confirmed){"Confirm deletion first"}
        api.post("auth/account/deletion-request",json("password" to password,"confirm_deletion" to true))
        vault.clear();clearPrivateState();done()
    }
    fun clearError(){set{it.copy(error=null,info=null)}}
}

/** Normalize Laravel `data` that can be array, paginator or object. */
fun JSONObject.dataObjOrArray():JSONObject = optJSONObject("data") ?: JSONObject().apply {put("items", optJSONArray("data")?:JSONArray())}
