<x-layouts.admin title="Integração Asaas">
    @if(session('new_token'))
        <div class="card card-pad border-accent/40 bg-accent-50">
            <p class="text-sm font-semibold">Token do webhook gerado — copie agora, ele não será exibido novamente:</p>
            <div class="mt-2 flex gap-2"><input readonly value="{{ session('new_token') }}" class="input mono text-xs"><button type="button" x-data x-copy="@js(session('new_token'))" class="btn-accent"><x-icon name="copy" class="size-4"/>Copiar</button></div>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[1.2fr_1fr]">
        <form method="POST" action="{{ route('admin.settings.asaas.update') }}" class="card card-pad space-y-5" x-data="{ env: @js($environment), gen: false }">
            @csrf @method('PUT')
            <div>
                <h3 class="text-base">Credenciais</h3>
                <p class="text-sm text-muted">Armazenadas criptografadas (AES-256) no banco. Nunca são enviadas ao navegador.</p>
            </div>
            <div>
                <p class="label">Ambiente</p>
                <div class="grid grid-cols-2 gap-2">
                    <label class="cursor-pointer rounded-xl border-2 p-3" :class="env === 'sandbox' ? 'border-accent bg-accent-50' : 'border-line'"><input type="radio" name="environment" value="sandbox" x-model="env" class="sr-only"><span class="text-sm font-semibold">🧪 Sandbox</span><span class="mono block text-[11px] text-muted">api-sandbox.asaas.com</span></label>
                    <label class="cursor-pointer rounded-xl border-2 p-3" :class="env === 'production' ? 'border-emerald-500 bg-emerald-50' : 'border-line'"><input type="radio" name="environment" value="production" x-model="env" class="sr-only"><span class="text-sm font-semibold">🚀 Produção</span><span class="mono block text-[11px] text-muted">api.asaas.com</span></label>
                </div>
                <p x-show="env === 'production'" class="mt-2 text-xs font-medium text-emerald-700">Atenção: cobranças reais serão emitidas.</p>
            </div>
            <x-field label="Chave de API (access_token)" name="api_key" :hint="$hasKey ? 'Atual: '.$maskedKey.' — deixe em branco para manter.' : 'Painel Asaas › Integrações › Chave de API'">
                <input type="password" name="api_key" autocomplete="off" placeholder="{{ $hasKey ? '••••••••••••' : '$aact_...' }}" class="input mono">
            </x-field>
            @if($hasKey)<label class="flex items-center gap-2 text-sm text-red-600"><input type="checkbox" name="remove_key" value="1" class="checkbox"> Remover chave atual</label>@endif
            <div>
                <x-field label="Token de autenticação do webhook" name="webhook_token" :hint="$hasToken ? 'Token configurado — deixe em branco para manter.' : 'Defina um token ou gere um aleatório.'">
                    <input type="password" name="webhook_token" autocomplete="off" x-bind:disabled="gen" class="input mono">
                </x-field>
                <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="generate_token" value="1" x-model="gen" class="checkbox"> Gerar token aleatório seguro</label>
            </div>
            <x-field label="Wallet ID (opcional)" name="wallet_id" hint="Para split de pagamentos em integrações futuras."><input name="wallet_id" value="{{ $walletId }}" class="input mono"></x-field>
            <button class="btn-primary w-full">Salvar configurações</button>
            @if($updatedAt)<p class="text-center text-xs text-muted">Chave atualizada em <span class="mono">{{ \Illuminate\Support\Carbon::parse($updatedAt)->format('d/m/Y H:i') }}</span></p>@endif
        </form>

        <div class="space-y-5">
            <section class="card card-pad space-y-3">
                <h3 class="text-base">Status</h3>
                <div class="flex items-center justify-between text-sm"><span>Chave de API</span>@if($hasKey)<x-badge color="green">Configurada</x-badge>@else<x-badge color="red">Ausente</x-badge>@endif</div>
                <div class="flex items-center justify-between text-sm"><span>Token do webhook</span>@if($hasToken)<x-badge color="green">Configurado</x-badge>@else<x-badge color="red">Ausente</x-badge>@endif</div>
                <form method="POST" action="{{ route('admin.settings.asaas.test') }}">@csrf<button class="btn-outline w-full" @disabled(! $hasKey)><x-icon name="zap" class="size-4"/>Testar conexão</button></form>
            </section>
            <section class="card card-pad space-y-3">
                <h3 class="text-base">Configurar webhook no Asaas</h3>
                <ol class="list-decimal space-y-1.5 pl-5 text-sm text-muted">
                    <li>No painel Asaas, abra <b>Integrações › Webhooks</b>.</li>
                    <li>Crie um webhook com a URL abaixo (HTTPS obrigatório em produção).</li>
                    <li>Informe o mesmo <b>token de autenticação</b> salvo aqui.</li>
                    <li>Selecione os eventos de <b>Cobranças</b> e <b>Assinaturas</b>.</li>
                </ol>
                <div class="flex gap-2"><input readonly value="{{ $webhookUrl }}" class="input mono text-xs"><button type="button" x-data x-copy="@js($webhookUrl)" class="btn-outline btn-icon" aria-label="Copiar"><x-icon name="copy" class="size-4"/></button></div>
                <p class="text-xs text-muted">Eventos duplicados são ignorados automaticamente; falhas são reprocessadas pela conciliação a cada 30 minutos.</p>
            </section>
        </div>
    </div>
</x-layouts.admin>
