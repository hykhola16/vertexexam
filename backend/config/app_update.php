<?php
return [
    // 0 disables the mandatory update gate until an eligible Play release is ready.
    'minimum_android_version_code'=>(int)env('VERTEX_MIN_ANDROID_VERSION_CODE',44),
    'minimum_android_version_name'=>(string)env('VERTEX_MIN_ANDROID_VERSION_NAME','2.0.22'),
    'play_store_url'=>'https://play.google.com/store/apps/details?id=in.vertexexam.app',
];
