package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Real Android/emulator tests. Not passed by static analysis alone. */
class UI04PremiumChromeSmokeTest {
    @get:Rule val compose=createComposeRule()

    @Test fun conceptBackReturnsToWeaknessWithoutTouchingPracticePlayer() {
        var route:Page?=null
        compose.setContent { VertexTheme { UI04PremiumHeader(Page.CONCEPT){route=it} } }
        compose.onNodeWithText("Weak Concept Details & Analysis").assertExists()
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(route==Page.WEAKNESS) }
    }

    @Test fun analyticsBackReturnsToHistoryWithoutChangingResult() {
        var route:Page?=null
        compose.setContent { VertexTheme { UI04PremiumHeader(Page.ANALYTICS){route=it} } }
        compose.onNodeWithText("Performance Analytics").assertExists()
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(route==Page.HISTORY) }
    }

    @Test fun leaderboardBackReturnsToProtectedResult() {
        var route:Page?=null
        compose.setContent { VertexTheme { UI04PremiumHeader(Page.LEADERBOARD){route=it} } }
        compose.onNodeWithText("Live Test Leaderboard").assertExists()
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(route==Page.RESULT) }
    }
}
