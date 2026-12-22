{{-- Folha de NPS do organizador. Variáveis: $url, $open (bool), $onState (expressão JS opcional) --}}
<div x-data="feedbackForm({ url: @js($url), kind: 'nps', open: {{ ($open ?? false) ? 'true' : 'false' }}{{ isset($onState) ? ', onState: '.$onState : '' }} })">
    <div x-show="!sent" class="flex flex-wrap items-center gap-3 rounded-2xl border border-primary/20 bg-primary/5 px-4 py-3">
        <span class="text-2xl">💬</span>
        <p class="min-w-0 flex-1 text-sm"><b>Como foi organizar pelo SolvPlay?</b> <span class="text-muted">Leva 10 segundos e ajuda muito.</span></p>
        <button type="button" @click="open = true" class="btn-primary btn-sm">Avaliar</button>
    </div>

    <template x-teleport="body">
        <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-[1200] flex items-end justify-center bg-deep/50 p-0 sm:items-center sm:p-4" @keydown.escape.window="open = false" @click.self="open = false">
            <div class="max-h-[92dvh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl sm:p-6" x-transition>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-3xl">🏁</p>
                        <h2 class="mt-1 text-xl">Como foi organizar pelo SolvPlay?</h2>
                        <p class="mt-1 text-sm text-muted">De 0 a 10, quanto você recomendaria o SolvPlay para outro organizador?</p>
                    </div>
                    <button type="button" @click="open = false" class="btn-ghost btn-sm" aria-label="Fechar"><x-icon name="x" class="size-5"/></button>
                </div>

                <div class="mt-4 grid grid-cols-11 gap-1">
                    <template x-for="n in 11" :key="n">
                        <button type="button" @click="score = n - 1" class="mono aspect-square rounded-lg border text-sm font-semibold transition"
                            :class="score === n - 1
                                ? { promoter: 'border-emerald-500 bg-emerald-500 text-white', neutral: 'border-amber-500 bg-amber-500 text-white', detractor: 'border-red-500 bg-red-500 text-white' }[tone(n - 1)]
                                : 'border-line bg-white hover:border-primary'" x-text="n - 1"></button>
                    </template>
                </div>
                <div class="mt-1 flex justify-between text-[11px] text-muted"><span>Nada provável</span><span>Muito provável</span></div>

                <div x-show="score !== null" x-transition class="mt-5 space-y-4">
                    <div>
                        <p class="text-sm font-semibold">O que mais ajudou?</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach(\App\Models\Feedback::HELPED as $t)
                                <button type="button" @click="toggle('{{ $t }}')" class="rounded-full border px-3 py-1 text-sm transition" :class="tags.includes('{{ $t }}') ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-line'">{{ \App\Models\Feedback::ORGANIZER_TAGS[$t] }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <p class="text-sm font-semibold">Algo atrapalhou?</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach(array_diff(array_keys(\App\Models\Feedback::ORGANIZER_TAGS), \App\Models\Feedback::HELPED) as $t)
                                <button type="button" @click="toggle('{{ $t }}')" class="rounded-full border px-3 py-1 text-sm transition" :class="tags.includes('{{ $t }}') ? 'border-red-400 bg-red-50 text-red-700' : 'border-line'">{{ \App\Models\Feedback::ORGANIZER_TAGS[$t] }}</button>
                            @endforeach
                        </div>
                    </div>
                    <textarea x-model="comment" maxlength="1000" rows="3" class="input" placeholder="Quer contar mais? O que faltou, o que podemos melhorar… (opcional)"></textarea>
                </div>

                <div class="mt-5 flex gap-2">
                    <button type="button" @click="open = false" class="btn-ghost flex-1">Agora não</button>
                    <button type="button" @click="send()" :disabled="score === null || sending" class="btn-primary flex-1"><span x-text="sending ? 'Enviando…' : 'Enviar'"></span></button>
                </div>
            </div>
        </div>
    </template>
</div>
