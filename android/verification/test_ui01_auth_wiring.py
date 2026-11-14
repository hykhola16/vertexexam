#!/usr/bin/env python3
"""UI-01 non-runtime regression: checks route/API wiring remains in the native source."""
from pathlib import Path
import re
BASE=Path(__file__).resolve().parents[1]
ui=BASE/'app/src/main/java/in/vertexexam/app/ui'
a=(ui/'AuthScreens.kt').read_text(encoding='utf-8')
b=(ui/'AddressCompletionScreen.kt').read_text(encoding='utf-8')
c=(ui/'NativeScreens.kt').read_text(encoding='utf-8')
s=(ui/'NativeState.kt').read_text(encoding='utf-8')
t=(ui/'UI01Design.kt').read_text(encoding='utf-8')
checks={
'Welcome get-started route': 'UI01Action("Get Started"){go(Page.REGISTER)}' in a,
'Welcome login route': 'UI01OutlineAction("Login to Your Account"){go(Page.LOGIN)}' in a,
'Welcome locale preference': 'onLocaleChange=vm::setLocale' in c,
'Login existing VM method': 'vm.passwordLogin(phone,password){complete->go(if(complete)Page.HOME else Page.ADDRESS)}' in a,
'Login OTP start method': 'vm.beginOtp(phone,"login"){go(Page.OTP)}' in a,
'Password reset OTP start': 'vm.beginOtp(phone,"forgot"){go(Page.OTP)}' in a,
'Register start VM method': 'vm.registerStart(name,phone,password,s.examSlug,s.locale){go(Page.OTP)}' in a,
'OTP verification VM method': 'vm.verifyOtp(otp){complete->go(if(complete)Page.HOME else Page.ADDRESS)}' in a,
'OTP resend VM method': 'onClick=vm::resendOtp' in a,
'Password reset VM method': 'vm.finishPasswordReset(newPassword){go(Page.LOGIN)}' in a,
'Address initial save': 'vm.saveStudentAddress(area,district,block,group,city,sector,otherState,otherDistrict){go(Page.HOME)}' in b,
'Address change requires admin': 'vm.requestStudentAddressChange(area,district,block,group,city,sector,otherState,otherDistrict,reason){go(Page.PROFILE)}' in b,
'Address logout VM method': 'vm.logout{go(Page.LOGIN)}' in b,
'Address forced auth gate': 'BackHandler(enabled=!change) {}' in b,
'Address verification': 'isStudentAddressValid(area,district,block,group,city,otherState,otherDistrict)' in b,
'Address search cascading backend': all(x in b for x in ['vm.loadAddressDistricts()','vm.loadAddressBlocks(it)','vm.loadAddressVillages(it)']),
'Navigation routing unchanged': 'guardedStudentDestination(state.signedIn,state.addressComplete,page)' in c,
'Login API endpoint preserved': 'auth/login/password' in s,
'Register API endpoint preserved': 'auth/register/start' in s,
'OTP Verify API endpoints preserved': all(x in s for x in ['auth/register/verify','auth/password/verify','auth/login/otp/verify']),
'OTP resend API preserved': 'auth/otp/resend' in s,
'Password reset API preserved': 'auth/password/reset' in s,
'Address API preserved': 'auth/address' in s,
'No API calls in new UI components': not re.search(r'\b(api\.|Retrofit|OkHttp|HttpURLConnection)\b',t),
'All 8 onboarding features': len(re.findall(r'WelcomeFeature\(',a))==9,
'Client confirm password': 'password==confirmPassword' in a,
'Debug toolbar hidden from auth': 'current !in authPages && current !in setOf(Page.ADDRESS,Page.ADDRESS_CHANGE)' in c,
}
for name,ok in checks.items(): print(('PASS' if ok else 'FAIL'),name)
print(f"UI01_WIRING_CHECKS={sum(checks.values())}/{len(checks)}")
assert all(checks.values())
