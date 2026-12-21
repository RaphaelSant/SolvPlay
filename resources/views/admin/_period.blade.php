<form method="GET" class="flex flex-wrap items-end gap-2">
    <div class="flex gap-1 rounded-xl bg-line/50 p-1">
        @foreach([7 => '7d', 30 => '30d', 90 => '90d', 365 => '12m'] as $d => $l)
            <a href="{{ request()->fullUrlWithQuery(['range' => $d, 'from' => null, 'to' => null]) }}" @class(['tab py-1', 'tab-on' => ! request('from') && (int) request('range', 30) === $d])>{{ $l }}</a>
        @endforeach
    </div>
    <input type="date" name="from" value="{{ request('from', $from->toDateString()) }}" class="input w-auto py-1.5 text-xs">
    <input type="date" name="to" value="{{ request('to', $to->toDateString()) }}" class="input w-auto py-1.5 text-xs">
    <button class="btn-outline btn-sm">Aplicar</button>
</form>
