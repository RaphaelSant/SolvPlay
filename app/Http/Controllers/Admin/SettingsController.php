<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\AsaasConfig;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Cadastro das credenciais do Asaas (criptografadas no banco, nunca expostas ao navegador). */
class SettingsController extends Controller
{
    public function edit(AsaasConfig $config)
    {
        $key = $config->apiKey();

        return view('admin.settings.asaas', [
            'environment' => $config->environment(),
            'hasKey' => (bool) $key,
            'maskedKey' => $key ? Str::mask($key, '•', 6, max(0, strlen($key) - 10)) : null,
            'hasToken' => (bool) $config->webhookToken(),
            'walletId' => Setting::get('asaas_wallet_id'),
            'webhookUrl' => route('webhooks.asaas'),
            'updatedAt' => Setting::where('key', 'asaas_api_key')->value('updated_at'),
        ]);
    }

    public function update(Request $request, AuditLogger $audit)
    {
        $d = $request->validate([
            'environment' => ['required', 'in:sandbox,production'],
            'api_key' => ['nullable', 'string', 'min:20', 'max:300'],
            'webhook_token' => ['nullable', 'string', 'min:16', 'max:255'],
            'generate_token' => ['nullable', 'boolean'],
            'wallet_id' => ['nullable', 'string', 'max:60'],
            'remove_key' => ['nullable', 'boolean'],
        ]);
        $uid = $request->user()->id;
        $changes = [];

        if (Setting::get('asaas_environment', 'sandbox') !== $d['environment']) {
            $changes['environment'] = [Setting::get('asaas_environment', 'sandbox'), $d['environment']];
            Setting::put('asaas_environment', $d['environment'], false, $uid);
        }
        if ($request->boolean('remove_key')) {
            Setting::put('asaas_api_key', null, true, $uid);
            $changes['api_key'] = 'removida';
        } elseif (! empty($d['api_key'])) {
            Setting::put('asaas_api_key', trim($d['api_key']), true, $uid);
            $changes['api_key'] = 'alterada';
        }
        $newToken = null;
        if ($request->boolean('generate_token')) {
            $newToken = Str::random(48);
            Setting::put('asaas_webhook_token', $newToken, true, $uid);
            $changes['webhook_token'] = 'gerado';
        } elseif (! empty($d['webhook_token'])) {
            Setting::put('asaas_webhook_token', trim($d['webhook_token']), true, $uid);
            $changes['webhook_token'] = 'alterado';
        }
        if ((string) Setting::get('asaas_wallet_id') !== (string) ($d['wallet_id'] ?? '')) {
            Setting::put('asaas_wallet_id', $d['wallet_id'] ?? null, false, $uid);
            $changes['wallet_id'] = 'alterado';
        }

        if ($changes) {
            $audit->log('admin.settings.asaas_updated', null, [], $changes);
        }

        $redirect = redirect()->route('admin.settings.asaas')->with('success', 'Configurações do Asaas salvas.');

        // Token recém-gerado é mostrado uma única vez para copiar no painel do Asaas
        return $newToken ? $redirect->with('new_token', $newToken) : $redirect;
    }

    public function test(AsaasClient $client, AsaasConfig $config, AuditLogger $audit)
    {
        try {
            $balance = $client->balance();
            $audit->log('admin.settings.asaas_tested', null, [], ['ok' => true, 'env' => $config->environment()]);

            return back()->with('success', 'Conexão OK com o Asaas ('.$config->environment().'). Saldo disponível: R$ '.number_format((float) ($balance['balance'] ?? 0), 2, ',', '.'));
        } catch (\Throwable $e) {
            $audit->log('admin.settings.asaas_tested', null, [], ['ok' => false, 'env' => $config->environment()]);

            return back()->with('error', 'Falha na conexão: '.$e->getMessage());
        }
    }
}
