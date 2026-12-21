<x-layouts.admin title="Registro de auditoria">
    <a href="{{ route('admin.audit.index') }}" class="btn-ghost btn-sm -ml-2"><x-icon name="arrow-left" class="size-4"/>Auditoria</a>
    <section class="card card-pad space-y-4">
        <div class="flex flex-wrap items-center gap-3"><h2 class="mono text-lg">{{ $log->action }}</h2><x-badge color="deep">#{{ $log->id }}</x-badge></div>
        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="kpi-label">Data</dt><dd class="mono">{{ $log->created_at->format('d/m/Y H:i:s') }}</dd></div>
            <div><dt class="kpi-label">Autor</dt><dd>{{ $log->actor?->name ?? 'Sistema' }} <span class="text-xs text-muted">{{ $log->actor?->email }}</span></dd></div>
            <div><dt class="kpi-label">Alvo</dt><dd class="mono">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—' }}</dd></div>
            <div><dt class="kpi-label">IP</dt><dd class="mono">{{ $log->ip }}</dd></div>
        </dl>
        <p class="text-xs text-muted">{{ $log->user_agent }}</p>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach(['Antes' => $log->before, 'Depois' => $log->after, 'Contexto' => $log->meta] as $t => $data)
                <div><p class="label">{{ $t }}</p><pre class="mono max-h-96 overflow-auto rounded-xl bg-deep p-3 text-[11px] text-white/90">{{ $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—' }}</pre></div>
            @endforeach
        </div>
        <p class="text-xs text-muted"><x-icon name="lock" class="inline size-3"/> Registros de auditoria são imutáveis.</p>
    </section>
</x-layouts.admin>
