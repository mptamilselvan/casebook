<?php

use App\Support\Casebook;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->string('case_unique_id', 160)->nullable()->unique()->after('case_number');
            $table->json('allowed_users')->nullable()->after('case_unique_id');
        });

        foreach (DB::table('cases')->whereNull('case_unique_id')->orderBy('id')->get(['id', 'case_number', 'case_year']) as $case) {
            DB::table('cases')->where('id', $case->id)->update([
                'case_unique_id' => Casebook::caseUniqueId($case->case_number, $case->case_year),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropUnique(['case_unique_id']);
            $table->dropColumn(['case_unique_id', 'allowed_users']);
        });
    }
};
