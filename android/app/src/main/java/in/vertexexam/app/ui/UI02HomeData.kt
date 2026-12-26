package `in`.vertexexam.app.ui

import `in`.vertexexam.app.data.ApiClient
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import org.json.JSONObject
import javax.inject.Inject

/** Optional requests can fail independently, leaving only the affected cards empty. */
data class UI02HomeSnapshot(
    val key:String="",
    val liveMocks:JSONObject?=null,
    val analytics:JSONObject?=null,
    val weakness:JSONObject?=null,
    val attempts:JSONObject?=null,
    val practiceProgress:JSONObject?=null,
    val unreadNotifications:Boolean?=null
)

@HiltViewModel
class UI02HomeDataViewModel @Inject constructor(private val api:ApiClient):ViewModel() {
    private val _data=MutableStateFlow(UI02HomeSnapshot())
    val data=_data.asStateFlow()
    private var job:Job?=null
    private var generation=0L

    fun invalidate() {
        generation++
        job?.cancel()
        job=null
        _data.value=UI02HomeSnapshot()
    }

    fun refresh(examSlug:String,examId:Long,studentKey:String) {
        // Tied to the authenticated identity and selected exam. No cross-account stale values.
        if(examSlug.isBlank() || studentKey.isBlank()) {invalidate();return}
        val key="$studentKey|$examSlug|$examId"
        if(_data.value.key==key && job?.isActive!=true) return
        if(_data.value.key==key && job?.isActive==true) return
        generation++
        val current=generation
        job?.cancel()
        _data.value=UI02HomeSnapshot(key=key)
        job=viewModelScope.launch {
            suspend fun get(path:String):JSONObject? = try {
                api.get(path).dataObjOrArray()
            } catch(e:CancellationException){throw e} catch(_:Exception){null}
            fun stillCurrent()=generation==current
            val live=get("exams/$examSlug/mocks?type=live")
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(liveMocks=live)
            val analytics=get("student/analytics/progress"+(if(examId>0)"?exam_id=$examId" else ""))
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(analytics=analytics)
            val weakness=get("exams/$examSlug/weakness")
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(weakness=weakness)
            val attempts=get("attempts")
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(attempts=attempts)
            val practiceProgress=get("exams/$examSlug/practice/progress")
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(practiceProgress=practiceProgress)
            val notifications=get("student/notifications?per_page=20")
            if(!stillCurrent())return@launch
            _data.value=_data.value.copy(unreadNotifications=notifications?.list()?.any{it.opt("read_at")==null || it.isNull("read_at")==true})
        }
    }
}
