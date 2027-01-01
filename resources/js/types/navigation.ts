import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};

/** A feature's item in the main sidebar, exported from `resources/js/navigation/{feature}.ts`. */
export type FeatureNavItem = NavItem & {
    icon: LucideIcon;
    /** The model whose policy's `viewAny` decides who sees the item; leave it out for everyone. */
    viewable?: string;
};
