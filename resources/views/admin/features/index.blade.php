<x-layouts.admin title="Funcionalidades e regras">
    <form method="POST" action="{{ route('admin.features.update') }}" class="grid gap-5 lg:grid-cols-2">
        @csrf @method('PUT')
        <section class="card card-pad space-y-3">
            <h3 class="text-base">Liga/desliga da plataforma</h3>
            @foreach($flags as $flag)
                <label class="flex items-center justify-between gap-3 rounded-xl bg-surface p-3">
                    <span class="text-sm font-medium">{{ $flag->label }} <span class="mono block text-[11px] text-muted">{{ $flag->key }}</span></span>
                    <input type="checkbox" name="flags[{{ $flag->key }}]" value="1" class="checkbox size-5" @checked($flag->enabled)>
                </label>
            @endforeach
        </section>
        <section class="card card-pad space-y-4">
            <h3 class="text-base">Regras de cobrança</h3>
            <x-field label="Carência após vencimento (dias)" name="billing_grace_days" hint="Benefícios seguem ativos por estes dias após o fim do período pago."><input type="number" min="0" max="30" name="billing_grace_days" value="{{ $grace }}" class="input mono"></x-field>
            <x-field label="Prazo de vencimento de cobranças avulsas (dias)" name="billing_due_days"><input type="number" min="1" max="30" name="billing_due_days" value="{{ $dueDays }}" class="input mono"></x-field>
            <button class="btn-primary w-full">Salvar</button>
        </section>
    </form>
</x-layouts.admin>
