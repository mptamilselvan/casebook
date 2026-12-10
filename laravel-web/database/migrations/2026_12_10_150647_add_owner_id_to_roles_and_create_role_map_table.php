<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            $table->dropUnique(['slug']);
            $table->unique(['owner_id', 'slug']);
        });

        Schema::create('role_map', function (Blueprint $table) {
            $table->id();
            $table->foreignId('joined_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('joined_office_role');
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('group');
            $table->timestamps();

            $table->index(['joined_user_id', 'joined_office_role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_map');
        DB::table('roles')->whereNotNull('owner_id')->delete();

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['owner_id', 'slug']);
            $table->unique('slug');
            $table->dropConstrainedForeignId('owner_id');
        });
    }
};
