import type { InAppBrowser } from '@/lib/in-app-browser';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            turnstileSiteKey: string | null;
            /** El navegador de Facebook, Instagram, Messenger o TikTok (1.29); null en los demás. */
            inAppBrowser: InAppBrowser | null;
            [key: string]: unknown;
        };
    }
}
