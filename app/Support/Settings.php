<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Configurações que o sócio ajusta pela tela (guardadas no banco, em JSON). */
class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $raw = DB::table('settings')->where('key', $key)->value('value');

        return $raw === null ? $default : (json_decode($raw, true) ?? $default);
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_at' => now(), 'created_at' => now()],
        );
    }
}
