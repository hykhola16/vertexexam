package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import `in`.vertexexam.app.data.string
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay

private data class WelcomeFeature(val title:String,val detail:String,val drawable:Int?,val iconColor:Color)
private val welcomeFeatures=listOf(
    WelcomeFeature("Mock Tests","Exam Like Experience",R.drawable.feature_mock_test,Color(0xFF075EF0)),
    WelcomeFeature("Live Tests","Compete & Improve",R.drawable.feature_live_test,Color(0xFFEF7040)),
    WelcomeFeature("Find Weakness","Know Your Gaps",R.drawable.feature_weakness,Color(0xFF7952CE)),
    WelcomeFeature("Smart Practice","Personalized Questions",R.drawable.feature_smart_practice,Color(0xFF13A984)),
    WelcomeFeature("Detailed Analysis","Track Your Progress",R.drawable.feature_analytics,Color(0xFFFF5471)),
    WelcomeFeature("Recovery & Revision","Turn Weakness Into Strength",R.drawable.feature_revision,Color(0xFFF0AD1D)),
    WelcomeFeature("Multiple Exams","SSC, Banking, Railway & More",R.drawable.feature_exams,Color(0xFF075EF0)),
    WelcomeFeature("Learn from Videos","Coming Soon",null,Color(0xFF13A984))
)
private fun authLabel(locale:String,en:String,hi:String):String=if(locale=="hi")hi else en

/** UI-01: current Welcome routes to existing REGISTER / LOGIN, without changing authentication. */
@Composable internal fun Welcome(locale:String="en",onLocaleChange:(String)->Unit={},go:(Page)->Unit) {
    UI01Scaffold {
        UI01BrandHeader(showLanguage=true,locale=locale,onLanguage=onLocaleChange)
        BoxWithConstraints(Modifier.fillMaxWidth().height(307.dp).clip(RoundedCornerShape(27.dp))
             .background(Brush.linearGradient(listOf(MaterialTheme.colorScheme.background,
                 MaterialTheme.colorScheme.surfaceVariant,MaterialTheme.colorScheme.primaryContainer)))) {
            val fullWidth=maxWidth
            Box(Modifier.size(270.dp).align(Alignment.TopEnd).offset(x=42.dp,y=(-25).dp)
                .background(MaterialTheme.colorScheme.primaryContainer.copy(alpha=.8f),CircleShape))
            Image(painterResource(R.drawable.welcome_student),"Students studying",
                Modifier.align(Alignment.TopEnd).width(fullWidth*.57f).height(300.dp)
                    .clip(RoundedCornerShape(topStart=110.dp,bottomStart=24.dp)),contentScale=ContentScale.Crop)
            Column(Modifier.align(Alignment.TopStart).width(fullWidth*.57f).padding(start=15.dp,top=24.dp),
                verticalArrangement=Arrangement.spacedBy(5.dp)) {
                Text(authLabel(locale,"Your","आपकी"),fontSize=28.sp,lineHeight=30.sp,fontWeight=FontWeight.ExtraBold,color=ui01Navy)
                Text(authLabel(locale,"Success","सफलता"),fontSize=30.sp,lineHeight=32.sp,fontWeight=FontWeight.ExtraBold,color=ui01Blue)
                Text(authLabel(locale,"Our Focus","हमारा लक्ष्य"),fontSize=26.sp,lineHeight=29.sp,fontWeight=FontWeight.ExtraBold,color=ui01Navy)
                Text(authLabel(locale,"Smart Practice. Real Analysis. Better Results.","स्मार्ट अभ्यास। सही विश्लेषण। बेहतर परिणाम।"),
                    fontSize=12.sp,lineHeight=17.sp,color=ui01Muted)
            }
            Row(Modifier.align(Alignment.BottomStart).padding(start=12.dp,bottom=14.dp)
                .widthIn(max=247.dp).clip(RoundedCornerShape(15.dp))
                 .background(MaterialTheme.colorScheme.surface.copy(alpha=.96f)).padding(10.dp),
                verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                Icon(Icons.Default.TrackChanges,null,Modifier.size(33.dp),tint=ui01Blue)
                Text(authLabel(locale,"Ace Your\nCompetitive Exams","प्रतियोगी परीक्षाओं में सफलता पाएं"),Modifier.weight(1f),fontSize=12.sp,
                    lineHeight=15.sp,fontWeight=FontWeight.Bold,color=ui01Navy)
                Icon(Icons.Default.BarChart,null,Modifier.size(23.dp),tint=ui01Blue)
            }
        }
        Column(Modifier.fillMaxWidth(),verticalArrangement=Arrangement.spacedBy(14.dp)) {
            (0..1).forEach { rowIndex ->
                Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.spacedBy(3.dp)) {
                    welcomeFeatures.drop(rowIndex*4).take(4).forEach { f->
                        Column(Modifier.weight(1f),horizontalAlignment=Alignment.CenterHorizontally,
                            verticalArrangement=Arrangement.spacedBy(4.dp)) {
                            if(f.drawable!=null) {
                                Image(painterResource(f.drawable),f.title,Modifier.size(48.dp),contentScale=ContentScale.Fit)
                            } else {
                                Box(Modifier.size(48.dp).background(MaterialTheme.colorScheme.secondaryContainer,RoundedCornerShape(15.dp)),contentAlignment=Alignment.Center) {
                                    Icon(Icons.Default.PlayCircle,f.title,Modifier.size(29.dp),tint=f.iconColor)
                                }
                            }
                            Text(f.title,color=ui01Navy,fontWeight=FontWeight.Bold,fontSize=10.sp,
                                lineHeight=13.sp,textAlign=TextAlign.Center,minLines=2,maxLines=2)
                            Text(f.detail,color=ui01Muted,fontSize=9.sp,lineHeight=12.sp,
                                textAlign=TextAlign.Center,minLines=2,maxLines=3)
                        }
                    }
                }
            }
        }
        Row(Modifier.fillMaxWidth(),horizontalArrangement=Arrangement.Center,
            verticalAlignment=Alignment.CenterVertically) {
            (0..2).forEach { i->
                Box(Modifier.padding(horizontal=4.dp).size(if(i==0)9.dp else 7.dp)
                    .background(if(i==0)ui01Blue else Color(0xFFD6E0EF),CircleShape))
            }
        }
        if(locale=="hi") UI01Action("शुरू करें"){go(Page.REGISTER)}
        else UI01Action(L("Get Started")){go(Page.REGISTER)}
        if(locale=="hi") UI01OutlineAction("अपने खाते में लॉगिन करें"){go(Page.LOGIN)}
        else UI01OutlineAction(L("Login to Your Account")){go(Page.LOGIN)}
        UI01Footer()
    }
}

/** All seven UI-01 screens preserve the original VM methods / API payloads and route callbacks. */
@Composable internal fun AuthScreen(page:Page,s:NativeUiState,vm:NativeViewModel,go:(Page)->Unit){
    var name by remember(page){mutableStateOf("")}
    var phone by remember(page){mutableStateOf("")}
    var password by remember(page){mutableStateOf("")}
    var confirmPassword by remember(page){mutableStateOf("")}
    var otp by remember(page){mutableStateOf("")}
    var newPassword by remember(page){mutableStateOf("")}
    var confirmNewPassword by remember(page){mutableStateOf("")}
    var otpMode by remember(page){mutableStateOf(false)}
    var accepted by remember(page){mutableStateOf(false)}
    val resetVerified = page==Page.OTP && s.otpPurpose=="forgot" && s.payload.string("reset_token").isNotBlank()

    UI01Scaffold {
        UI01BrandHeader(onBack={
            go(when(page) {
                Page.LOGIN,Page.REGISTER -> Page.WELCOME
                Page.OTP -> when(s.otpPurpose) {"register"->Page.REGISTER;"forgot"->Page.FORGOT;else->Page.LOGIN}
                else -> Page.LOGIN
            })
        })
        when(page) {
            Page.LOGIN -> {
                Row(Modifier.fillMaxWidth().heightIn(min=160.dp),verticalAlignment=Alignment.CenterVertically) {
                    Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(6.dp)) {
                        Text(authLabel(s.locale,"Login to Your","लॉगिन करें"),color=ui01Navy,fontSize=26.sp,lineHeight=30.sp,fontWeight=FontWeight.ExtraBold)
                        Text(authLabel(s.locale,"Account","खाता"),color=ui01Blue,fontSize=31.sp,fontWeight=FontWeight.ExtraBold)
                        Text(authLabel(s.locale,"Access your tests, practice, results and performance anytime.","अपने टेस्ट, अभ्यास और परिणाम कभी भी देखें।"),
                            color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                    }
                    UI01Illustration(R.drawable.ui01_login_illustration,"Study checklist",
                        Modifier.weight(.96f).height(178.dp))
                }
                UI01Card {
                    UI01Field(if(otpMode)L("Mobile Number") else L("Mobile Number or Email"),phone,{phone=it.take(160)},
                        Icons.Default.Person,"Enter your mobile number${if(otpMode)"" else " or email"}",
                        keyboard=if(otpMode)KeyboardType.Phone else KeyboardType.Text)
                    if(!otpMode) {
                        UI01Field(L("Password"),password,{password=it},Icons.Default.Lock,
                            L("Enter your password"),secret=true)
                        Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically,
                            horizontalArrangement=Arrangement.SpaceBetween) {
                            Row(verticalAlignment=Alignment.CenterVertically) {
                                Icon(Icons.Default.CheckCircle,null,Modifier.size(17.dp),tint=ui01Blue)
                                Spacer(Modifier.width(6.dp))
                                Text(authLabel(s.locale,"Secure sign-in","सुरक्षित लॉगिन"),style=MaterialTheme.typography.bodySmall,color=ui01Navy)
                            }
                            TextButton(onClick={go(Page.FORGOT)}) {Text(authLabel(s.locale,"Forgot Password?","पासवर्ड भूल गए?"),color=ui01Blue)}
                        }
                        UI01Action(L("Login"),!s.busy && phone.isNotBlank() && password.isNotBlank()) {
                            vm.passwordLogin(phone,password){complete->go(Page.HOME)}
                        }
                    } else {
                        Text(authLabel(s.locale,"Receive a secure one-time password on your registered mobile number.","आपके पंजीकृत मोबाइल पर सुरक्षित OTP भेजा जाएगा।"),
                            color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                        UI01Action(L("Send WhatsApp OTP"),!s.busy && phone.length>=10) {
                            vm.beginOtp(phone,"login"){go(Page.OTP)}
                        }
                    }
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                        HorizontalDivider(Modifier.weight(1f),color=ui01Border)
                        Text(authLabel(s.locale,"   Or continue with   ","   या जारी रखें   "),color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                        HorizontalDivider(Modifier.weight(1f),color=ui01Border)
                    }
                    UI01OutlineAction(if(otpMode)L("Use Password Login") else L("Login with OTP")) {
                        otpMode=!otpMode
                        if(otpMode && phone.any {!it.isDigit()})phone=""
                    }
                    Surface(color=MaterialTheme.colorScheme.surfaceVariant,shape=RoundedCornerShape(15.dp)) {
                        Column(Modifier.fillMaxWidth().padding(13.dp),horizontalAlignment=Alignment.CenterHorizontally,
                            verticalArrangement=Arrangement.spacedBy(6.dp)) {
                            Text(authLabel(s.locale,"New to VertexExam?","VertexExam पर नए हैं?"),fontWeight=FontWeight.Bold,color=ui01Navy)
                            Text(authLabel(s.locale,"Create your account and start preparing today.","अपना खाता बनाकर आज से तैयारी शुरू करें।"),color=ui01Muted,
                                style=MaterialTheme.typography.bodySmall,textAlign=TextAlign.Center)
                            UI01OutlineAction(authLabel(s.locale,"Create New Account","नया खाता बनाएं")){go(Page.REGISTER)}
                        }
                    }
                }
            }
            Page.REGISTER -> {
                Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(authLabel(s.locale,"Create Your","अपना"),fontSize=25.sp,fontWeight=FontWeight.ExtraBold,color=ui01Navy)
                        Text(authLabel(s.locale,"Account","खाता बनाएं"),fontSize=30.sp,fontWeight=FontWeight.ExtraBold,color=ui01Blue)
                        Text(authLabel(s.locale,"Join VertexExam and begin smarter preparation.","VertexExam से जुड़कर बेहतर तैयारी शुरू करें।"),style=MaterialTheme.typography.bodySmall,color=ui01Muted)
                    }
                    UI01Illustration(R.drawable.welcome_student,"Student ready to learn",
                        Modifier.width(125.dp).height(158.dp).clip(RoundedCornerShape(24.dp)))
                }
                UI01Progress(listOf(L("Register"),L("Verify OTP"),L("Address")),0)
                UI01Card {
                    UI01Field(L("Full Name"),name,{name=it.take(120)},Icons.Default.Person,L("Enter your full name"))
                    UI01Field(L("Mobile Number"),phone,{phone=it.filter{c->c.isDigit()}.take(10)},
                        Icons.Default.PhoneAndroid,L("Enter your 10-digit mobile number"),keyboard=KeyboardType.Phone)
                    UI01Field(L("Password"),password,{password=it},Icons.Default.Lock,L("Create a strong password"),secret=true,
                        supporting=L("Minimum 8 characters"))
                    UI01Field(L("Confirm Password"),confirmPassword,{confirmPassword=it},Icons.Default.Lock,
                        L("Re-enter your password"),secret=true,error=confirmPassword.isNotEmpty() && confirmPassword!=password,
                        supporting=if(confirmPassword.isNotEmpty() && confirmPassword!=password) L("Passwords do not match") else null)
                    Text(authLabel(s.locale,"Choose Your Target Exam","अपनी लक्षित परीक्षा चुनें"),color=ui01Navy,fontWeight=FontWeight.Bold)
                    if(s.registrationExams.isEmpty()) Text(L("Exam catalog is loading. You can choose your exam later."),
                        style=MaterialTheme.typography.bodySmall,color=ui01Muted)
                    s.registrationExams.forEach { exam ->
                        val selectable=exam.selectable
                        Row(Modifier.fillMaxWidth().alpha(if(selectable) 1f else .52f).clip(RoundedCornerShape(12.dp))
                            .border(1.dp,if(exam.slug==s.examSlug)ui01Blue else ui01Border,RoundedCornerShape(12.dp))
                            .clickable(enabled=selectable) {vm.chooseRegistrationExam(exam)}.padding(8.dp),
                            verticalAlignment=Alignment.CenterVertically) {
                            if(selectable) RadioButton(selected=exam.slug==s.examSlug,onClick={vm.chooseRegistrationExam(exam)})
                            else Icon(Icons.Default.Lock,"Coming Soon",tint=ui01Muted,modifier=Modifier.size(20.dp))
                            Column(Modifier.weight(1f)) {
                                Text(exam.localizedName(s.locale).ifBlank {exam.slug},color=if(selectable)ui01Navy else ui01Muted,
                                    style=MaterialTheme.typography.bodyMedium)
                                Text(if(selectable) authLabel(s.locale,"Active","सक्रिय") else authLabel(s.locale,"Coming Soon","जल्द आ रहा है"),color=if(selectable)ui01Blue else ui01Muted,
                                    style=MaterialTheme.typography.labelSmall)
                            }
                        }
                    }
                    Text(authLabel(s.locale,"Preferred Language","पसंदीदा भाषा"),color=ui01Navy,fontWeight=FontWeight.Bold)
                    Row(horizontalArrangement=Arrangement.spacedBy(10.dp)) {
                        FilterChip(selected=s.locale=="hi",onClick={vm.setLocale("hi")},label={Text("हिन्दी")})
                        FilterChip(selected=s.locale=="en",onClick={vm.setLocale("en")},label={Text("English")})
                    }
                    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.CenterVertically) {
                        Checkbox(accepted,{accepted=it})
                        Text(authLabel(s.locale,"I accept the Terms and Privacy Policy","मैं नियम और गोपनीयता नीति स्वीकार करता/करती हूँ"),style=MaterialTheme.typography.bodySmall,color=ui01Navy)
                    }
                    Text(L("Exam and language can be changed later from profile settings."),
                        color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                    UI01Action(L("Register & Send OTP"),!s.busy && accepted && name.length>1 && phone.length>=10
                        && password.length>=8 && password==confirmPassword) {
                        vm.registerStart(name,phone,password,s.examSlug,s.locale){go(Page.OTP)}
                    }
                    TextButton(onClick={go(Page.LOGIN)},modifier=Modifier.align(Alignment.CenterHorizontally)) {
                    Text(authLabel(s.locale,"Already have an account? Login here","पहले से खाता है? यहाँ लॉगिन करें"),color=ui01Blue)
                    }
                }
            }
            Page.OTP -> {
                Row(Modifier.fillMaxWidth().heightIn(min=167.dp),verticalAlignment=Alignment.CenterVertically) {
                    Column(Modifier.weight(1f),verticalArrangement=Arrangement.spacedBy(5.dp)) {
                        Text(if(resetVerified)authLabel(s.locale,"Reset Your","रीसेट करें") else authLabel(s.locale,"Verify Your","सत्यापित करें"),color=ui01Navy,
                            fontWeight=FontWeight.ExtraBold,fontSize=25.sp)
                        Text(if(resetVerified)authLabel(s.locale,"Password","पासवर्ड") else authLabel(s.locale,"Mobile Number","मोबाइल नंबर"),color=ui01Blue,
                            fontWeight=FontWeight.ExtraBold,fontSize=27.sp,lineHeight=30.sp)
                        Text(if(resetVerified)authLabel(s.locale,"Choose a strong new password.","नया मजबूत पासवर्ड चुनें।") else authLabel(s.locale,"Enter the OTP sent to your mobile number.","मोबाइल पर भेजा गया OTP दर्ज करें।"),
                            color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                    }
                    UI01Illustration(R.drawable.ui01_otp_illustration,"Secure mobile OTP",
                        Modifier.width(145.dp).height(165.dp))
                }
                UI01Progress(if(s.otpPurpose=="forgot")listOf(L("Request OTP"),L("Verify OTP"),L("New Password"))
                    else if(s.otpPurpose=="register")listOf(L("Account Details"),L("Verify OTP"),L("Address"))
                    else listOf(L("Login"),L("Verify OTP"),L("Dashboard")),if(resetVerified)2 else 1)
                UI01Card {
                    UI01SecurityNote(if(resetVerified)L("OTP Verified") else L("OTP Sent Successfully!"),
                        if(resetVerified)L("Complete the password reset below.") else "We sent a six-digit code to ${s.otpPhone}.")
                    if(!resetVerified) {
                        Text(L("Enter OTP"),fontWeight=FontWeight.Bold,color=ui01Navy)
                        val focusRequester=remember {FocusRequester()}
                        BasicTextField(value=otp,onValueChange={otp=it.filter(Char::isDigit).take(6)},
                            keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.NumberPassword),singleLine=true,
                            modifier=Modifier.fillMaxWidth().focusRequester(focusRequester).semantics{contentDescription=L("6 digit OTP")},
                            decorationBox={inner->
                                Box(Modifier.fillMaxWidth()) {
                                    Row(Modifier.fillMaxWidth().clickable {focusRequester.requestFocus()},
                                        horizontalArrangement=Arrangement.spacedBy(6.dp)) {
                                        repeat(6){i ->
                                            Box(Modifier.weight(1f).height(54.dp)
                                                .border(1.dp,if(i==otp.length)ui01Blue else ui01Border,RoundedCornerShape(10.dp))
                                                .background(MaterialTheme.colorScheme.surface,RoundedCornerShape(10.dp)),
                                                contentAlignment=Alignment.Center) {
                                                Text(otp.getOrNull(i)?.toString() ?: "",color=ui01Navy,fontWeight=FontWeight.Bold,
                                                    style=MaterialTheme.typography.titleLarge)
                                            }
                                        }
                                    }
                                    Box(Modifier.size(1.dp)){inner()}
                                }
                            })
                        var remaining by remember(s.otpResendAfter){mutableLongStateOf(
                            ((s.otpResendAfter-System.currentTimeMillis()+999L)/1000L).coerceAtLeast(0L))}
                        LaunchedEffect(s.otpResendAfter) {
                            do {
                                remaining=((s.otpResendAfter-System.currentTimeMillis()+999L)/1000L).coerceAtLeast(0L)
                                if(remaining>0L)delay(1_000L)
                            } while(remaining>0L)
                        }
                        Text(if(remaining>0)"Resend OTP in 00:${remaining.toString().padStart(2,'0')}" else L("You can request another OTP."),
                            Modifier.fillMaxWidth(),textAlign=TextAlign.Center,color=ui01Muted,
                            style=MaterialTheme.typography.bodySmall)
                        UI01Action(L("Verify & Continue"),!s.busy && otp.length==6) {
                            vm.verifyOtp(otp){complete->go(Page.HOME)}
                        }
                        UI01OutlineAction(if(remaining>0)"Resend after ${remaining}s" else L("Resend OTP"),
                            !s.busy && remaining==0L,onClick=vm::resendOtp)
                    } else {
                        UI01Field(L("New Password"),newPassword,{newPassword=it},Icons.Default.Lock,
                            L("Create a new password"),secret=true)
                        UI01Field(L("Confirm New Password"),confirmNewPassword,{confirmNewPassword=it},Icons.Default.Lock,
                            L("Re-enter new password"),secret=true,
                            error=confirmNewPassword.isNotEmpty() && confirmNewPassword!=newPassword)
                        UI01Action(L("Set New Password"),!s.busy && newPassword.length>=8 && newPassword==confirmNewPassword) {
                            vm.finishPasswordReset(newPassword){go(Page.LOGIN)}
                        }
                    }
                    UI01OutlineAction(L("Change Mobile Number")){go(if(s.otpPurpose=="forgot")Page.FORGOT else if(s.otpPurpose=="register")Page.REGISTER else Page.LOGIN)}
                }
                UI01SecurityNote(L("Your information is safe with us"),"")
            }
            Page.FORGOT -> {
                Row(Modifier.fillMaxWidth().heightIn(min=175.dp),verticalAlignment=Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(L("Forgot"),color=ui01Navy,fontWeight=FontWeight.ExtraBold,fontSize=28.sp)
                        Text(L("Password?"),color=ui01Blue,fontWeight=FontWeight.ExtraBold,fontSize=28.sp)
                        Text(L("No worries! Reset your password in a few simple steps."),color=ui01Muted,
                            style=MaterialTheme.typography.bodySmall)
                    }
                    UI01Illustration(R.drawable.ui01_reset_illustration,"Password recovery lock",
                        Modifier.width(143.dp).height(169.dp))
                }
                UI01Progress(listOf(L("Request OTP"),L("Verify OTP"),L("Set Password")),0)
                UI01Card {
                    Text(L("Reset Your Password"),fontWeight=FontWeight.Bold,color=ui01Navy,
                        style=MaterialTheme.typography.titleMedium)
                    Text("Enter your registered mobile number and we'll send you an OTP to reset your password.",
                        color=ui01Muted,style=MaterialTheme.typography.bodySmall)
                    UI01Field(L("Mobile Number"),phone,{phone=it.filter(Char::isDigit).take(10)},
                        Icons.Default.PhoneAndroid,L("Enter your registered mobile"),keyboard=KeyboardType.Phone)
                    UI01Action(L("Send OTP"),!s.busy && phone.length>=10){vm.beginOtp(phone,"forgot"){go(Page.OTP)}}
                    UI01SecurityNote("Remember?","You can also log in using your existing password.")
                    UI01OutlineAction(L("Back to Login")){go(Page.LOGIN)}
                }
                UI01SecurityNote(L("Your account is secure"),L("Password reset requires OTP verification."))
            }
            else -> Unit
        }
        UI01Footer(if(page==Page.LOGIN)L("Secure exam preparation with VertexExam") else "VertexExam · Practice  Analyze  Improve")
    }
}
