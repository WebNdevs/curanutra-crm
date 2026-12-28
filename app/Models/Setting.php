<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public $incrementing = false;
    protected $table = 'cn_settings';
    protected $primaryKey = 'key';
    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /**
     * Retrieve a setting value while preserving numeric IDs as exact strings
     * and caching hits for the current application/request lifecycle.
     */
    public static function getVal(string $key, mixed $default = null): mixed
    {
        $cacheKey = "cn_setting:{$key}";
        $store = Cache::store('array');

        if ($store->has($cacheKey)) {
            $cached = $store->get($cacheKey);
            return $cached === '__CN_MISSING__' ? $default : static::decodeRaw((string) $cached);
        }

        $row = static::query()->find($key);
        if (!$row || $row->value === null) {
            $store->put($cacheKey, '__CN_MISSING__');
            return $default;
        }

        $raw = (string) $row->value;
        $store->put($cacheKey, $raw);

        return static::decodeRaw($raw);
    }

    /**
     * Persist a setting value and update the in-memory request cache.
     */
    public static function setVal(string $key, mixed $value): void
    {
        $stored = is_string($value) ? $value : (string) json_encode($value);

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored]
        );

        Cache::store('array')->put("cn_setting:{$key}", $stored);
    }

    private static function decodeRaw(string $raw): mixed
    {
        if ($raw === 'true') {
            return true;
        }
        if ($raw === 'false') {
            return false;
        }
        if ($raw === 'null') {
            return null;
        }

        if (str_starts_with($raw, '{') || str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $raw;
    }
}
