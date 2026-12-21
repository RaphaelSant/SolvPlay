<?php

namespace App\Services\Asaas;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP da API v3 do Asaas. A chave nunca sai do backend; toda comunicação é HTTPS.
 * Docs: https://docs.asaas.com/reference
 */
class AsaasClient
{
    public function __construct(private AsaasConfig $config) {}

    private function http(): PendingRequest
    {
        $key = $this->config->apiKey();
        if (! $key) {
            throw new AsaasException('Pagamentos indisponíveis: a integração com o Asaas ainda não foi configurada.');
        }

        return Http::baseUrl($this->config->baseUrl())
            ->withHeaders(['access_token' => $key, 'User-Agent' => 'SolvPlay/1.0'])
            ->acceptJson()->asJson()
            ->timeout(20)->connectTimeout(8)
            ->retry(2, 400, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 502, 503, 504])), throw: false);
    }

    public function get(string $uri, array $query = []): array
    {
        return $this->handle('GET', $uri, fn () => $this->http()->get($uri, $query));
    }

    public function post(string $uri, array $data = []): array
    {
        return $this->handle('POST', $uri, fn () => $this->http()->post($uri, $data));
    }

    public function delete(string $uri): array
    {
        return $this->handle('DELETE', $uri, fn () => $this->http()->delete($uri));
    }

    // ---- Endpoints usados ---------------------------------------------------
    public function createCustomer(array $data): array
    {
        return $this->post('/customers', $data);
    }

    public function findCustomerByDocument(string $cpfCnpj): ?array
    {
        return $this->get('/customers', ['cpfCnpj' => $cpfCnpj, 'limit' => 1])['data'][0] ?? null;
    }

    public function createPayment(array $data): array
    {
        return $this->post('/payments', $data);
    }

    public function getPayment(string $id): array
    {
        return $this->get("/payments/{$id}");
    }

    public function listPayments(array $query): array
    {
        return $this->get('/payments', $query);
    }

    public function pixQrCode(string $paymentId): array
    {
        return $this->get("/payments/{$paymentId}/pixQrCode");
    }

    public function createSubscription(array $data): array
    {
        return $this->post('/subscriptions', $data);
    }

    public function getSubscription(string $id): array
    {
        return $this->get("/subscriptions/{$id}");
    }

    public function subscriptionPayments(string $id): array
    {
        return $this->get("/subscriptions/{$id}/payments", ['limit' => 100]);
    }

    public function cancelSubscription(string $id): array
    {
        return $this->delete("/subscriptions/{$id}");
    }

    public function balance(): array
    {
        return $this->get('/finance/balance');
    }

    private function handle(string $method, string $uri, callable $send): array
    {
        try {
            /** @var Response $res */
            $res = $send();
        } catch (ConnectionException $e) {
            Log::warning('Asaas indisponível', ['method' => $method, 'uri' => $uri]);
            throw new AsaasException('Não foi possível conectar ao Asaas. Tente novamente em instantes.');
        }

        if ($res->successful()) {
            return $res->json() ?? [];
        }

        $errors = $res->json('errors') ?? [];
        // Log sem dados pessoais: apenas rota, status e códigos de erro
        Log::warning('Asaas erro', ['method' => $method, 'uri' => preg_replace('/\d{11,14}/', '***', $uri), 'status' => $res->status(),
            'codes' => array_column($errors, 'code')]);
        $msg = $errors[0]['description'] ?? match ($res->status()) {
            401 => 'Chave de API do Asaas inválida.',
            404 => 'Recurso não encontrado no Asaas.',
            default => 'Erro ao comunicar com o Asaas.',
        };

        throw new AsaasException($msg, $res->status(), $errors);
    }
}
