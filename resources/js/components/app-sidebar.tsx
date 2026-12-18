import { Link } from '@inertiajs/react';
import { FilePlus2, LayoutGrid, ListChecks } from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
import { dashboard } from '@/routes';
import { create, index } from '@/routes/reimbursements';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Início',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Minhas solicitações',
        href: index(),
        icon: ListChecks,
    },
    {
        title: 'Nova solicitação',
        href: create(),
        icon: FilePlus2,
        fullPageLoad: true,
    },
];

export function AppSidebar() {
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
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
