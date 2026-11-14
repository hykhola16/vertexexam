package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Run on emulator/phone after a successful debug build; not a JVM-only mock. */
class UI01OnboardingSmokeTest {
    @get:Rule val compose=createComposeRule()

    @Test fun getStartedNavigatesToRealRegistrationRoute() {
        var route:Page?=null
        compose.setContent{VertexTheme{Welcome{route=it}}}
        compose.onNodeWithText("Get Started").performClick()
        compose.runOnIdle {check(route==Page.REGISTER)}
    }

    @Test fun loginButtonNavigatesToRealLoginRoute() {
        var route:Page?=null
        compose.setContent{VertexTheme{Welcome{route=it}}}
        compose.onNodeWithText("Login to Your Account").performClick()
        compose.runOnIdle {check(route==Page.LOGIN)}
    }

    @Test fun featureGridIsPresent() {
        compose.setContent{VertexTheme{Welcome{}}}
        compose.onNodeWithText("Smart Practice").assertExists()
        compose.onNodeWithText("Mock Tests").assertExists()
        compose.onNodeWithText("Find Weakness").assertExists()
    }
}
