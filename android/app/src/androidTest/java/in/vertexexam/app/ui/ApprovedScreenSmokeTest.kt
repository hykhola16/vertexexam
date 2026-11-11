package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Real device/emulator test. NOT executed by the offline contract suite. */
class ApprovedScreenSmokeTest {
    @get:Rule val compose=createComposeRule()

    @Test fun welcomeRendersOfficialLogoAndWorks() {
        var target:Page?=null
        compose.setContent {VertexTheme {Welcome{target=it}}}
        compose.onNodeWithContentDescription("Official Vertex Exam logo").assertExists()
        compose.onNodeWithText("Get Started").performClick()
        compose.runOnIdle { check(target==Page.REGISTER) }
    }
    @Test fun sharedButtonIsRealAction() {
        var pressed=false
        compose.setContent{VertexTheme {Primary("Mock Test",true){pressed=true}}}
        compose.onNodeWithText("Mock Test").performClick()
        compose.runOnIdle{check(pressed)}
    }
}
