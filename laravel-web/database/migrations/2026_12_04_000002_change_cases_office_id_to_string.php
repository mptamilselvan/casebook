<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $map = DB::table('cases')
            ->whereNotNull('office_id')
            ->pluck('office_id', 'id')
            ->map(fn ($id) => (string) ((int) $id))
            ->all();

        Schema::table('cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('office_id');
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->string('office_id', 255)->nullable()->after('user_id');
        });

        foreach ($map as $caseId => $officeId) {
            DB::table('cases')->where('id', $caseId)->update([
                'office_id' => $officeId,
            ]);
        }
    }

    public function down(): void
    {
        $map = DB::table('cases')
            ->whereNotNull('office_id')
            ->pluck('office_id', 'id')
            ->map(function ($value) {
                $ids = array_values(array_filter(array_map(
                    static fn ($part) => (int) trim((string) $part),
                    explode(',', (string) $value),
                )));

                return $ids[0] ?? null;
            })
            ->all();

        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('office_id');
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('office_id')->nullable()->after('user_id')->constrained('offices')->nullOnDelete();
        });

        foreach ($map as $caseId => $officeId) {
            if ($officeId === null) {
                continue;
            }
            DB::table('cases')->where('id', $caseId)->update([
                'office_id' => $officeId,
            ]);
        }
    }
};
