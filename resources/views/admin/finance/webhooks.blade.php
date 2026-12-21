<x-layouts.admin title="Webhooks recebidos">
    <div class="flex flex-wrap gap-1.5">
        @foreach(['' => 'Todos', 'processed' => 'Processados', 'failed' => 'Com falha', 'ignored' => 'Ignorados', 'received' => 'Recebidos'] as $k => $l)
            <a href="{{ route('admin.finance.webhooks', array_filter(['status' => $k])) }}" class="chip py-1 text-xs {{ ($status ?? '') === $k ? 'chip-on' : '' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="card overflow-x-auto">
        <table class="table min-w-[760px]">
            <thead><tr><th>Recebido</th><th>Evento</th><th>Recurso</th><th>Status</th><th>Erro</th></tr></thead>
            <tbody>
                @forelse($events as $w)
                    <tr>
                        <td class="mono text-xs">{{ $w->created_at->format('d/m/Y H:i:s') }}</td>
                        <td class="mono text-xs font-semibold">{{ $w->event }}</td>
                        <td class="mono text-xs">@php $pay = $w->resource_id ? \App\Models\Payment::where('asaas_payment_id', $w->resource_id)->first() : null; @endphp
                            @if($pay)<a href="{{ route('admin.finance.show', $pay) }}" class="text-primary">{{ $w->resource_id }}</a>@else{{ $w->resource_id ?? '—' }}@endif</td>
                        <td><x-badge :color="['processed' => 'green', 'failed' => 'red', 'ignored' => 'gray', 'received' => 'orange'][$w->status] ?? 'gray'">{{ $w->status }}</x-badge></td>
                        <td class="max-w-xs truncate text-xs text-red-600" title="{{ $w->error }}">{{ $w->error }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10 text-center text-muted">Nenhum webhook recebido.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $events->links() }}</div>
    </div>
</x-layouts.admin>
