<?php
return [
  'msg91'=>[
    'enabled'=>(bool)env('MSG91_WHATSAPP_ENABLED',false),
    'auth_key'=>env('MSG91_AUTH_KEY'),
    'integrated_number'=>env('MSG91_INTEGRATED_NUMBER'),
    'language'=>env('MSG91_TEMPLATE_LANGUAGE','en_US'),
    'registration_template'=>env('MSG91_REGISTRATION_TEMPLATE'),
    'login_template'=>env('MSG91_LOGIN_TEMPLATE'),
    'password_reset_template'=>env('MSG91_PASSWORD_RESET_TEMPLATE'),
    'gsm_template'=>env('MSG91_GSM_TEMPLATE',env('MSG91_REGISTRATION_TEMPLATE','vertex_otp_register')),
    'template_namespace'=>env('MSG91_TEMPLATE_NAMESPACE'),
    'otp_component'=>env('MSG91_OTP_COMPONENT','body_1'),
    'otp_button_enabled'=>(bool)env('MSG91_OTP_BUTTON_ENABLED',true),
    'otp_button_component'=>env('MSG91_OTP_BUTTON_COMPONENT','button_1'),
    'endpoint'=>'https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
  ],
];
