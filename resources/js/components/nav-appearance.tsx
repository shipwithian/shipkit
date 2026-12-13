import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { AppearanceToggleTab } from '@/components/appearance-tabs';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';

const ORDER: Appearance[] = ['light', 'dark', 'system'];

const META: Record<Appearance, { label: string; icon: LucideIcon }> = {
    light: { label: 'Light', icon: Sun },
    dark: { label: 'Dark', icon: Moon },
    system: { label: 'System', icon: Monitor },
};

export function NavAppearance() {
    const { state, isMobile } = useSidebar();
    const { appearance, updateAppearance } = useAppearance();

    if (state === 'collapsed' && !isMobile) {
        const current = META[appearance];
        const Icon = current.icon;
        const next = ORDER[(ORDER.indexOf(appearance) + 1) % ORDER.length];

        return (
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        tooltip={`Appearance: ${current.label}`}
                        aria-label={`Appearance: ${current.label}. Switch to ${META[next].label}`}
                        onClick={(event) => updateAppearance(next, event)}
                    >
                        <Icon />
                        <span>{current.label}</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <AppearanceToggleTab compact />
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
