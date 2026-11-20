import { usePage } from '@inertiajs/react';

/**
 * El navegador interno de una app (App\Support\InAppBrowser, tarea 1.29):
 * Facebook, Instagram, Messenger o TikTok abren los enlaces dentro de la
 * app. Ahí las descargas no se guardan en el teléfono, y la orden sin
 * cuenta se queda en ese navegador al cerrar la app. El servidor lo
 * reconoce por el User-Agent y lo comparte con todas las páginas.
 */
export type InAppBrowser = {
    app: 'facebook' | 'instagram' | 'messenger' | 'tiktok';
    os: 'android' | 'ios' | 'other';
};

const appNames: Record<InAppBrowser['app'], string> = {
    facebook: 'Facebook',
    instagram: 'Instagram',
    messenger: 'Messenger',
    tiktok: 'TikTok',
};

/** El navegador de la app, o null en un navegador normal. */
export function useInAppBrowser(): InAppBrowser | null {
    return usePage().props.inAppBrowser ?? null;
}

export function appName(browser: InAppBrowser): string {
    return appNames[browser.app];
}

/** El navegador normal del teléfono, por su nombre. */
export function systemBrowserName(browser: InAppBrowser): string {
    return browser.os === 'android'
        ? 'Chrome'
        : browser.os === 'ios'
          ? 'Safari'
          : 'tu navegador';
}

/**
 * En Android, un enlace `intent://` abre la página en Chrome desde la app.
 * Si Chrome no está, se queda en la misma página (`browser_fallback_url`).
 */
export function chromeIntentUrl(url: string): string {
    const target = new URL(url, window.location.href);
    const scheme = target.protocol.replace(':', '');

    return `intent://${target.host}${target.pathname}${target.search}#Intent;scheme=${scheme};package=com.android.chrome;S.browser_fallback_url=${encodeURIComponent(target.href)};end`;
}
