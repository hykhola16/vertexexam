package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Device/emulator-only test. Requires :app:connectedDebugAndroidTest to execute. */
class UI02ChromeSmokeTest {
    @get:Rule val compose=createComposeRule()

    @Test fun bottomTabsKeepOriginalDestinations() {
        var selected:Page?=null
        compose.setContent { VertexTheme { UI02BottomNavigation(Page.HOME) { selected=it } } }
        compose.onNodeWithText("Tests").assertExists().performClick()
        compose.runOnIdle {check(selected==Page.CENTER)}
        compose.onNodeWithText("Weakness").performClick()
        compose.runOnIdle {check(selected==Page.WEAKNESS)}
        compose.onNodeWithText("Results").performClick()
        compose.runOnIdle {check(selected==Page.HISTORY)}
        compose.onNodeWithText("Profile").performClick()
        compose.runOnIdle {check(selected==Page.PROFILE)}
    }
}
