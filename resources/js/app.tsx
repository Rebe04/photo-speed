import '@fontsource-variable/archivo/wdth.css';
import { createInertiaApp } from '@inertiajs/react';
import { MotionProvider } from '@/components/motion/motion-provider';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // La página de enlaces (1.31) va sin el menú del sitio, como Linktree.
            case name === 'public/links':
                return null;
            case name === 'welcome':
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('styleguide/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <MotionProvider>
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster />
                </TooltipProvider>
            </MotionProvider>
        );
    },
    progress: {
        // Rojo REC: la barra de carga es un indicador de «grabando».
        color: '#FF3B30',
    },
});

// This will set light / dark mode on load...
initializeTheme();
