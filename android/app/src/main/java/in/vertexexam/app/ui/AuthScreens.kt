package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.*
import `in`.vertexexam.core.designsystem.*
import androidx.compose.foundation.Image
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import kotlinx.coroutines.delay
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavHostController
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import android.os.SystemClock
import java.time.Instant
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import org.json.JSONArray
import org.json.JSONObject

@Composable internal fun Welcome(go:(Page)->Unit) { ScrollPage {
    Spacer(Modifier.height(16.dp))
    Image(painterResource(R.drawable.vertex_brand_logo),"Official Vertex Exam logo",Modifier.size(114.dp).align(Alignment.CenterHorizontally))
    PageTitle("Vertex Exam","तैयारी आज, बेहतर कल के लिए")
    Image(painterResource(R.drawable.welcome_student),"Students studying",Modifier.fillMaxWidth().height(225.dp),contentScale=ContentScale.Fit)
    Hero("Mock Test • Smart Practice","कमज़ोरी पहचानें, अभ्यास करें, तैयारी बेहतर बनाएँ",R.drawable.feature_mock_test)
    Primary("Get Started"){go(Page.REGISTER)}
    Outline("Already have an account? Login"){go(Page.LOGIN)}
} }

@Composable internal fun AuthScreen(page:Page,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    var name by remember(page){mutableStateOf("")}
    var phone by remember(page){mutableStateOf("")}
    var password by remember(page){mutableStateOf("")}
    var otp by remember(page){mutableStateOf("")}
    var newPassword by remember(page){mutableStateOf("")}
    var otpMode by remember(page){mutableStateOf(false)}
    var accepted by remember(page){mutableStateOf(false)}
    ScrollPage {
        Image(painterResource(R.drawable.vertex_brand_logo),"Official Vertex Exam logo",Modifier.size(90.dp).align(Alignment.CenterHorizontally))
        PageTitle(when(page){Page.LOGIN->"Welcome Back";Page.REGISTER->"Create Account";Page.OTP->"Verify OTP";else->"Reset Password"})
        when(page){
            Page.LOGIN -> Panel("") {
                if(!otpMode) {
                    SecureInput(phone,{phone=it},"Mobile number or verified email")
                    SecureInput(password,{password=it},"Password",hidden=true)
                    Primary("Login",!s.busy && phone.isNotBlank() && password.isNotBlank()){
                        vm.passwordLogin(phone,password){go(Page.HOME)}
                    }
                } else {
                    SecureInput(phone,{phone=it},"Mobile number",number=true)
                    Primary("Send WhatsApp OTP",!s.busy && phone.length>=10){vm.beginOtp(phone,"login"){go(Page.OTP)}}
                }
                Outline(if(otpMode)"Use password login" else "Login with OTP"){otpMode=!otpMode}
                TextButton({go(Page.FORGOT)}){Text("Forgot password?")}
                TextButton({go(Page.REGISTER)}){Text("Create new account")}
            }
            Page.REGISTER -> Panel("Student Registration") {
                SecureInput(name,{name=it},"Full name")
                SecureInput(phone,{phone=it},"Mobile number",number=true)
                SecureInput(password,{password=it},"Password (8+ characters)",hidden=true)
                Text("Exam selection can be changed after registration",color=inkMuted,style=MaterialTheme.typography.bodySmall)
                s.exams.forEach{exam -> Row(Modifier.fillMaxWidth().clickable { vm.chooseExam(exam) }.padding(5.dp),
                    verticalAlignment=Alignment.CenterVertically){
                    RadioButton(selected=exam.slug==s.examSlug,onClick={vm.chooseExam(exam)})
                    Text(exam.name)
                }}
                Row(verticalAlignment=Alignment.CenterVertically){Checkbox(accepted,{accepted=it});Text("I accept Terms and Privacy Policy",style=MaterialTheme.typography.bodySmall)}
                Primary("Register & Send OTP",!s.busy && accepted && name.length>1 && phone.length>=10 && password.length>=8){
                    vm.registerStart(name,phone,password,s.examSlug){go(Page.OTP)}
                }
                TextButton({go(Page.LOGIN)}){Text("Already registered? Login")}
            }
            Page.OTP -> Panel("WhatsApp OTP") {
                Text("6-digit code • ${s.otpPhone}",color=inkMuted)
                BasicTextField(value=otp,onValueChange={otp=it.filter(Char::isDigit).take(6)},
                    keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.NumberPassword),
                    singleLine=true,modifier=Modifier.fillMaxWidth().semantics{contentDescription="6 digit OTP"},
                    decorationBox={inner ->
                        Column {
                            Row(horizontalArrangement=Arrangement.spacedBy(5.dp)) {
                                (0..5).forEach {index->
                                    Box(Modifier.weight(1f).height(56.dp).border(1.dp,fadeBlue,RoundedCornerShape(12.dp)),
                                        contentAlignment=Alignment.Center){
                                        Text(otp.getOrNull(index)?.toString() ?: "·",color=textInk,
                                            style=MaterialTheme.typography.titleLarge)
                                    }
                                }
                            }
                            // The real accessible text field remains in the focus hierarchy.
                            Box(Modifier.size(1.dp)){inner()}
                        }
                    })
                Primary("Verify",!s.busy && otp.length==6){
                    vm.verifyOtp(otp){go(Page.HOME)}
                }
                var remaining by remember(s.otpResendAfter){mutableLongStateOf(0L)}
                LaunchedEffect(s.otpResendAfter) {
                    do {remaining=((s.otpResendAfter-System.currentTimeMillis()+999L)/1000L).coerceAtLeast(0L)
                        if(remaining>0L)delay(1_000L)
                    } while(remaining>0L)
                }
                Outline(if(remaining>0)"Resend after ${remaining}s" else "Resend OTP",
                    !s.busy && remaining==0L,onClick={vm::resendOtp})
                if(s.otpPurpose=="forgot" && s.payload.string("reset_token").isNotBlank()){
                    SecureInput(newPassword,{newPassword=it},"New password",hidden=true)
                    Primary("Set New Password",newPassword.length>=8){vm.finishPasswordReset(newPassword){go(Page.LOGIN)}}
                }
            }
            Page.FORGOT -> Panel("Reset Password") {
                SecureInput(phone,{phone=it},"Registered mobile number",number=true)
                Primary("Send Password Reset OTP",!s.busy && phone.length>=10){vm.beginOtp(phone,"forgot"){go(Page.OTP)}}
                TextButton({go(Page.LOGIN)}){Text("Back to Login")}
            }
            else -> Unit
        }
    }
}
