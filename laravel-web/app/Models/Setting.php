<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const MAX_STORAGE_GB = 'max_storage_gb';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function value(string $key): ?string
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null || $value === '' ? null : (string) $value;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    public static function maxStorageGb(): ?int
    {
        $value = static::value(self::MAX_STORAGE_GB);
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }
}
