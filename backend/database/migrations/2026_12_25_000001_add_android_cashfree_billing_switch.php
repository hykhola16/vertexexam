<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void {
        DB::table('billing_policy')->updateOrInsert(['key'=>'cashfree_android_enabled'],[
            'value'=>'0','created_at'=>now(),'updated_at'=>now(),
        ]);
    }
    public function down():void {
        DB::table('billing_policy')->where('key','cashfree_android_enabled')->delete();
    }
};
