<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('mock_test_versions',function(Blueprint $table):void {
            $table->char('publication_sha256',64)->nullable()->after('paper_sha256');
        });
    }
    public function down():void {
        Schema::table('mock_test_versions',fn(Blueprint $table)=>$table->dropColumn('publication_sha256'));
    }
};
