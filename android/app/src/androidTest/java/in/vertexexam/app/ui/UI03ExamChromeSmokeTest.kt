package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Run on emulator/connected Android; it is NOT executed by source-only checks. */
class UI03ExamChromeSmokeTest {
    @get:Rule val compose=createComposeRule()

    @Test fun approvedTestsBottomNavigationRetainsExistingRoutes() {
        var target:Page?=null
        compose.setContent { VertexTheme { UI03ExamBottomNavigation(Page.CENTER) {target=it} } }
        compose.onNodeWithText("Home").assertExists().performClick()
        compose.runOnIdle {check(target==Page.HOME)}
        compose.onNodeWithText("Weakness").performClick()
        compose.runOnIdle {check(target==Page.WEAKNESS)}
        compose.onNodeWithText("Results").performClick()
        compose.runOnIdle {check(target==Page.HISTORY)}
    }

    @Test fun instructionsBackReturnsToMockListing() {
        var target:Page?=null
        compose.setContent { VertexTheme { UI03ExamHeader(Page.INSTRUCTIONS) {target=it} } }
        compose.onNodeWithContentDescription("Back").assertExists().performClick()
        compose.runOnIdle {check(target==Page.MOCKS)}
    }

    @Test fun mockListingBackReturnsToTestCenter() {
        var target:Page?=null
        compose.setContent { VertexTheme { UI03ExamHeader(Page.MOCKS) {target=it} } }
        compose.onNodeWithContentDescription("Back").assertExists().performClick()
        compose.runOnIdle {check(target==Page.CENTER)}
    }
}
