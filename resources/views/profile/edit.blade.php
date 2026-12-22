<x-layouts.app title="Meu perfil">
    <div class="mx-auto max-w-3xl space-y-5">
        <div class="flex items-center gap-4">
            <x-avatar :user="$user" size="size-16"/>
            <div>
                <h1 class="text-2xl">{{ $user->name }}</h1>
                <p class="text-sm text-muted">{{ $user->role->label() }} · Plano <b class="text-primary">{{ $currentPlan?->name }}</b> · <a href="{{ route('players.show', $user) }}" class="font-semibold text-primary">ver perfil público</a></p>
            </div>
        </div>

        @if($user->role->value === 'player')
            <div class="card card-pad flex flex-wrap items-center gap-3 bg-primary-50">
                <span class="text-2xl">📋</span><p class="flex-1 text-sm"><b>Quer organizar partidas?</b> Ative o modo organizador gratuitamente.</p>
                <form method="POST" action="{{ route('profile.organizer') }}">@csrf<button class="btn-primary btn-sm">Ativar</button></form>
            </div>
        @endif

        <div x-data x-cloak x-show="$store.pwa.canShow" class="card card-pad flex flex-wrap items-center gap-3">
            <img src="{{ asset('icons/icon-192.png') }}" alt="" class="size-11 rounded-xl">
            <p class="flex-1 text-sm"><b>Instale o SolvPlay no celular</b><br><span class="text-muted">Abre direto da tela inicial, em tela cheia, como um app.</span></p>
            <button type="button" @click="$store.pwa.install()" class="btn-primary btn-sm"><x-icon name="download" class="size-4"/>Instalar app</button>
        </div>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card card-pad space-y-4" x-data="{ lat: @js($user->lat), lng: @js($user->lng), async locate() { try { const p = await new Promise((r, j) => navigator.geolocation.getCurrentPosition(r, j, { timeout: 10000 })); this.lat = p.coords.latitude.toFixed(6); this.lng = p.coords.longitude.toFixed(6); toast('Localização atualizada. Salve para aplicar.'); } catch { toast('Não foi possível obter a localização.', 'error'); } } }">
            @csrf @method('PATCH')
            <h2 class="text-base">Dados pessoais</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="Nome" name="name"><input id="name" name="name" value="{{ old('name', $user->name) }}" required class="input"></x-field>
                <x-field label="E-mail" name="email"><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required class="input"></x-field>
                <x-field label="Celular" name="phone"><input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" class="input"></x-field>
                <x-field label="Cidade" name="city"><input id="city" name="city" value="{{ old('city', $user->city) }}" class="input"></x-field>
            </div>
            <x-field label="Bio" name="bio" hint="Até 280 caracteres"><textarea id="bio" name="bio" rows="2" maxlength="280" class="input">{{ old('bio', $user->bio) }}</textarea></x-field>
            <x-field label="Foto" name="avatar" hint="JPG, PNG ou WebP. Fotos do celular são reduzidas automaticamente.">
                <div x-data="imageResize({ max: 1024 })" class="flex items-center gap-3">
                    <img x-show="preview" x-cloak :src="preview" alt="Prévia da nova foto" class="size-14 shrink-0 rounded-full object-cover ring-2 ring-primary/20">
                    <input id="avatar" type="file" name="avatar" accept="image/*" @change="pick($event)" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-1 file:text-sm file:font-semibold file:text-primary">
                    <span x-show="working" x-cloak class="size-5 shrink-0 animate-spin rounded-full border-2 border-primary border-t-transparent" aria-label="Preparando foto"></span>
                </div>
            </x-field>
            <div>
                <p class="label">Esportes favoritos</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($sports as $s)
                        <label class="chip has-checked:chip-on"><input type="checkbox" name="preferred_sports[]" value="{{ $s->id }}" class="sr-only" @checked(in_array($s->id, old('preferred_sports', $user->preferred_sports ?? [])))>{{ $s->emoji }} {{ $s->name }}</label>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3 rounded-xl bg-surface p-3">
                <x-icon name="pin" class="size-5 text-primary"/>
                <p class="flex-1 text-sm">Localização padrão do mapa <span class="mono block text-xs text-muted" x-text="lat ? `${(+lat).toFixed(4)}, ${(+lng).toFixed(4)}` : 'não definida'"></span></p>
                <button type="button" @click="locate()" class="btn-outline btn-sm">Usar GPS</button>
                <button type="button" x-show="lat" @click="lat = ''; lng = ''" class="btn-ghost btn-sm">Limpar</button>
                <input type="hidden" name="lat" :value="lat"><input type="hidden" name="lng" :value="lng">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="marketing_opt_in" value="1" class="checkbox" @checked($user->marketing_opt_in)> Receber novidades e partidas recomendadas</label>
            <div class="flex justify-end"><button class="btn-primary">Salvar perfil</button></div>
        </form>

        <form method="POST" action="{{ route('profile.password') }}" class="card card-pad space-y-4">
            @csrf @method('PUT')
            <h2 class="text-base">Alterar senha</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-field label="Senha atual" name="current_password"><input id="current_password" type="password" name="current_password" required autocomplete="current-password" class="input"></x-field>
                <x-field label="Nova senha" name="password"><input id="password" type="password" name="password" required autocomplete="new-password" class="input"></x-field>
                <x-field label="Confirmar" name="password_confirmation"><input id="password_confirmation" type="password" name="password_confirmation" required class="input"></x-field>
            </div>
            <div class="flex justify-end"><button class="btn-outline">Alterar senha</button></div>
        </form>

        <section class="card card-pad space-y-4">
            <h2 class="flex items-center gap-2 text-base"><x-icon name="shield" class="size-4 text-primary"/>Privacidade e LGPD</h2>
            <p class="text-sm text-muted">Consentimento registrado em <span class="mono">{{ $user->lgpd_consent_at?->format('d/m/Y H:i') ?? '—' }}</span>. Você pode baixar seus dados ou excluir sua conta a qualquer momento.</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('profile.export') }}" class="btn-outline"><x-icon name="download" class="size-4"/>Baixar meus dados (JSON)</a>
                <a href="{{ route('privacy') }}" class="btn-ghost">Política de privacidade</a>
            </div>
            @unless($user->isSuperadmin())
                <details class="rounded-xl border border-red-200 bg-red-50/50 p-4">
                    <summary class="cursor-pointer text-sm font-semibold text-red-700">Excluir minha conta</summary>
                    <form method="POST" action="{{ route('profile.destroy') }}" class="mt-3 space-y-3" x-data x-confirm="'Esta ação é irreversível. Excluir sua conta?'">
                        @csrf @method('DELETE')
                        <p class="text-sm text-red-700/80">Sua assinatura será cancelada e seus dados pessoais anonimizados. Registros financeiros são mantidos de forma desvinculada por obrigação legal.</p>
                        <x-field label="Confirme sua senha" name="password"><input type="password" name="password" required class="input" autocomplete="current-password"></x-field>
                        <button class="btn-danger">Excluir definitivamente</button>
                    </form>
                </details>
            @endunless
        </section>
    </div>
</x-layouts.app>
