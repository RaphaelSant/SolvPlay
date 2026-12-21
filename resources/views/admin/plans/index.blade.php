<x-layouts.admin title="Planos">
    <div class="flex justify-end"><a href="{{ route('admin.plans.create') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>Novo plano</a></div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach($plans as $p)
            <div @class(['card card-pad', 'opacity-60' => ! $p->active])>
                <div class="flex items-start justify-between"><h3>{{ $p->name }}</h3>@if(! $p->active)<x-badge>Inativo</x-badge>@elseif($p->highlight)<x-badge color="orange">Destaque</x-badge>@endif</div>
                <p class="mono mt-1 text-xl font-semibold text-primary">{{ $p->priceLabel() }}</p>
                <p class="text-xs text-muted">{{ ['free' => 'Gratuito', 'subscription' => 'Assinatura recorrente', 'one_time' => 'Pagamento avulso · '.$p->duration_days.' dias'][$p->kind] }}</p>
                <p class="mt-3 text-sm"><b class="mono">{{ $p->active_subs }}</b> assinaturas ativas</p>
                <a href="{{ route('admin.plans.edit', $p) }}" class="btn-outline btn-sm mt-4 w-full"><x-icon name="edit" class="size-4"/>Editar</a>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
