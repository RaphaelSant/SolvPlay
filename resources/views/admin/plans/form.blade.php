<x-layouts.admin :title="$plan->exists ? 'Editar plano' : 'Novo plano'">
    <form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" class="grid gap-5 lg:grid-cols-2" x-data="{ kind: @js(old('kind', $plan->kind)) }">
        @csrf @if($plan->exists) @method('PUT') @endif
        <section class="card card-pad space-y-4">
            <h3 class="text-base">Dados comerciais</h3>
            <div class="grid grid-cols-2 gap-3">
                <x-field label="Nome" name="name"><input name="name" value="{{ old('name', $plan->name) }}" required class="input"></x-field>
                <x-field label="Slug" name="slug"><input name="slug" value="{{ old('slug', $plan->slug) }}" required class="input mono"></x-field>
            </div>
            <x-field label="Descrição" name="description"><input name="description" value="{{ old('description', $plan->description) }}" maxlength="255" class="input"></x-field>
            <x-field label="Tipo" name="kind"><select name="kind" x-model="kind" class="input"><option value="free">Gratuito</option><option value="subscription">Assinatura recorrente</option><option value="one_time">Pagamento avulso</option></select></x-field>
            <div class="grid grid-cols-2 gap-3" x-show="kind !== 'free'">
                <x-field label="Preço (R$)" name="price" hint="Mínimo R$ 5,00 (Asaas)"><input type="number" step="0.01" min="0" name="price" value="{{ old('price', $plan->price_cents / 100) }}" class="input mono"></x-field>
                <x-field label="Ciclo" name="billing_cycle" x-show="kind === 'subscription'"><select name="billing_cycle" class="input"><option value="MONTHLY" @selected(old('billing_cycle', $plan->billing_cycle) === 'MONTHLY')>Mensal</option><option value="YEARLY" @selected(old('billing_cycle', $plan->billing_cycle) === 'YEARLY')>Anual</option></select></x-field>
                <x-field label="Validade (dias)" name="duration_days" x-show="kind === 'one_time'"><input type="number" min="1" name="duration_days" value="{{ old('duration_days', $plan->duration_days) }}" class="input mono"></x-field>
            </div>
            <input type="hidden" name="price" value="0" x-bind:disabled="kind !== 'free'">
            <div class="grid grid-cols-2 gap-3">
                <x-field label="Dias de teste" name="trial_days" x-show="kind === 'subscription'"><input type="number" min="0" max="90" name="trial_days" value="{{ old('trial_days', $plan->trial_days) }}" class="input mono"></x-field>
                <x-field label="Ordem" name="sort"><input type="number" min="0" name="sort" value="{{ old('sort', $plan->sort) }}" class="input mono"></x-field>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" class="checkbox" @checked(old('active', $plan->active))> Ativo (visível para contratação)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="highlight" value="1" class="checkbox" @checked(old('highlight', $plan->highlight))> Destacar como mais popular</label>
        </section>
        <section class="space-y-5">
            <div class="card card-pad space-y-3">
                <h3 class="text-base">Limites <span class="text-xs font-normal text-muted">(0 = ilimitado)</span></h3>
                @foreach(\App\Models\Plan::LIMITS as $k => $l)
                    <x-field :label="$l" :name="'limits.'.$k"><input type="number" min="0" name="limits[{{ $k }}]" value="{{ old('limits.'.$k, $plan->limits[$k] ?? 0) }}" class="input mono"></x-field>
                @endforeach
            </div>
            <div class="card card-pad space-y-2">
                <h3 class="text-base">Funcionalidades premium</h3>
                @foreach(\App\Models\Plan::FEATURES as $k => $l)
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="features[{{ $k }}]" value="1" class="checkbox mt-0.5" @checked(old('features.'.$k, $plan->features[$k] ?? false))> {{ $l }}</label>
                @endforeach
            </div>
            <button class="btn-primary btn-lg w-full">Salvar plano</button>
            <p class="text-xs text-muted">Mudar o preço não altera assinaturas já contratadas no Asaas.</p>
        </section>
    </form>
</x-layouts.admin>
