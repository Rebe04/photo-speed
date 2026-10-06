import AppLogoIcon from '@/components/app-logo-icon';
import { Wordmark } from '@/components/brand/logo';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center">
                <AppLogoIcon className="size-6 text-sidebar-foreground" />
            </div>
            <div className="ml-1 flex flex-1 items-center">
                <Wordmark className="h-3 w-auto text-sidebar-foreground" />
            </div>
        </>
    );
}
