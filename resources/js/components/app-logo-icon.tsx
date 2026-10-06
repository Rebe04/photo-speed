import type { SVGAttributes } from 'react';
import { LogoSymbol } from '@/components/brand/logo';

export default function AppLogoIcon(props: SVGAttributes<SVGSVGElement>) {
    return <LogoSymbol {...props} />;
}
