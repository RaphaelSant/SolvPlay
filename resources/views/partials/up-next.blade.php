{{-- Próximos times e como os incompletos serão completados. $src = expressão JS do bloco up_next; $big = telão --}}
@php($big = $big ?? false)
<template x-if="{{ $src }} && {{ $src }}.queue.length">
    <div @class(['space-y-3', 'text-base sm:text-lg' => $big, 'text-sm' => ! $big])>
        <ol class="space-y-1.5">
            <template x-for="(t, i) in {{ $src }}.queue" :key="t.id">
                <li :class="i === 0 && 'rounded-xl bg-accent/5 px-2 py-1.5 -mx-2'">
                    <div class="flex items-center gap-2" :class="i === 0 && 'font-semibold'">
                        <span class="mono w-5 text-right text-xs text-muted" x-text="(i + 1) + 'º'"></span>
                        <span @class(['shrink-0 rounded-full', 'size-4' => $big, 'size-3' => ! $big]) :style="`background:${t.color}`"></span>
                        <span class="min-w-0 flex-1 truncate" x-text="t.name"></span>
                        <span x-show="i === 0" class="badge bg-accent/10 text-accent">Próximo</span>
                        <span class="mono text-xs" :class="t.incomplete ? 'rounded-md bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-700' : 'text-muted'" x-text="t.count + '/' + t.size"></span>
                    </div>
                    <p x-show="(t.players || []).length" @class(['ml-7 mt-0.5 leading-snug', 'text-sm' => $big, 'text-xs' => ! $big]) :class="i === 0 ? 'text-ink' : 'text-muted'" x-text="(t.players || []).join(', ')"></p>
                </li>
            </template>
        </ol>
        <template x-for="t in {{ $src }}.queue.filter((t) => t.incomplete)" :key="'fill' + t.id">
            <div class="rounded-xl bg-amber-50 px-3 py-2.5 text-amber-900">
                <p><b x-text="t.name + ' (' + t.count + '/' + t.size + ')'"></b> <span x-show="({{ $src }}.fill || []).some((f) => f.team === t.name)">completa com os <b x-text="t.size - t.count"></b> primeiros a chegar do time que perder:</span><span x-show="!({{ $src }}.fill || []).some((f) => f.team === t.name)">está incompleto.</span></p>
                <ul class="mt-1 space-y-0.5">
                    <template x-for="f in ({{ $src }}.fill || []).filter((f) => f.team === t.name)" :key="f.result">
                        <li>
                            <span x-text="f.loser ? 'Se o ' + f.loser + ' perder' : 'Empate (saem os dois)'"></span> →
                            <b x-text="f.players.length ? f.players.join(', ') : 'ninguém sobra'"></b>
                            <span x-show="f.players.length && f.players.length < f.need" class="text-xs" x-text="'(faltam ' + (f.need - f.players.length) + ')'"></span>
                        </li>
                    </template>
                    <li x-show="{{ $src }}.draw_rule === 'stays' && ({{ $src }}.fill || []).some((f) => f.team === t.name)">Empate → par ou ímpar: <b>quem perder sai</b> (como acima)</li>
                </ul>
                <p x-show="{{ $src }}.draw_rule !== 'stays' && ({{ $src }}.fill || []).some((f) => f.team === t.name)" class="mt-1 text-xs">No empate, quem ganhar o par ou ímpar volta primeiro na fila.</p>
                <p x-show="!({{ $src }}.fill || []).some((f) => f.team === t.name)" class="text-xs">{{ $big ? 'O organizador vai completar o time antes do jogo.' : 'Fora do modo pelada: complete manualmente na aba Times.' }}</p>
            </div>
        </template>
    </div>
</template>
