import { Link } from '@inertiajs/react';
import { BookOpen, FileText, FolderGit2, LayoutGrid } from 'lucide-react';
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
import { dashboard } from '@/routes';
import { index as reimbursementRequestsIndex } from '@/routes/reimbursement-requests';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Painel',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Solicitações',
        href: reimbursementRequestsIndex(),
        icon: FileText,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repositório',
        href: 'https://github.com/skay1994/desafio-tecnico-fullstack-laravel',
        icon: FolderGit2,
    },
    {
        title: 'Documentação',
        href: 'https://github.com/skay1994/desafio-tecnico-fullstack-laravel#readme',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="px-3 pt-4 pb-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="h-12 gap-2.5 px-2 hover:bg-sidebar-accent/60 focus-visible:ring-sidebar-ring"
                        >
                            <Link href={dashboard()} prefetch>
                                <AppLogo tone="mint" />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-1 pt-1">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter className="mt-auto gap-1 border-t border-sidebar-border px-2 pt-2 pb-2">
                <NavFooter items={footerNavItems} className="mt-0" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
