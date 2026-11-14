package `in`.vertexexam.app.ui

import androidx.compose.ui.test.assertExists
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import `in`.vertexexam.core.designsystem.VertexTheme
import org.junit.Rule
import org.junit.Test

/** Requires actual Android/emulator execution; source presence alone is not a PASS. */
class UI05AccountChromeSmokeTest {
    @get:Rule val compose=createComposeRule()
    @Test fun profileBackGoesHome() {
        var destination:Page?=null
        compose.setContent { VertexTheme { UI05AccountHeader(Page.PROFILE,{destination=it},{}) } }
        compose.onNodeWithText("My Profile").assertExists()
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(destination==Page.HOME) }
    }
    @Test fun billingBackGoesProfile() {
        var destination:Page?=null
        compose.setContent { VertexTheme { UI05AccountHeader(Page.PLANS,{destination=it},{}) } }
        compose.onNodeWithText("Plans & Billing").assertExists()
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(destination==Page.PROFILE) }
    }
    @Test fun editProfileBackGoesProfile() {
        var destination:Page?=null
        compose.setContent { VertexTheme { UI05AccountHeader(Page.EDIT_PROFILE,{destination=it},{}) } }
        compose.onNodeWithContentDescription("Back").performClick()
        compose.runOnIdle { check(destination==Page.PROFILE) }
    }
}
