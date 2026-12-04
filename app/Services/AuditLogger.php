<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogger
{
    /** Catat aksi admin. Kegagalan mencatat tidak boleh menggagalkan aksi utama. */
    public function log(?User $user, string $action, string $entity, string|int|null $entityId = null, ?string $summary = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId !== null ? (string) $entityId : null,
                'summary' => $summary !== null ? mb_substr($summary, 0, 250) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
