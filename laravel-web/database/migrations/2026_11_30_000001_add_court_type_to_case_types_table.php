<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_types', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->string('court_type', 20)->nullable()->after('category')->index();
            $table->unique(['code', 'court_type']);
        });
    }

    public function down(): void
    {
        Schema::table('case_types', function (Blueprint $table) {
            $table->dropUnique(['code', 'court_type']);
            $table->dropIndex(['court_type']);
            $table->dropColumn('court_type');
            $table->unique('code');
        });
    }
};
