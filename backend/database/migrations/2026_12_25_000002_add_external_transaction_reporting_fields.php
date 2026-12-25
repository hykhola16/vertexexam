<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        if(!Schema::hasTable('billing_orders'))return;
        Schema::table('billing_orders',function(Blueprint $table):void {
            if(!Schema::hasColumn('billing_orders','external_transaction_token_ciphertext'))$table->text('external_transaction_token_ciphertext')->nullable();
            if(!Schema::hasColumn('billing_orders','external_transaction_id'))$table->string('external_transaction_id',63)->nullable()->unique();
            if(!Schema::hasColumn('billing_orders','external_transaction_tax_state'))$table->string('external_transaction_tax_state',80)->nullable();
            if(!Schema::hasColumn('billing_orders','external_report_status'))$table->string('external_report_status',24)->default('not_applicable')->index();
            if(!Schema::hasColumn('billing_orders','external_reported_at'))$table->timestamp('external_reported_at')->nullable();
        });
    }
    public function down():void {
        if(!Schema::hasTable('billing_orders'))return;
        Schema::table('billing_orders',function(Blueprint $table):void {
            foreach(['external_transaction_token_ciphertext','external_transaction_id','external_transaction_tax_state','external_report_status','external_reported_at'] as $column)
                if(Schema::hasColumn('billing_orders',$column))$table->dropColumn($column);
        });
    }
};
