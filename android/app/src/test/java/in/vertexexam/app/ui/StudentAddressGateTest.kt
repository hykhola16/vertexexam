package `in`.vertexexam.app.ui

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class StudentAddressGateTest {
    @Test fun incomplete_address_does_not_rewrite_student_navigation() {
        listOf(Page.HOME,Page.CENTER,Page.PROFILE,Page.LOGIN,Page.REGISTER).forEach { requested ->
            assertEquals(requested,guardedStudentDestination(true,false,requested))
        }
        assertEquals(Page.ADDRESS_CHANGE,guardedStudentDestination(true,false,Page.ADDRESS_CHANGE))
    }

    @Test fun completed_or_signed_out_navigation_is_not_rewritten() {
        assertEquals(Page.HOME,guardedStudentDestination(true,true,Page.HOME))
        assertEquals(Page.LOGIN,guardedStudentDestination(false,false,Page.LOGIN))
    }

    @Test fun website_equivalent_required_address_fields_are_enforced() {
        assertFalse(isStudentAddressValid("haryana_village",1,2,0,"","",""))
        assertTrue(isStudentAddressValid("haryana_village",1,2,3,"","",""))
        assertFalse(isStudentAddressValid("haryana_urban",1,0,0," ","",""))
        assertTrue(isStudentAddressValid("haryana_urban",1,0,0,"Rewari","",""))
        assertFalse(isStudentAddressValid("other",0,0,0,"","Rajasthan"," "))
        assertTrue(isStudentAddressValid("other",0,0,0,"","Rajasthan","Jaipur"))
        assertFalse(isStudentAddressValid("unknown",1,2,3,"City","State","District"))
    }
}
