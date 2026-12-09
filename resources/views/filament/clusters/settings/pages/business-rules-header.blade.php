<header class="flex flex-wrap items-center justify-between gap-4">
    <div class="flex flex-col gap-0.5">
        <h1 class="text-h2 font-semibold text-ink">Business rules</h1>
        <p class="text-admin-body text-ink-secondary">27 rules. Each one is a plain question.</p>
    </div>
    @if (config('drc.approval_labels'))
    <span @class([
        'inline-flex items-center gap-1.5 rounded-full py-[5px] ps-2.5 pe-3 text-label-s font-medium',
        'bg-success-bg text-success' => $approved === $total,
        'bg-warning-bg text-warning' => $approved !== $total,
    ])>
        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        {{ $approved }} of {{ $total }} approved
    </span>
    @endif
</header>
