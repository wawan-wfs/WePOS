import React from 'react';
import { router } from '@inertiajs/react';
import { toast } from '@/Components/ui';

type Flash = Partial<Record<'success' | 'error' | 'warning' | 'info', string | null>> | null | undefined;

function emit(flash: Flash) {
    if (!flash) return;
    (['success', 'error', 'warning', 'info'] as const).forEach((type) => {
        const message = flash[type];
        if (message) toast[type](message);
    });
}

/**
 * Turns Laravel flash messages (`->with('success', …)`) into toasts — they were shared with Inertia
 * but never rendered before. Also surfaces a generic `errors.error` validation bag entry.
 *
 * Partial reloads keep the previous `flash` object by reference, so we only toast a flash we haven't seen.
 */
export const InertiaFlashBridge: React.FC<{ initialFlash?: Flash }> = ({ initialFlash }) => {
    React.useEffect(() => {
        let lastSeen: Flash = null;

        if (initialFlash) {
            lastSeen = initialFlash;
            emit(initialFlash);
        }

        const offSuccess = router.on('success', (event) => {
            const flash = (event.detail.page.props as { flash?: Flash }).flash;
            if (flash && flash !== lastSeen) {
                lastSeen = flash;
                emit(flash);
            }
        });

        const offError = router.on('error', (event) => {
            const errors = event.detail.errors as Record<string, string> | undefined;
            if (errors?.error) toast.error(errors.error);
        });

        const offException = router.on('exception', () => {
            toast.error('Terjadi kesalahan jaringan. Periksa koneksi Anda lalu coba lagi.');
        });

        return () => {
            offSuccess();
            offError();
            offException();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return null;
};

export default InertiaFlashBridge;
