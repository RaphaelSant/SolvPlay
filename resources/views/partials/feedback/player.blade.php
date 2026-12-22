{{-- Avaliação do jogador (1–5 estrelas). Variáveis: $url, $given (bool), $myScore --}}
<div x-data="feedbackForm({ url: @js($url), kind: 'stars', sent: {{ $given ? 'true' : 'false' }} })" class="card card-pad">
    <div x-show="!sent">
        <h2 class="text-base">Como foi a partida? ⚽</h2>
        <p class="text-sm text-muted">Sua avaliação vai para o organizador.</p>
        <div class="mt-3 flex gap-1" @mouseleave="hover = 0">
            <template x-for="n in 5" :key="n">
                <button type="button" @click="score = n" @mouseenter="hover = n" class="text-4xl leading-none transition hover:scale-110" :class="(hover || score || 0) >= n ? 'text-amber-400' : 'text-line'" :aria-label="n + ' estrelas'">★</button>
            </template>
        </div>
        <div x-show="score" x-transition class="mt-3 space-y-3">
            <textarea x-model="comment" maxlength="1000" rows="2" class="input" placeholder="Quer deixar um recado? (opcional)"></textarea>
            <button type="button" @click="send()" :disabled="sending" class="btn-primary"><span x-text="sending ? 'Enviando…' : 'Enviar avaliação'"></span></button>
        </div>
    </div>
    <p x-cloak x-show="sent" class="text-sm"><b>Valeu! ⭐</b> <span class="text-muted">Sua avaliação foi enviada ao organizador.</span></p>
</div>
