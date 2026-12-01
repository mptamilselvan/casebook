<?php

namespace App\Support;

use App\Models\CourtCase;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserUsage;
use Illuminate\Support\Facades\DB;

class Usage
{
    public static function summary(User $user): array
    {
        $usage = UserUsage::query()->where('user_id', $user->id)->first();
        $bytes = (int) ($usage->storage_bytes ?? 0);
        $cases = (int) ($usage->cases_count ?? 0);
        $allowance = $user->allowance();

        return [
            'storage_bytes' => $bytes,
            'storage_label' => Casebook::sizeLabel($bytes),
            'storage_limit_bytes' => $allowance['space_gb'] === null ? null : $allowance['space_gb'] * 1073741824,
            'storage_limit_label' => $allowance['space_gb'] === null ? null : $allowance['space_gb'].' GB',
            'cases_count' => $cases,
            'cases_limit' => $allowance['cases'],
        ];
    }

    public static function storageUsedBytes(): int
    {
        return (int) UserUsage::query()->sum('storage_bytes');
    }

    public static function storageGb(int $bytes): string
    {
        return number_format($bytes / 1073741824, 2).' GB';
    }

    public static function storageAmount(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return self::storageGb($bytes);
        }

        return Casebook::sizeLabel($bytes);
    }

    public static function subscriptionBlockReason(): ?string
    {
        $max = Setting::maxStorageGb();
        if ($max === null) {
            return null;
        }

        if (self::storageUsedBytes() >= $max * 1073741824) {
            return 'Storage has reached the '.$max.' GB limit. Subscriptions are paused.';
        }

        return null;
    }

    public static function caseBlockReason(User $user): ?string
    {
        $limit = $user->allowance()['cases'];
        if ($limit === null) {
            return null;
        }

        $count = (int) (UserUsage::query()->where('user_id', $user->id)->value('cases_count') ?? 0);
        if ($count >= $limit) {
            return 'Your '.$user->plan->name.' plan allows '.$limit.' cases.';
        }

        return null;
    }

    public static function storageBlockReason(User $user, int $incomingBytes, int $replacingBytes = 0): ?string
    {
        if ($incomingBytes <= 0) {
            return null;
        }

        $space = $user->allowance()['space_gb'];
        if ($space === null) {
            return null;
        }

        $limit = $space * 1073741824;
        $used = (int) (UserUsage::query()->where('user_id', $user->id)->value('storage_bytes') ?? 0);
        $next = $used - max(0, $replacingBytes) + $incomingBytes;
        if ($next > $limit) {
            return 'This file exceeds your '.$space.' GB storage.';
        }

        return null;
    }

    public static function change(int $userId, int $bytes = 0, int $cases = 0): void
    {
        if ($userId <= 0 || ($bytes === 0 && $cases === 0)) {
            return;
        }

        DB::transaction(function () use ($userId, $bytes, $cases) {
            $usage = UserUsage::query()->where('user_id', $userId)->lockForUpdate()->first();
            if ($usage === null) {
                $usage = UserUsage::query()->create([
                    'user_id' => $userId,
                    'storage_bytes' => 0,
                    'cases_count' => 0,
                ]);
            }

            $usage->storage_bytes = max(0, $usage->storage_bytes + $bytes);
            $usage->cases_count = max(0, $usage->cases_count + $cases);
            $usage->save();
        });
    }

    public static function userIdForCase(int $caseId): ?int
    {
        $userId = CourtCase::withoutGlobalScope('owner')->whereKey($caseId)->value('user_id');

        return $userId === null ? null : (int) $userId;
    }
}
