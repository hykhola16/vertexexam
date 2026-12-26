package `in`.vertexexam.app.ui

import `in`.vertexexam.app.data.ApiClient
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import org.json.JSONObject
import javax.inject.Inject

data class UI04WeaknessExtras(
    val key:String="",
    val priorities:JSONObject?=null,
    val recovery:JSONObject?=null,
    val practiceInput:JSONObject?=null
)

@HiltViewModel
class UI04WeaknessDashboardDataViewModel @Inject constructor(
    private val api:ApiClient
):ViewModel(){
    private val _data=MutableStateFlow(UI04WeaknessExtras())
    val data=_data.asStateFlow()
    private var generation=0L

    fun invalidate(){generation++;_data.value=UI04WeaknessExtras()}
    fun refresh(slug:String,studentId:String,force:Boolean=false){
        if(slug.isBlank()||studentId.isBlank()){invalidate();return}
        val key="$studentId|$slug"
        if(!force&&_data.value.key==key)return
        generation++
        val current=generation
        _data.value=UI04WeaknessExtras(key=key)
        viewModelScope.launch {
            suspend fun get(path:String):JSONObject?=try{api.get(path).dataObjOrArray()}
                catch(e:CancellationException){throw e}catch(_:Exception){null}
            val (priorities,recovery,practiceInput)=coroutineScope {
                val p=async{get("exams/$slug/weakness/priorities")}
                val r=async{get("exams/$slug/recovery")}
                val q=async{get("exams/$slug/weakness/practice-input")}
                Triple(p.await(),r.await(),q.await())
            }
            if(generation==current)_data.value=UI04WeaknessExtras(key,priorities,recovery,practiceInput)
        }
    }
}
