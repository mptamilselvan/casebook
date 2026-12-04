<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->string('court_type', 20)->nullable()->after('name')->index();
        });

        DB::table('districts')
            ->whereRaw('lower(name) in (?, ?)', ['chennai', 'madurai'])
            ->update(['court_type' => 'high']);
    }

    public function down(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->dropIndex(['court_type']);
            $table->dropColumn('court_type');
        });
    }
};
