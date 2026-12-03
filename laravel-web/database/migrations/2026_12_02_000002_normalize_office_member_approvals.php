<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('offices')->whereNotNull('members')->cursor() as $office) {
            $members = json_decode((string) $office->members, true);
            if (! is_array($members)) {
                continue;
            }

            $normalized = [];
            foreach ($members as $item) {
                if (is_numeric($item)) {
                    $normalized[] = ['user_id' => (int) $item, 'approved' => true];
                } elseif (is_array($item) && (int) ($item['user_id'] ?? 0) > 0) {
                    $normalized[] = [
                        'user_id' => (int) $item['user_id'],
                        'approved' => (bool) ($item['approved'] ?? false),
                    ];
                }
            }

            DB::table('offices')->where('id', $office->id)->update([
                'members' => json_encode(array_values($normalized)),
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('offices')->whereNotNull('members')->cursor() as $office) {
            $members = json_decode((string) $office->members, true);
            if (! is_array($members)) {
                continue;
            }

            $ids = [];
            foreach ($members as $item) {
                if (is_array($item) && ! empty($item['approved'])) {
                    $ids[] = (int) $item['user_id'];
                } elseif (is_numeric($item)) {
                    $ids[] = (int) $item;
                }
            }

            DB::table('offices')->where('id', $office->id)->update([
                'members' => json_encode(array_values($ids)),
            ]);
        }
    }
};
