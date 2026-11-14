package `in`.vertexexam.app.ui

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import `in`.vertexexam.app.data.VdaeScreenPresentationRepository
import kotlinx.coroutines.launch
import kotlinx.coroutines.Job
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import `in`.vertexexam.core.sdui.ScreenPresentation
import javax.inject.Inject

@HiltViewModel
class VdaeScreenPresentationViewModel @Inject constructor(
    val repository: VdaeScreenPresentationRepository
) : ViewModel() {
    private val _draft=MutableStateFlow<ScreenPresentation?>(null)
    val draft=_draft.asStateFlow()
    private val _draftImages=MutableStateFlow<Map<Int,ByteArray>>(emptyMap())
    val draftImages=_draftImages.asStateFlow()
    private val _error=MutableStateFlow<String?>(null)
    val error=_error.asStateFlow()
    private var previewJob: Job? = null
    private var previewGeneration = 0L
    fun openPreview(code:String) {
        previewJob?.cancel()
        val generation = ++previewGeneration
        _draft.value = null
        _draftImages.value = emptyMap()
        _error.value = null
        previewJob = viewModelScope.launch {
            try {
                val redemption=repository.redeemDraft(code)
                ensureActive()
                if (generation == previewGeneration) {
                    _draftImages.value=redemption.images
                    _draft.value=redemption.screen
                }
            } catch(e:CancellationException){throw e}
            catch(_:Exception){ if (generation == previewGeneration)
                _error.value="Invalid, used or expired preview code." }
        }
    }
    fun closePreview(){
        ++previewGeneration
        previewJob?.cancel()
        previewJob=null
        _draft.value=null
        _draftImages.value=emptyMap()
        _error.value=null
    }
    init { viewModelScope.launch { repository.warmCache(); repository.refresh() } }
    fun onResumeOrNavigate() { viewModelScope.launch { repository.refresh() } }
}
