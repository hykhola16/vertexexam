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
import android.os.SystemClock
import java.util.UUID
import javax.inject.Inject

enum class Page(val title:String) {
    WELCOME("शुरू करें"), LOGIN("Login"), REGISTER("Registration"), OTP("OTP Verification"), FORGOT("Password Reset"),
    ADDRESS_CHANGE(L("Change Address")), HOME(L("Home")), CENTER(L("Test Center")), MOCKS(L("Mock Tests")), INSTRUCTIONS("Instructions"), PLAYER("Test Player"),
    RESULT("Mock Result"), RESULT_DETAILS(L("Detailed Result")), REVIEW(L("Answer Review")), LEADERBOARD("Live Leaderboard"), HISTORY(L("Test History")),
    WEAKNESS(L("Weakness")), CONCEPT("Weak Concept"), PRACTICE(L("Smart Practice")), RECOVERY("Recovery"), REVISION(L("Smart Revision")),
    ANALYTICS("Performance"), BOOKMARKS(L("My Bookmarks")), PROFILE(L("Profile")), EDIT_PROFILE(L("Edit Profile")), PLANS(L("Plans & Billing")),
    NOTIFICATIONS(L("Notifications")), SETTINGS(L("Settings & Help"))
}

data class NativeUiState(
    val signedIn:Boolean=false, val addressComplete:Boolean=false, val busy:Boolean=false, val error:String?=null, val info:String?=null,
    val locale:String="en",
    val sessionChecking:Boolean=false,
    val examSlug:String="",val examName:String="",val examId:Long=0,
    val exams:List<ExamCache> = emptyList(), val registrationExams:List<RegistrationExam> = emptyList(),
    val instructionSlug:String="",val fromCenter:Boolean=false,val centerLive:Boolean=false,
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
    val reviewFilter:String="all", val reviewLimit:Int=5, val reviewStatusByPosition:Map<Int,String> = emptyMap(),
    val feedback:JSONObject=JSONObject(),val premiumAccess:Boolean=false, val bookmarkSaved:Boolean=false, val bookmarkRows:List<JSONObject> = emptyList(),
    val selectedConcept:Long=0, val questionImages:Map<Long,ByteArray> = emptyMap(),
    val otpChallenge:String="",val otpPhone:String="",val otpPurpose:String="",
    val accessTokenPresent:Boolean=false,
    val avatarBytes:ByteArray?=null,
    val activeMocksExamId:Long=0L,val practiceHistoryExamId:Long=0L,
    val currentPage:Page=Page.WELCOME, val pagePayloads:Map<Page,JSONObject> = emptyMap(),
    val reviewImages:Map<Long,ByteArray> = emptyMap(),
    val practiceHistory:List<JSONObject> = emptyList(), val recoveryActive:JSONObject=JSONObject(),
    val practiceModePreset:String?=null, val practiceConceptId:Long=0L,
    val historyRows:List<JSONObject> = emptyList(), val nextHistoryPage:Int?=null, val historyTotal:Int=0, val historyFilter:String="all",
    val historyExamScope:String="current",
    val historySummaryRows:List<JSONObject>?=null,
    val profileEntitlement:JSONObject?=null,val profileRecentResults:List<JSONObject> = emptyList(),val profileResultTotal:Int?=null,
    val resultRows:List<JSONObject> = emptyList(), val showResultHistory:Boolean=false,
    val supportTickets:List<JSONObject> = emptyList(), val accountSessions:List<JSONObject> = emptyList(),
    val leaderboardRows:List<JSONObject> = emptyList(), val nextLeaderboardPage:Int?=null,
    val otpResendAfter:Long=0L, val themeMode:String="light"
)

@HiltViewModel
class NativeViewModel @Inject constructor(private val api:ApiClient,private val catalog:CatalogRepository,
                                          private val vault:TokenVault,private val preferences:UiPreferences,
                                          private val drafts:ResponseDraftVault):ViewModel() {
    private val _ui=MutableStateFlow(NativeUiState())
    val ui=_ui.asStateFlow()
    private var sequenceFloor=0
    private val sessionWrite=Mutex()
    private var timingAttemptId=0L
    private var timingPosition=0
    private var timingStartedAtMs=0L
    private var timingVisible=true
    private val pendingTiming=mutableListOf<JSONObject>()
    private var requestsInFlight=0
    private var pageEpoch=0L
    private var pageJob:Job?=null
    /** Navigation identity changes synchronously; old page responses cannot become current UI data. */
    fun onPage(page:Page) {
        pageEpoch++
        pageJob?.cancel()
        if(_ui.value.currentPage==Page.PRACTICE && page!=Page.PRACTICE)
            set{it.copy(practiceConceptId=0L,practiceModePreset=null)}
        set { it.copy(currentPage=page,payload=it.pagePayloads[page] ?: JSONObject(),error=null,info=null) }
        pageJob=if(page==Page.REVIEW && sessionId()>0)openReviewLanding()
        else if(page !in setOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT))load(page)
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
            else {
                val locale=_ui.value.locale
                val recoveryMessage=when(e.code){
                    "RECOVERY_ACTIVE_SESSION_EXISTS"->if(locale=="hi")"एक Recovery session पहले से चल रहा है। पहले उसे resume करें।" else "A recovery session is already active. Resume it first."
                    "RECOVERY_NEEDS_PRACTICE_EVIDENCE","RECOVERY_NEW_PRACTICE_REQUIRED"->if(locale=="hi")"Recovery से पहले ज़रूरी सही अभ्यास उत्तर पूरे करें।" else "Complete the required correct practice answers before recovery."
                    "RECOVERY_DELAY_NOT_ELAPSED"->if(locale=="hi")"अंतिम सही उत्तर के बाद तय प्रतीक्षा समय पूरा होने पर verification खुलेगा।" else "Verification opens after the configured wait following the latest correct answer."
                    "REVISION_NOT_DUE","REVISION_REQUIRES_PROVISIONAL_RECOVERY"->if(locale=="hi")"यह revision अभी due नहीं है। Schedule refresh करके फिर देखें।" else "This revision is not due yet. Refresh the schedule and try again."
                    "RECOVERY_STATUS_NOT_ELIGIBLE"->if(locale=="hi")"यह concept अभी Recovery verification के लिए eligible नहीं है।" else "This concept is not eligible for recovery verification yet."
                    else->null
                }
                set {it.copy(error=recoveryMessage?:e.userMessage)}
            }
        } catch(e:Exception) { set{it.copy(error=e.localizedMessage?.take(180) ?: "Network unavailable. Retry safely.")} }
        finally { requestsInFlight=(requestsInFlight-1).coerceAtLeast(0);set{it.copy(busy=requestsInFlight>0)} }
    }
    fun setTheme(mode:String) {preferences.saveTheme(mode);set{it.copy(themeMode=mode)}}
    fun setLocale(locale:String){preferences.saveLocale(locale);set{it.copy(locale=if(locale=="en")"en" else "hi")}}
    init {
        // Decide synchronously, so the first frame never shows Welcome to a signed-in student.
        set{it.copy(themeMode=preferences.theme(),locale=preferences.locale(),sessionChecking=vault.read()!=null)}
        viewModelScope.launch {
            runCatching{catalog.cached()}.getOrNull()?.let{list->set{it.copy(exams=list)}}
            runCatching{catalog.registration()}.getOrNull()?.let{list->set{it.copy(registrationExams=list)}}
            if(vault.read()!=null) restoreSession() else task{loadExams()}
        }
    }
    fun restoreSession() {
                task {
                    val me=api.get("auth/me").dataObj()
                    val chosen=me.array("exam_preferences").optString(0,"")
                    val locale=if(me.string("locale")=="hi")"hi" else "en"
                    preferences.saveLocale(locale)
                    set{it.copy(sessionChecking=false,signedIn=true,addressComplete=me.optBoolean("address_completed",false),
                        accessTokenPresent=true,me=me,locale=locale,examSlug=chosen)}
                    loadExams()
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
    fun refreshAvatar()=task {
        val bytes=try{api.media("auth/me/avatar")}catch(_:ApiError){null}
        set{it.copy(avatarBytes=bytes)}
    }
    fun uploadAvatar(bytes:ByteArray)=task {
        require(bytes.isNotEmpty() && bytes.size<=204800){"Compressed photo must be 200 KB or smaller"}
        api.upload("auth/me/avatar",bytes)
        val photo=api.media("auth/me/avatar")
        set{it.copy(avatarBytes=photo,info=if(it.locale=="hi")"प्रोफ़ाइल फ़ोटो अपडेट हुई" else "Profile photo updated")}
    }
    fun deleteAvatar()=task {
        api.delete("auth/me/avatar")
        set{it.copy(avatarBytes=null,info=if(it.locale=="hi")"प्रोफ़ाइल फ़ोटो हटाई गई" else "Profile photo removed")}
    }
    fun chooseMockType(type:String){
        require(type.isBlank() || type in listOf("full","subject","topic","expert","pyq","live"))
        set{it.copy(mockFilter=type,payload=JSONObject())}
    }
    fun refreshActiveMocks()=task {
        val rows=api.get("attempts?status=active").dataList().objects()
        val examId=_ui.value.examId
        val practiceHistory=try{api.get("student/practice/history?per_page=20").dataObj()}
            catch(e:CancellationException){throw e}catch(_:Exception){null}
        set{it.copy(activeMocks=rows.filter{r->examId>0 && r.long("exam_id")==examId},
            activeMocksExamId=examId,
            practiceHistory=practiceHistory?.let(::paginatorRows) ?: it.practiceHistory,
            practiceHistoryExamId=if(practiceHistory!=null)examId else it.practiceHistoryExamId)}
    }
    fun chooseExam(e:ExamCache,done:(()->Unit)?=null) = task {
        if(_ui.value.signedIn) {
            val result=api.put("auth/exam-preferences",json("exam_slug" to e.slug))
            set{it.copy(me=result.dataObj())}
        }
        drafts.clear()
        set{it.copy(examSlug=e.slug,examId=e.id,examName=e.localizedName(it.locale),payload=JSONObject(),
            pagePayloads=emptyMap(),
            selectedConcept=0,selectedMock=JSONObject(),instructionSlug="",
            recoveryActive=JSONObject(),activeMocks=emptyList(),activeMocksExamId=0L,
            practiceHistory=emptyList(),practiceHistoryExamId=0L,
            info=if(it.locale=="hi")"लक्ष्य परीक्षा अपडेट हुई" else "Target exam updated")}
        done?.invoke()
    }
    fun chooseRegistrationExam(e:RegistrationExam) {
        if(!e.selectable)return
        set{it.copy(examSlug=e.slug,examId=e.id,examName=e.localizedName(it.locale))}
    }
    fun load(page:Page):Job = task {
        val requestEpoch=pageEpoch
        if(page in listOf(Page.WELCOME,Page.LOGIN,Page.REGISTER,Page.OTP,Page.FORGOT))return@task
        if(!_ui.value.signedIn) {set{it.copy(error="Login करना आवश्यक है")};return@task}
        if(page==Page.HISTORY)set{it.copy(historySummaryRows=null)}
        if(page==Page.CENTER || page==Page.MOCKS){
            if(_ui.value.exams.isEmpty())loadExams()
            return@task
        }
        val slug=if(page==Page.INSTRUCTIONS)_ui.value.instructionSlug.ifBlank{_ui.value.examSlug} else _ui.value.examSlug
        val examPages=setOf(Page.WEAKNESS,Page.CONCEPT,
            Page.PRACTICE,Page.RECOVERY,Page.REVISION)
        if(page in examPages && slug.isBlank()){
            storePage(page,JSONObject());return@task
        }
        if(page==Page.INSTRUCTIONS && _ui.value.selectedMock.long("id")<=0){
            storePage(page,JSONObject());return@task
        }
        if(page in setOf(Page.PLAYER,Page.RESULT,Page.RESULT_DETAILS,Page.LEADERBOARD) &&
            (sessionId()<=0 || (page==Page.LEADERBOARD && _ui.value.sessionKind!=SessionKind.MOCK))){
            storePage(page,JSONObject());return@task
        }
        val p=when(page){
            Page.HOME -> "auth/me"
            Page.INSTRUCTIONS -> if(slug.isNotBlank()&&_ui.value.selectedMock.long("id")>0)
                "exams/$slug/mocks/${_ui.value.selectedMock.long("id")}/instructions" else "auth/me"
            Page.RESULT -> resultPath()
            Page.RESULT_DETAILS -> if(_ui.value.sessionKind==SessionKind.MOCK) "attempts/${sessionId()}/result/details" else resultPath()
            Page.REVIEW -> reviewPath()
            Page.LEADERBOARD -> "attempts/${sessionId()}/leaderboard"
            Page.HISTORY -> historyPath()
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
            if(page in setOf(Page.RESULT,Page.RESULT_DETAILS) && e.httpStatus==423 && e.code=="RESULT_NOT_RELEASED")
                json("status" to "result_pending_release")
            else if(page==Page.CONCEPT && e.httpStatus==403 && e.code=="PREMIUM_REQUIRED_FOR_WEAKNESS_DETAILS")
                json("details_locked" to true)
            else if(page==Page.LEADERBOARD && e.code=="RESULT_NOT_RELEASED")
                json("leaderboard_state" to "result_pending")
            else if(page==Page.LEADERBOARD && e.code=="LEADERBOARD_NOT_PUBLISHED")
                json("leaderboard_state" to "not_published")
            else if(page==Page.LEADERBOARD && e.code=="LEADERBOARD_REPUBLISH_REQUIRED")
                json("leaderboard_state" to "republish_required")
            else if(page==Page.LEADERBOARD && e.httpStatus==403 && e.code=="LEADERBOARD_PARTICIPANT_ONLY")
                json("leaderboard_state" to "not_eligible")
            else if(page==Page.LEADERBOARD && e.httpStatus==404 && e.code=="LEADERBOARD_LIVE_ONLY")
                json("leaderboard_state" to "not_live")
            else throw e
        }
        if(page in setOf(Page.RESULT,Page.RESULT_DETAILS) && _ui.value.sessionKind==SessionKind.MOCK &&
            payload.string("status")!="result_pending_release") {
            val summary=payload.obj("summary")
            val examId=summary.long("exam_id")
            if(examId>0)try {
                val history=api.get("student/analytics/progress?exam_id=$examId").dataObj().array("progress").objects()
                    .filter{it.string("test_type")!="live"}
                    .sortedBy{it.long("attempt_id")}
                val recent=history.takeLast(5)
                payload.put("recent_progress",JSONArray().apply{recent.forEach{put(it)}})
                if(page==Page.RESULT_DETAILS){
                    val mockId=summary.long("mock_test_id")
                    val previous=history.filter{it.long("mock_test_id")==mockId && it.long("attempt_id")<sessionId()}
                        .maxByOrNull{it.long("attempt_id")}
                    if(previous!=null)payload.put("previous_attempt",previous)
                }
            }catch(e:CancellationException){throw e}catch(_:Exception){}
        }
        if(requestEpoch!=pageEpoch || _ui.value.currentPage!=page)return@task
        if(page==Page.INSTRUCTIONS) {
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
            Page.PROFILE -> {
                val avatar=if(payload.optString("avatar_url").isNotBlank())try{api.media("auth/me/avatar")}catch(_:Exception){null}else null
                set{it.copy(me=payload,avatarBytes=avatar,locale=if(payload.string("locale")=="hi")"hi" else "en",
                    profileEntitlement=null,profileRecentResults=emptyList(),profileResultTotal=null)}
                var entitlement:JSONObject?=null
                var recent:List<JSONObject> = emptyList()
                var total:Int?=null
                try{entitlement=api.get("billing/entitlement").dataObj()}catch(e:CancellationException){throw e}catch(_:Exception){}
                try{val results=api.get("student/results?per_page=5").dataObjOrArray()
                    recent=paginatorRows(results);total=results.optInt("total",recent.size)
                }catch(e:CancellationException){throw e}catch(_:Exception){}
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)
                    set{it.copy(profileEntitlement=entitlement,profileRecentResults=recent,profileResultTotal=total)}
            }
            Page.HOME,Page.EDIT_PROFILE,Page.SETTINGS -> {
                val avatar=if((page==Page.EDIT_PROFILE||page==Page.HOME)&&payload.optString("avatar_url").isNotBlank())try{api.media("auth/me/avatar")}catch(_:Exception){null}else _ui.value.avatarBytes
                set{it.copy(me=payload,avatarBytes=avatar,locale=if(payload.string("locale")=="hi")"hi" else "en")}
            }
            Page.REVIEW -> set{it.copy(review=payload,reviewImages=emptyMap())}
            Page.PLAYER -> {set{it.copy(session=payload)};fetchQuestionInternal()}
            Page.HISTORY -> {
                val paginator=payload
                val allRows=try{loadAllHistorySummaryRows()}catch(e:CancellationException){throw e}catch(_:Exception){null}
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)set{it.copy(
                    historyRows=paginatorRows(paginator),nextHistoryPage=nextPage(paginator),
                    historyTotal=paginator.optInt("total",0),historySummaryRows=allRows)}
            }
            Page.LEADERBOARD -> {
                val paginator=payload.obj("entries")
                set{it.copy(leaderboardRows=paginatorRows(paginator),nextLeaderboardPage=nextPage(paginator))}
            }
            Page.PRACTICE -> {
                val history=if(payload.has("active_session")) JSONObject() else api.get("student/practice/history").dataObj()
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)
                    set{it.copy(practiceHistory=paginatorRows(history),practiceHistoryExamId=it.examId)}
            }
            Page.RECOVERY -> {
                val active=api.get("exams/$slug/recovery/active").dataObj()
                if(requestEpoch==pageEpoch && _ui.value.currentPage==page)
                    set{it.copy(recoveryActive=active)}
            }
            Page.REVISION -> {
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
        val locale=if(me.string("locale")=="hi")"hi" else "en"
        set{it.copy(signedIn=true,addressComplete=addressComplete,accessTokenPresent=true,
            me=me,locale=locale,examSlug=slug)}
        loadExams()
        return true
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
        set{it.copy(me=d,locale=if(d.string("locale")=="hi")"hi" else "en",
            info=if(d.string("locale")=="hi")"प्रोफ़ाइल अपडेट हुई" else "Profile updated")}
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
        val paginator=api.get(historyPath(next)).dataObj()
        if(_ui.value.currentPage==Page.HISTORY)set{it.copy(
            historyRows=it.historyRows+paginatorRows(paginator),nextHistoryPage=nextPage(paginator))}
    }
    fun filterHistory(filter:String) {
        require(filter in setOf("all","in_progress","completed"))
        set{it.copy(historyFilter=filter,historyRows=emptyList(),nextHistoryPage=null,historySummaryRows=null)}
        load(Page.HISTORY)
    }
    fun filterHistoryExamScope(scope:String) {
        require(scope in setOf("current","all"))
        set{it.copy(historyExamScope=scope,historyRows=emptyList(),nextHistoryPage=null,historySummaryRows=null)}
        load(Page.HISTORY)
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
    fun requestCenterLive()=set{it.copy(centerLive=true)}
    fun consumeCenterLive()=set{it.copy(centerLive=false)}
    suspend fun centerTests(slug:String,kind:String,query:String,page:Int,subject:Long,topic:Long,access:String="all",sort:String="newest"):JSONObject {
        require(_ui.value.exams.any { it.slug==slug } && page>0)
        require(kind in setOf("","full","subject","topic","pyq","expert","live") && access in setOf("all","free","premium") && sort in setOf("newest","oldest"))
        val mode=if(kind=="live")"live" else "mock"
        val type=if(kind.isNotBlank() && kind!="live")"&type=$kind" else ""
        val term=if(query.isBlank())"" else "&q="+java.net.URLEncoder.encode(query,"UTF-8")
            .replace("*","%2A").replace(".","%2E")
        val scope=when(kind){
            "subject" -> {require(subject>0); "&subject_id=$subject"}
            "topic" -> {require(subject>0 && topic>0); "&subject_id=$subject&topic_id=$topic"}
            else -> ""
        }
        val tests=api.get("student/exams/$slug/mocks?mode=$mode&page=$page&per_page=12$type$term$scope&access=$access&sort=$sort").dataObj()
        val premium=api.get("billing/entitlement").dataObj().getBoolean("premium")
        return tests.put("center_premium",premium)
    }
    suspend fun centerSyllabus(slug:String):JSONObject {
        require(_ui.value.exams.any { it.slug==slug })
        return api.get("exams/$slug/syllabus").dataObj().getJSONObject("syllabus")
    }
    fun openMock(mock:JSONObject,slug:String=_ui.value.examSlug) {
        set{it.copy(selectedMock=mock,instructionSlug=slug,fromCenter=it.currentPage==Page.CENTER,pagePayloads=it.pagePayloads-Page.INSTRUCTIONS)}
    }
    fun startMock(done:()->Unit)=task{
        val s=_ui.value;val slug=s.instructionSlug.ifBlank{s.examSlug}
        require(slug.isNotBlank()&&s.selectedMock.long("id")>0)
        val version=s.payload.long("version_id")
        require(version>0)
        val d=api.post("exams/$slug/mocks/${s.selectedMock.long("id")}/attempts",json(
            "selected_exam_slug" to slug,"instruction_version_id" to version,"instructions_accepted" to true)).dataObj()
        enterSession(d,SessionKind.MOCK);done()
    }
    /** Starts a fresh attempt for the released result's mock; server cooling/eligibility still applies. */
    fun retryMock(mockId:Long,done:()->Unit)=task{
        val s=_ui.value
        val slug=if(s.selectedMock.long("id")==mockId)s.instructionSlug.ifBlank{s.examSlug} else s.examSlug
        require(slug.isNotBlank()&&mockId>0)
        val d=api.post("exams/$slug/mocks/$mockId/attempts",json("selected_exam_slug" to slug)).dataObj()
        enterSession(d,SessionKind.MOCK);done()
    }
    fun preparePractice(mode:String="weakness",conceptId:Long=0L){
        if(mode !in listOf("weakness","coverage_gap","smart_mixed","subject","topic"))return
        set{it.copy(practiceModePreset=mode,practiceConceptId=conceptId.coerceAtLeast(0L))}
    }
    fun startPractice(mode:String,subject:Long?,topic:Long?,concept:Long?,count:Int,difficulty:String,
                      onAvailability:(Int)->Unit,done:()->Unit)=task{
        val exam=_ui.value.examSlug;require(exam.isNotBlank())
        if(mode in setOf("subject","topic") && subject==null)throw IllegalArgumentException("Select a subject first")
        if(mode=="topic"&&topic==null)throw IllegalArgumentException("Select a topic first")
        val body=json("mode" to mode,"difficulty" to difficulty,"question_count" to count,"check_size" to true)
        if(mode=="subject" || mode=="topic")body.put("subject_id",subject)
        if(mode=="topic")body.put("topic_id",topic)
        if(mode !in setOf("subject","topic") && concept!=null)body.put("concept_id",concept)
        val epoch=pageEpoch
        val response=try{api.post("exams/$exam/practice/sessions",body).dataObj()}
        catch(e:ApiError){
            if(e.code !in setOf("PRACTICE_QUESTION_SHORTAGE","PRACTICE_NO_ELIGIBLE_CONCEPTS"))throw e
            if(epoch==pageEpoch)onAvailability(0)
            return@task
        }
        if(epoch!=pageEpoch || exam!=_ui.value.examSlug)return@task
        if(response.has("available")){onAvailability(response.optInt("available"));return@task}
        val d=response.getJSONObject("session")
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
        timingAttemptId=0L;timingPosition=0;timingStartedAtMs=0L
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
    private fun historyPath(page:Int=1,perPage:Int=20):String {
        val state=_ui.value
        val params=mutableListOf("page=$page","per_page=$perPage")
        if(state.historyFilter!="all")params+="status=${state.historyFilter}"
        if(state.historyExamScope=="current" && state.examId>0)params+="exam_id=${state.examId}"
        return "attempts?${params.joinToString("&")}"
    }
    private suspend fun loadAllHistorySummaryRows():List<JSONObject>{
        val first=api.get(historyPath(1,50)).dataObj()
        val rows=paginatorRows(first).toMutableList()
        val last=first.optInt("last_page",1).coerceAtLeast(1)
        for(page in 2..last)rows+=paginatorRows(api.get(historyPath(page,50)).dataObj())
        return rows
    }
    private fun reviewPath()=SessionWirePolicy.review(_ui.value.sessionKind,sessionId(),_ui.value.reviewPosition)
    private suspend fun reviewIndex(id:Long,filter:String="all"):List<JSONObject>{
        val query=if(filter=="all")"" else "&classification=$filter"
        val first=api.get("attempts/$id/review?per_page=100$query").dataObj()
        val pages=first.obj("pagination").optInt("last_page",1).coerceIn(1,10)
        val rows=first.array("questions").objects().toMutableList()
        for(page in 2..pages)rows+=api.get("attempts/$id/review?page=$page&per_page=100$query").dataObj().array("questions").objects()
        return rows
    }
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
            if(s.sessionKind==SessionKind.MOCK && timingVisible && s.session.string("status")=="active" &&
                (timingAttemptId!=originalId || timingPosition!=s.position || timingStartedAtMs==0L)) {
                timingAttemptId=originalId;timingPosition=s.position;timingStartedAtMs=SystemClock.elapsedRealtime()
            }
        }
    }
    private suspend fun flushQuestionTimingLocked(){
        val state=_ui.value;val id=sessionId()
        if(state.sessionKind!=SessionKind.MOCK||id<=0)return
        val now=SystemClock.elapsedRealtime()
        if(timingAttemptId==id&&timingPosition==state.position&&timingStartedAtMs>0L){
            val seconds=((now-timingStartedAtMs)/1000).toInt().coerceAtLeast(0)
            if(seconds>0){var left=seconds;while(left>0){val part=minOf(60,left)
                pendingTiming+=json("attempt_id" to id,"position" to state.position,"duration_seconds" to part,
                    "segment_id" to UUID.randomUUID().toString());left-=part}
                timingStartedAtMs+=seconds*1000L}
        }
        while(pendingTiming.isNotEmpty()){
            val item=pendingTiming.first();val eventAttempt=item.long("attempt_id")
            try{api.post("attempts/$eventAttempt/timing",JSONObject(item.toString()).apply{remove("attempt_id")});pendingTiming.removeAt(0)}
            catch(e:CancellationException){throw e}catch(_:Exception){break}
        }
    }
    fun flushQuestionTiming()=task{sessionWrite.withLock{flushQuestionTimingLocked()}}
    fun setQuestionTimingVisible(visible:Boolean)=task{sessionWrite.withLock{
        if(!visible){flushQuestionTimingLocked();timingVisible=false;timingStartedAtMs=0L}
        else{timingVisible=true;val state=_ui.value;if(state.currentPage==Page.PLAYER&&state.sessionKind==SessionKind.MOCK&&
            state.session.string("status")=="active"){timingAttemptId=sessionId();timingPosition=state.position;timingStartedAtMs=SystemClock.elapsedRealtime()}}
    }}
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
            flushQuestionTimingLocked();timingStartedAtMs=0L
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
        flushQuestionTimingLocked();timingStartedAtMs=0L
        set{it.copy(position=position)};fetchQuestionInternal()
    }}
    fun submit(done:()->Unit)=task{sessionWrite.withLock {
        if(_ui.value.dirty)throw IllegalStateException("Save the current answer before submitting")
        if(!SessionWirePolicy.canSubmit(_ui.value.session.string("status"),_ui.value.dirty))
            throw IllegalStateException("Session is not active. Refresh before submitting")
        flushQuestionTimingLocked();timingStartedAtMs=0L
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
    /** Review index and classification filters use the same released result rows for every plan. */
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
        val entries=reviewIndex(id)
        val positions=entries.map{it.optInt("position")}.filter{it>0}
        val statuses=entries.associate{it.optInt("position") to it.string("classification")}
        set{it.copy(reviewPositions=positions,reviewLimited=false,reviewLimit=positions.size,
            reviewStatusByPosition=statuses,reviewFilter="all")}
        if(positions.isNotEmpty())reviewAt(positions.first())
        else set{it.copy(review=JSONObject(),info="Review currently unavailable")}
    }
    fun setReviewFilter(filter:String)=task {
        val allowed=setOf("all","correct","wrong","explicit_skip","visited_blank","not_visited")
        require(filter in allowed)
        val id=sessionId();if(id<=0)return@task
        val entries=reviewIndex(id,filter)
        if(id!=sessionId())return@task
        val positions=entries.map{it.optInt("position")}.filter{it>0}
        set{it.copy(reviewFilter=filter,reviewPositions=positions,
            reviewStatusByPosition=entries.associate{row->row.optInt("position") to row.string("classification")})}
        if(positions.isNotEmpty())reviewAt(positions.first()) else set{it.copy(review=JSONObject())}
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
        val classification=item.string("classification")
        set{it.copy(review=d,reviewImages=emptyMap(),bookmarkSaved=false,
            reviewStatusByPosition=it.reviewStatusByPosition+(position to classification))}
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
        val data=sessionWrite.withLock {if(kind==SessionKind.MOCK&&!paused){flushQuestionTimingLocked();timingStartedAtMs=0L}
            api.post(path).dataObj()}
        if(kind==SessionKind.MOCK&&paused&&data.string("status")=="active"){
            timingAttemptId=id;timingPosition=_ui.value.position;timingStartedAtMs=SystemClock.elapsedRealtime()
        }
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
