import * as React from 'react';
import { SidebarInset } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import type { AppVariant } from '@/types';

type Props = React.ComponentProps<'main'> & {
    variant?: AppVariant;
};

/**
 * Holds every signed-in page. The space at the bottom, a fifth of the screen, lets a page's last
 * content scroll up from the screen's edge, so menus and dropdowns there have room to open.
 */
export function AppContent({
    variant = 'sidebar',
    children,
    className,
    ...props
}: Props) {
    if (variant === 'sidebar') {
        return (
            <SidebarInset className={cn('pb-[20vh]', className)} {...props}>
                {children}
            </SidebarInset>
        );
    }

    return (
        <main
            className={cn(
                'mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl pb-[20vh]',
                className,
            )}
            {...props}
        >
            {children}
        </main>
    );
}
