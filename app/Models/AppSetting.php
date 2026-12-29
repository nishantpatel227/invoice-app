<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One setting of InvoLeaf itself, changed in the admin area. Values are encrypted, as some are secrets.
 *
 * @property string $key
 * @property string|null $value
 */
class AppSetting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'encrypted'];

    public static function read(string $key): ?string
    {
        return self::find($key)?->value;
    }

    public static function write(string $key, ?string $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
