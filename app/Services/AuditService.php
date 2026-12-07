<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditService
{
    private const REDACT_KEYS = [
        'token',
        'secret',
        'password',
        'authorization',
        'api_key',
        'access_token',
        'verify_token',
        'cookie',
    ];

    public static function log(
        string $actorType,
        ?int $actorId,
        string $action,
        string $entityType,
        ?int $entityId,
        array $metadata = []
    ): void {
        AuditLog::query()->create([
            'actor_type' => substr($actorType, 0, 30),
            'actor_id' => $actorId,
            'action' => substr($action, 0, 100),
            'entity_type' => substr($entityType, 0, 50),
            'entity_id' => $entityId,
            'metadata_redacted_json' => json_encode(self::redactRecursive($metadata)),
            'created_at' => now(),
        ]);
    }

    public static function redactRecursive(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        $clean = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isSecret = false;
            foreach (self::REDACT_KEYS as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSecret = true;
                    break;
                }
            }

            if ($isSecret) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = self::redactRecursive($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
