<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function log(string $action, ?string $entity = null, ?int $entityId = null, array $details = []): void
    {
        try {
            DB::table('audit_logs')->insert([
                'family_id' => session('fid'),
                'user_id' => Auth::id(),
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId,
                'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip' => substr((string) request()->ip(), 0, 45),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
