<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('vc_settings',function(Blueprint $t){$t->longText('value')->change();}); }
 public function down(): void { /* Retain widened storage to avoid truncating synced data. */ }
};
