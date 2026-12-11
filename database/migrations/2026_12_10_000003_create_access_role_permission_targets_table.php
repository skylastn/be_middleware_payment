<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_role_permission_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_role_permission_id')->constrained('access_role_permissions')->cascadeOnDelete();
            $table->char('payment_repository_id', 36)->nullable();
            $table->unsignedInteger('project_id')->nullable();
            $table->timestamps();

            $table->index('payment_repository_id');
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_role_permission_targets');
    }
};
