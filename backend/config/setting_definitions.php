<?php
return [
    'app'=>[
        'support_email'=>['type'=>'email','secret'=>false],
        'support_phone'=>['type'=>'string','secret'=>false,'max'=>30],
        'maintenance_notice'=>['type'=>'string','secret'=>false,'max'=>500],
    ],
    'auth'=>[
        'msg91_enabled'=>['type'=>'boolean','secret'=>false,'max'=>5],
        'msg91_auth_key'=>['type'=>'string','secret'=>true,'max'=>2048],
        'msg91_sender_number'=>['type'=>'string','secret'=>false,'max'=>30],
        'registration_template'=>['type'=>'string','secret'=>false,'max'=>100],
        'login_template'=>['type'=>'string','secret'=>false,'max'=>100],
        'password_reset_template'=>['type'=>'string','secret'=>false,'max'=>100],
        'gsm_template'=>['type'=>'string','secret'=>false,'max'=>100],
    ],
    'mail'=>['sender_address'=>['type'=>'email','secret'=>false]],
];
