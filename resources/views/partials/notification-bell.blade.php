@auth
@php
    $unreadNotificationsCount = auth()->user()->userNotifications()->whereNull('read_at')->count();
@endphp
<div id="notification-bell" class="fixed top-4 right-4 z-40">
    <div class="relative">
        <button id="notification-bell-btn" type="button" aria-label="Notifications"
                class="relative flex h-11 w-11 items-center justify-center rounded-2xl bg-white shadow-md ring-1 ring-gray-200 text-gray-700 hover:text-black transition">
            <i class="bi bi-bell-fill text-lg"></i>
            <span id="notification-bell-badge"
                  class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold items-center justify-center {{ $unreadNotificationsCount > 0 ? 'flex' : 'hidden' }}">
                {{ $unreadNotificationsCount }}
            </span>
        </button>

        <div id="notification-dropdown"
             class="hidden absolute right-0 mt-2 w-80 max-w-[90vw] max-h-96 overflow-y-auto rounded-2xl bg-white shadow-2xl ring-1 ring-gray-200 p-2">
            <div class="flex items-center justify-between px-2 py-1.5">
                <span class="text-sm font-bold text-gray-900">Notifications</span>
                <button id="notification-read-all" type="button" class="text-xs font-semibold text-blue-600 hover:underline">
                    Mark all as read
                </button>
            </div>
            <div id="notification-list" class="divide-y divide-gray-100"></div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('notification-bell');
    if (!root) return;

    const btn = document.getElementById('notification-bell-btn');
    const badge = document.getElementById('notification-bell-badge');
    const dropdown = document.getElementById('notification-dropdown');
    const list = document.getElementById('notification-list');
    const readAllBtn = document.getElementById('notification-read-all');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    function updateBadge(count) {
        if (count > 0) {
            badge.textContent = count;
            badge.classList.remove('hidden');
            badge.classList.add('flex');
        } else {
            badge.classList.add('hidden');
            badge.classList.remove('flex');
        }
    }

    function renderList(items) {
        list.innerHTML = '';
        if (!items.length) {
            const empty = document.createElement('p');
            empty.className = 'px-3 py-6 text-center text-xs text-gray-400';
            empty.textContent = 'No notifications yet.';
            list.appendChild(empty);
            return;
        }

        items.forEach(item => {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'w-full text-left px-3 py-3 rounded-xl hover:bg-gray-50 transition ' + (item.read_at ? 'opacity-70' : 'bg-blue-50/40');

            const title = document.createElement('p');
            title.className = 'text-sm font-semibold text-gray-900';
            title.textContent = item.title;

            const message = document.createElement('p');
            message.className = 'text-xs text-gray-600 mt-0.5';
            message.textContent = item.message;

            const time = document.createElement('p');
            time.className = 'text-[10px] text-gray-400 mt-1';
            time.textContent = item.created_at_human || '';

            row.appendChild(title);
            row.appendChild(message);
            row.appendChild(time);

            row.addEventListener('click', async () => {
                if (!item.read_at) {
                    await fetch(`{{ url('/notifications') }}/${item.id}/read`, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
                    });
                }
                if (item.url) {
                    window.location.href = item.url;
                } else {
                    dropdown.classList.add('hidden');
                    await load();
                }
            });

            list.appendChild(row);
        });
    }

    async function load() {
        try {
            const res = await fetch("{{ route('notifications.index') }}", {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            updateBadge(data.unread_count || 0);
            renderList(data.notifications || []);
        } catch (e) {
            console.warn('Failed to load notifications', e);
        }
    }

    btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        dropdown.classList.toggle('hidden');
        if (!dropdown.classList.contains('hidden')) {
            await load();
        }
    });

    readAllBtn.addEventListener('click', async () => {
        await fetch("{{ route('notifications.read-all') }}", {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
        });
        updateBadge(0);
        await load();
    });

    document.addEventListener('click', (e) => {
        if (!root.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });

    window.refreshNotificationBell = load;
    updateBadge({{ $unreadNotificationsCount }});
});
</script>
@endauth
