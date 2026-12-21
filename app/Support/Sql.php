<?php

namespace App\Support;

use Illuminate\Support\Facades\DB as LDB;
use Illuminate\Support\Facades\Schema;

/**
 * Pembalut ringkas query builder Laravel yang memulangkan tatasusunan (array).
 * Digunakan oleh servis domain (pemarkahan, pencapaian) supaya logik mudah dibaca dan diuji.
 */
final class Sql
{
    /** Jadual tanpa lajur created_at/updated_at automatik. */
    private const NO_TIMESTAMPS = ['levels', 'audit_logs', 'sessions', 'password_reset_tokens'];

    public static function all(string $sql, array $params = []): array
    {
        return array_map(fn ($r) => (array) $r, LDB::select($sql, $params));
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = LDB::selectOne($sql, $params);
        return $r === null ? null : (array) $r;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $r = LDB::selectOne($sql, $params);
        if ($r === null) {
            return null;
        }
        $a = (array) $r;
        return reset($a);
    }

    public static function run(string $sql, array $params = []): int
    {
        return LDB::affectingStatement($sql, $params);
    }

    public static function insert(string $table, array $data): int
    {
        if (!in_array($table, self::NO_TIMESTAMPS, true)) {
            $now = now();
            $data += ['created_at' => $now, 'updated_at' => $now];
        }
        return (int) LDB::table($table)->insertGetId($data);
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        if (!in_array($table, self::NO_TIMESTAMPS, true)) {
            $data += ['updated_at' => now()];
        }
        $set = implode(',', array_map(fn ($c) => "$c = :set_$c", array_keys($data)));
        $params = [];
        foreach ($data as $k => $v) {
            $params['set_' . $k] = $v;
        }
        return LDB::update("UPDATE $table SET $set WHERE $where", array_merge($params, $whereParams));
    }

    public static function transaction(callable $fn): mixed
    {
        return LDB::transaction($fn);
    }
}
