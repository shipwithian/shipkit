import { Link, usePage } from '@inertiajs/react';
import {
    Bot,
    KeyRound,
    LockKeyhole,
    Palette,
    ShieldCheck,
    UserRound,
    Users,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAiAssistants } from '@/routes/ai-assistants';
import { edit as editAppearance } from '@/routes/appearance';
import { index as permissionsIndex } from '@/routes/permissions';
import { index as rolesIndex } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';
import { PageContainer } from '@/components/page-container';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: UserRound,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: LockKeyhole,
    },
    {
        title: 'AI assistants',
        href: editAiAssistants(),
        icon: Bot,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: Palette,
    },
];

/**
 * The access-control pages, each shown only to who may open it, as its policy decides.
 */
function accessControlNavItems(can: {
    viewRoles: boolean;
    viewPermissions: boolean;
    viewUsers: boolean;
}): NavItem[] {
    return [
        ...(can.viewUsers
            ? [{ title: 'Users', href: usersIndex(), icon: Users }]
            : []),
        ...(can.viewRoles
            ? [{ title: 'Roles', href: rolesIndex(), icon: ShieldCheck }]
            : []),
        ...(can.viewPermissions
            ? [
                  {
                      title: 'Permissions',
                      href: permissionsIndex(),
                      icon: KeyRound,
                  },
              ]
            : []),
    ];
}

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const page = usePage();
    const accessControlItems = accessControlNavItems(page.props.auth.can);
    const isAccountPage = page.component.startsWith('settings/');
    const navItems = [...sidebarNavItems, ...accessControlItems];
    const nav = useRef<HTMLElement>(null);

    // On a phone the tabs are wider than the screen, so slide the open one into the middle: when a
    // page opens, and again when the web font arrives and changes the tabs' widths.
    useEffect(() => {
        const tabs = nav.current;
        const openTab = tabs?.querySelector('[aria-current="page"]');

        if (!tabs || !openTab) {
            return;
        }

        const observer = new ResizeObserver(() => {
            const tabsBox = tabs.getBoundingClientRect();
            const openTabBox = openTab.getBoundingClientRect();

            tabs.scrollLeft +=
                openTabBox.left +
                openTabBox.width / 2 -
                (tabsBox.left + tabsBox.width / 2);
        });

        // Every tab, because a wider one before the open tab moves it without resizing it.
        for (const tab of tabs.children) {
            observer.observe(tab);
        }

        return () => observer.disconnect();
    }, [page.component]);

    return (
        <PageContainer className="block py-6 lg:py-6">
            <Heading
                as="h1"
                title="Settings"
                description={
                    accessControlItems.length > 0
                        ? 'Manage your account, and who can do what in the app'
                        : 'Manage your profile and account settings'
                }
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full lg:w-48 lg:shrink-0">
                    <nav
                        ref={nav}
                        className="flex flex-row gap-1 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible lg:pb-0"
                        aria-label="Settings"
                    >
                        {navItems.map((item, index) => {
                            const active = isCurrentOrParentUrl(item.href);

                            return (
                                <Button
                                    key={`${toUrl(item.href)}-${index}`}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn(
                                        'shrink-0 justify-start lg:w-full',
                                        {
                                            'bg-muted': active,
                                        },
                                    )}
                                >
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                    >
                                        {item.icon && (
                                            <item.icon
                                                aria-hidden="true"
                                                className="h-4 w-4"
                                            />
                                        )}
                                        {item.title}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div
                    className={cn(
                        'min-w-0 flex-1',
                        isAccountPage && 'md:max-w-2xl',
                    )}
                >
                    <section
                        className={cn(
                            'space-y-12',
                            isAccountPage && 'max-w-xl',
                        )}
                    >
                        {children}
                    </section>
                </div>
            </div>
        </PageContainer>
    );
}
