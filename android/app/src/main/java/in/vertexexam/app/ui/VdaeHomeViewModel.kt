package `in`.vertexexam.app.ui

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import `in`.vertexexam.app.data.VdaeRemoteRepository
import `in`.vertexexam.core.sdui.UiScreen
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

/** HOME-only UI gate. A running PLAYER never observes or renders the remote HOME state. */
@HiltViewModel
class VdaeHomeViewModel @Inject constructor(val repository: VdaeRemoteRepository) : ViewModel() {
    private val _preview = MutableStateFlow<UiScreen?>(null)
    val preview = _preview.asStateFlow()
    private val _previewError = MutableStateFlow<String?>(null)
    val previewError = _previewError.asStateFlow()
    init {
        viewModelScope.launch {
            repository.warmCache()
            repository.refresh()
        }
    }
    fun onResume() { viewModelScope.launch { repository.refresh() } }
    fun openPreview(code: String) {
        viewModelScope.launch {
            try {
                _previewError.value = null
                _preview.value = repository.redeemPreview(code)
            } catch (e: CancellationException) { throw e }
            catch (_: Exception) { _previewError.value = "Preview code invalid, expired or incompatible." }
        }
    }
    fun closePreview() { _preview.value = null; _previewError.value = null }
}
