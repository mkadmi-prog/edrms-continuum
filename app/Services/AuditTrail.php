<?php

namespace App\Services;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Append-only audit trail, chained by SHA-256 (NF Z42-013, ISO 14641).
 *
 * hash(n) = SHA-256( hash(n-1) | canonical content of event n )
 *
 * Changing, inserting or deleting any past event breaks every hash after it,
 * which verify() detects and locates.
 */
class AuditTrail
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @param  array<string,mixed>  $details
     */
    public function record(string $action, ?Model $object = null, array $details = [], ?string $label = null): AuditEvent
    {
        $user = Auth::user();
        // Normalise (dates, objects) so that the hashed content equals what is stored.
        $details = json_decode(json_encode($details, JSON_UNESCAPED_UNICODE), true) ?? [];

        return DB::transaction(function () use ($action, $object, $details, $label, $user) {
            $previous = AuditEvent::query()->orderByDesc('id')->lockForUpdate()->value('hash') ?? self::GENESIS;

            $data = [
                'occurred_at' => Carbon::now()->format('Y-m-d H:i:s.u'),
                'user_id' => $user?->getKey(),
                'user_name' => $user?->name,
                'action' => $action,
                'object_type' => $object ? class_basename($object) : null,
                'object_id' => $object?->getKey(),
                'object_label' => $label ?? ($object && method_exists($object, 'label') ? $object->label() : null),
                'details' => $details ?: null,
                'ip_address' => request()?->ip(),
            ];

            $data['previous_hash'] = $previous;
            $data['hash'] = self::hash($previous, $data);

            return AuditEvent::query()->create($data);
        });
    }

    /**
     * Verifies the whole chain.
     *
     * @return array{ok: bool, checked: int, broken_at: ?int, reason: ?string}
     */
    public function verify(): array
    {
        $previous = self::GENESIS;
        $checked = 0;

        foreach (AuditEvent::query()->orderBy('id')->cursor() as $event) {
            $checked++;
            if ($event->previous_hash !== $previous) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => $event->id, 'reason' => 'link'];
            }
            $data = [
                'occurred_at' => Carbon::parse($event->getRawOriginal('occurred_at'))->format('Y-m-d H:i:s.u'),
                'user_id' => $event->user_id,
                'user_name' => $event->user_name,
                'action' => $event->action,
                'object_type' => $event->object_type,
                'object_id' => $event->object_id,
                'object_label' => $event->object_label,
                'details' => $event->details,
                'ip_address' => $event->ip_address,
            ];
            if (! hash_equals($event->hash, self::hash($previous, $data))) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => $event->id, 'reason' => 'content'];
            }
            $previous = $event->hash;
        }

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'reason' => null];
    }

    /** @param array<string,mixed> $data */
    public static function hash(string $previous, array $data): string
    {
        $content = [
            'occurred_at' => (string) $data['occurred_at'],
            'user_id' => $data['user_id'] === null ? null : (int) $data['user_id'],
            'user_name' => $data['user_name'],
            'action' => $data['action'],
            'object_type' => $data['object_type'],
            'object_id' => $data['object_id'] === null ? null : (int) $data['object_id'],
            'object_label' => $data['object_label'],
            'details' => self::canonical($data['details'] ?? null),
            'ip_address' => $data['ip_address'],
        ];

        return hash('sha256', $previous.'|'.json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map([self::class, 'canonical'], $value);
    }
}
