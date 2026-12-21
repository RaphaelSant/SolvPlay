<?php

namespace App\Services\Asaas;

use App\Models\Setting;

/** Credenciais do Asaas cadastradas pelo superadmin (tabela settings, criptografadas). */
class AsaasConfig
{
    public const URLS = [
        'sandbox' => 'https://api-sandbox.asaas.com/v3',
        'production' => 'https://api.asaas.com/v3',
    ];

    public function environment(): string
    {
        $env = Setting::get('asaas_environment', 'sandbox');

        return array_key_exists($env, self::URLS) ? $env : 'sandbox';
    }

    public function baseUrl(): string
    {
        return self::URLS[$this->environment()];
    }

    public function apiKey(): ?string
    {
        return Setting::get('asaas_api_key');
    }

    public function webhookToken(): ?string
    {
        return Setting::get('asaas_webhook_token');
    }

    public function isConfigured(): bool
    {
        return (bool) $this->apiKey();
    }

    public function graceDays(): int
    {
        return max(0, (int) Setting::get('billing_grace_days', 3));
    }

    public function dueDays(): int
    {
        return max(1, (int) Setting::get('billing_due_days', 3));
    }
}
