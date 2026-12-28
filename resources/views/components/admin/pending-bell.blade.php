@props(['tasks', 'count' => 0])

{{--
Component contract:
- Props: tasks from PendingTasksService::all() and the badge count.
- Slots: none.
- Use for: the admin header bell; each row opens the list it counts.
--}}
<div class="relative" x-data="{ pendingOpen: false }" @keydown.escape.window="pendingOpen = false">
    <button
        type="button"
        class="admin-dashboard-icon-button relative"
        @click="pendingOpen = !pendingOpen"
        x-bind:aria-expanded="pendingOpen"
        aria-controls="admin-pending-panel"
        aria-label="{{ $count === 0 ? 'Nada por atender' : 'Por atender: '.$count }}"
        title="Por atender"
    >
        <x-ui.icon name="bell" />
        @if($count > 0)
            <span class="admin-dashboard-notification-count" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>
        @endif
    </button>
    <div id="admin-pending-panel" x-cloak x-show="pendingOpen" x-transition @click.outside="pendingOpen = false" class="admin-pending-panel">
        <p class="px-3 pb-1.5 pt-2 text-xs font-semibold text-slate-600">Por atender</p>
        @forelse($tasks as $task)
            <a href="{{ $task['href'] }}" @click="pendingOpen = false" class="focus-ring flex items-baseline gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                <strong class="min-w-6 text-right font-semibold tabular-nums text-slate-900">{{ $task['count'] }}</strong>
                <span>{{ $task['title'] }}</span>
            </a>
        @empty
            <p class="px-3 pb-3 text-sm text-slate-600">Estás al día.</p>
        @endforelse
    </div>
</div>
