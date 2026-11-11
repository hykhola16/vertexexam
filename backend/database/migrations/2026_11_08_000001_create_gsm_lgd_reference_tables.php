<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::table('gsm_village_groups',function(Blueprint $t){
            $t->string('panchayat_official_name',220)->nullable()->after('panchayat_lgd_code');
            $t->boolean('custom_display')->default(true)->after('panchayat_official_name');
        });
        Schema::create('gsm_lgd_village_registry',function(Blueprint $t){
            $t->string('village_lgd_code',24)->primary();
            $t->string('village_name',160);
            $t->string('district_lgd_code',24);
            $t->string('district_name',125);
            $t->string('subdistrict_lgd_code',24)->nullable();
            $t->string('subdistrict_name',125)->nullable();
            $t->string('block_lgd_code',24)->nullable()->index();
            $t->string('block_name',125)->nullable();
            $t->unsignedSmallInteger('panchayat_link_count')->default(0);
            $t->string('mapping_status',160)->index();
            $t->timestamps();
        });
        Schema::create('gsm_lgd_village_panchayat_links',function(Blueprint $t){
            $t->string('link_sha256',64)->primary();
            $t->string('village_lgd_code',24)->index();
            $t->string('district_lgd_code',24);
            $t->string('panchayat_lgd_code',24)->nullable()->index();
            $t->string('panchayat_name',220)->nullable();
            $t->timestamps();
        });
    }
    public function down():void {
        Schema::dropIfExists('gsm_lgd_village_panchayat_links');
        Schema::dropIfExists('gsm_lgd_village_registry');
        Schema::table('gsm_village_groups',function(Blueprint $t){
            $t->dropColumn(['panchayat_official_name','custom_display']);
        });
    }
};
