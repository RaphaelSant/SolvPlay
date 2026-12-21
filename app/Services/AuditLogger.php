<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class AuditLogger
{
    /** Campos nunca gravados no log. */
    private const REDACT = ['password', 'remember_token', 'cpf_cnpj', 'value', 'asaas_api_key', 'asaas_webhook_token', 'pix_qr_base64'];

    public function log(string $action, ?Model $subject = null, array $before = [], array $after = [], array $meta = []): AuditLog
    {
        $user = auth()->user();
        $req = request();

        return AuditLog::create([
            'actor_id' => $user?->id,
            'actor_role' => $user?->role?->value,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'before' => $this->clean($before) ?: null,
            'after' => $this->clean($after) ?: null,
            'meta' => $meta ?: null,
            'ip' => $req?->ip(),
            'user_agent' => mb_substr((string) $req?->userAgent(), 0, 255),
        ]);
    }

    /** Registra diferença de um model já alterado (antes do save()). */
    public function logChanges(string $action, Model $model, array $meta = []): ?AuditLog
    {
        $dirty = $model->getDirty();
        if (! $dirty) {
            return null;
        }
        $before = Arr::only($model->getOriginal(), array_keys($dirty));

        return $this->log($action, $model, $before, $dirty, $meta);
    }

    private function clean(array $data): array
    {
        foreach ($data as $k => $v) {
            if (in_array($k, self::REDACT, true)) {
                $data[$k] = '[protegido]';
            } elseif ($v instanceof \BackedEnum) {
                $data[$k] = $v->value;
            } elseif ($v instanceof \DateTimeInterface) {
                $data[$k] = $v->format('Y-m-d H:i:s');
            }
        }

        return $data;
    }
}
