import './bootstrap.js';
import '@fontsource-variable/inter';
import '../css/app.css';
import '../css/motion.css';
import '../css/enhancements.css';
import '../css/pos.css';

import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ToastProvider, ConfirmProvider } from '@/Components/ui';
import { InertiaFlashBridge } from '@/Components/InertiaFlashBridge';

const appName = import.meta.env.VITE_APP_NAME || 'WePOS';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.tsx`, import.meta.glob('./Pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);
        root.render(
            <ToastProvider>
                <ConfirmProvider>
                    <InertiaFlashBridge initialFlash={(props.initialPage.props as { flash?: never }).flash} />
                    <App {...props} />
                </ConfirmProvider>
            </ToastProvider>
        );
    },
    progress: {
        color: '#818cf8',
        delay: 120,
        showSpinner: false,
    },
});
