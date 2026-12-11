<?php

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->enum('resource', AccessResource::values());
            $table->enum('scope', AccessScope::values())->default(AccessScope::NONE->value);
            $table->boolean('can_write')->default(false);
            $table->timestamps();

            $table->unique(['access_role_id', 'resource']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_role_permissions');
    }
};
