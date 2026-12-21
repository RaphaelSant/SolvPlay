<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\WebhookEvent;
use App\Services\Asaas\AsaasConfig;
use App\Services\Asaas\AsaasWebhookHandler;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Recebe webhooks do Asaas.
 *  1. Valida o header `asaas-access-token` (comparação em tempo constante).
 *  2. Persiste o evento (unique external_id = deduplicação de reenvios).
 *  3. Processa e responde 200 rapidamente. Falhas ficam como `failed` e são
 *     reprocessadas pela conciliação — o Asaas não precisa reenviar.
 */
class AsaasWebhookController extends Controller
{
    public function __invoke(Request $request, AsaasConfig $config, AsaasWebhookHandler $handler)
    {
        $expected = (string) $config->webhookToken();
        $given = (string) $request->header('asaas-access-token');
        if ($expected === '' || ! hash_equals($expected, $given)) {
            Log::warning('Webhook Asaas rejeitado: token inválido', ['ip' => $request->ip()]);

            return response()->json(['message' => 'unauthorized'], 401);
        }

        $payload = $request->json()->all();
        $event = (string) ($payload['event'] ?? '');
        if ($event === '') {
            return response()->json(['message' => 'invalid payload'], 400);
        }
        $resourceId = $payload['payment']['id'] ?? $payload['subscription']['id'] ?? null;
        $externalId = (string) ($payload['id'] ?? hash('sha256', $event.'|'.$resourceId.'|'.($payload['dateCreated'] ?? $request->getContent())));

        try {
            $evt = WebhookEvent::create([
                'external_id' => $externalId,
                'event' => $event,
                'resource_id' => $resourceId,
                'payload' => $payload,
                'ip' => $request->ip(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'duplicate ignored']);
        }

        try {
            $handler->process($evt);
        } catch (\Throwable) {
            // registrado como failed; conciliação reprocessa
        }

        return response()->json(['message' => 'ok']);
    }
}
