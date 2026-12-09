{{-- Prices the owner has not set yet, worded for renters ("Beach chairs · To be confirmed"). --}}
@foreach ($quote->missing as $missing)
    @continue(str_starts_with($missing, 'How extras'))
    <div class="flex justify-between gap-3"><dt class="text-ink-secondary">{{ str(preg_replace('/\s*\(rule \d+\)/', '', $missing))->replaceEnd(' price', '') }}</dt><dd class="text-ink-secondary">To be confirmed</dd></div>
@endforeach
