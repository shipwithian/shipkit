import type { ComponentProps } from 'react';
import { SidebarInset } from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';

/**
 * Holds every signed-in page. The space at the bottom, a fifth of the screen, lets a page's last
 * content scroll up from the screen's edge, so menus and dropdowns there have room to open.
 */
export function AppContent({ className, ...props }: ComponentProps<'main'>) {
    return <SidebarInset className={cn('pb-[20vh]', className)} {...props} />;
}
