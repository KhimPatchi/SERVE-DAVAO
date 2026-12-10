import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

if (
    typeof window.Echo?.private !== 'function' &&
    import.meta.env.VITE_REVERB_APP_KEY &&
    import.meta.env.VITE_REVERB_HOST
) {
    try {
        const useTLS = (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https';
        const configuredPort = import.meta.env.VITE_REVERB_PORT
            ? Number(import.meta.env.VITE_REVERB_PORT)
            : (useTLS ? 443 : 80);

        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST,
            wsPort: useTLS ? 80 : configuredPort,
            wssPort: useTLS ? configuredPort : 443,
            forceTLS: useTLS,
            enabledTransports: ['ws', 'wss'],
            encrypted: useTLS,
            disableStats: true,
        });

        const pusher = window.Echo?.connector?.pusher;
        const connection = pusher?.connection;

        if (connection) {
            let reconnectAttempt = 0;
            let reconnectTimer = null;

            const scheduleReconnect = (reason) => {
                if (reconnectTimer) return;
                reconnectAttempt += 1;
                const delayMs = Math.min(30000, 1000 * Math.pow(2, reconnectAttempt - 1));
                console.warn(`[Reverb] ${reason}; reconnect attempt #${reconnectAttempt} in ${delayMs}ms`);
                reconnectTimer = setTimeout(() => {
                    reconnectTimer = null;
                    if (connection.state !== 'connected' && connection.state !== 'connecting') {
                        pusher.connect();
                    }
                }, delayMs);
            };

            connection.bind('state_change', ({ previous, current }) => {
                console.info(`[Reverb] state ${previous} -> ${current}`);
                if (current === 'connected') {
                    reconnectAttempt = 0;
                    if (reconnectTimer) {
                        clearTimeout(reconnectTimer);
                        reconnectTimer = null;
                    }
                }
            });

            connection.bind('error', (err) => {
                const msg = err?.error?.data?.message || err?.data?.message || err?.type || 'Reconnecting...';
                console.warn('[Reverb] connection error:', msg, err);
            });

            connection.bind('unavailable', () => scheduleReconnect('unavailable'));
            connection.bind('disconnected', () => scheduleReconnect('disconnected'));
        }
    } catch (e) {
        console.warn('[Reverb] Echo initialization skipped:', e);
    }
}
