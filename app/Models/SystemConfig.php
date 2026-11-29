<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemConfig extends Model
{
    protected $fillable = ['key', 'value', 'description'];

    /**
     * Đọc tham số; nếu DB chưa có thì dùng mặc định trong config/giasu.php,
     * cuối cùng mới dùng $default truyền vào.
     */
    public static function getValue(string $key, $default = null)
    {
        $value = static::where('key', $key)->value('value');

        if ($value !== null) {
            return $value;
        }

        return config("giasu.defaults.{$key}.0", $default);
    }

    public static function setValue(string $key, string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
