import { Link, usePage } from '@inertiajs/react';
import { Globe, LayoutGrid } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavAppearance } from '@/components/nav-appearance';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard, home } from '@/routes';
import type { FeatureNavItem, NavItem } from '@/types';

const featureNavItems = Object.values(
    import.meta.glob<FeatureNavItem>('../navigation/*.ts', {
        eager: true,
        import: 'default',
    }),
).sort((a, b) => a.title.localeCompare(b.title));

export function AppSidebar() {
    const { viewable } = usePage().props;
    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
        ...featureNavItems.filter(
            (item) => !item.viewable || viewable.includes(item.viewable),
        ),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip="Website">
                            <Link href={home()}>
                                <Globe />
                                <span>Website</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavAppearance />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
