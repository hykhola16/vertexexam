<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('scope_type', 20);
            $table->string('state_name', 120)->nullable();
            $table->timestamps();

            $table->unique(['name', 'scope_type', 'state_name'], 'job_organizations_unique_idx');
            $table->index(['scope_type', 'state_name'], 'job_organizations_scope_state_idx');
        });

        Schema::create('job_departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('scope_type', 20);
            $table->string('state_name', 120)->nullable();
            $table->timestamps();

            $table->unique(['name', 'scope_type', 'state_name'], 'job_departments_unique_idx');
            $table->index(['scope_type', 'state_name'], 'job_departments_scope_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_departments');
        Schema::dropIfExists('job_organizations');
    }
};
