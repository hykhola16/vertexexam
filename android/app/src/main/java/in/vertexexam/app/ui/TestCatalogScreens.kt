package `in`.vertexexam.app.ui

import `in`.vertexexam.core.sdui.ScreenPresentation
import androidx.compose.runtime.Composable

/** UI-03: visual-only adapters. All business logic remains in the existing NativeViewModel.
 *  Protected player / practice / result / review Composables are not modified by UI-03.
 */
@Composable internal fun HomeScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    UI02HomeDashboard(s,vm,go)
}

@Composable internal fun CenterScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null) {
    UI03CenterScreen(s,vm,go,presentation)
}

@Composable internal fun MocksScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit,
    presentation:ScreenPresentation?=null) {
    UI03MocksScreen(s,vm,go,presentation)
}

@Composable internal fun InstructionsScreen(s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit) {
    UI03InstructionsScreen(s,vm,go)
}
