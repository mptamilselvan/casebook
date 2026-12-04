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
        Schema::table('offices', function (Blueprint $table) {
            $table->string('office_unique_id', 32)->nullable()->unique()->after('id');
        });

        foreach (DB::table('offices')->whereNull('office_unique_id')->orderBy('id')->get(['id']) as $office) {
            DB::table('offices')->where('id', $office->id)->update([
                'office_unique_id' => Casebook::officeUniqueId(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->dropUnique(['office_unique_id']);
            $table->dropColumn('office_unique_id');
        });
    }
};
