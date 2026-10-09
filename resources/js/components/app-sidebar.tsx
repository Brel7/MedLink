import { Link, usePage } from '@inertiajs/react';
import { UserCog } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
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
import { homeIcon, roleModules } from '@/lib/role-navigation';
import type { RoleName } from '@/lib/role-navigation';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import type { NavItem } from '@/types';

function navigationFor(role: RoleName | null): NavItem[] {
    return [
        { title: 'Accueil', href: dashboard(), icon: homeIcon },
        ...(role
            ? roleModules[role].map((module) => ({
                  title: module.title,
                  href: module.href ?? dashboard(),
                  icon: module.icon,
                  disabled: module.href === undefined,
              }))
            : []),
        { title: 'Profil et sécurité', href: editProfile(), icon: UserCog },
    ];
}

const footerNavItems: NavItem[] = [];

export function AppSidebar() {
    const { auth } = usePage().props;
    const mainNavItems = navigationFor(
        (auth.user?.role as RoleName | null) ?? null,
    );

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
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
