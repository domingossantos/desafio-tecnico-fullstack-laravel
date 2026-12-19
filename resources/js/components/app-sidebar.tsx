import { Link, router } from '@inertiajs/react';
import { LayoutGrid, ListChecks, Plus, ShieldCheck, X } from 'lucide-react';
import { useEffect } from 'react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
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
];

const approvalRules = [
    'Até R$ 500,00 por despesa',
    'Data de gasto não pode ser futura',
    'Cada comprovante só uma vez',
];

export function AppSidebar() {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    // No celular o menu é uma gaveta: fecha sozinho ao abrir outra página.
    useEffect(
        () => router.on('navigate', () => setOpenMobile(false)),
        [setOpenMobile],
    );

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="relative gap-3 pb-1">
                <button
                    type="button"
                    onClick={() => setOpenMobile(false)}
                    className="absolute top-4 right-3 flex size-8 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-foreground md:hidden"
                >
                    <X className="size-5" />
                    <span className="sr-only">Fechar menu</span>
                </button>

                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="hover:bg-transparent active:bg-transparent"
                        >
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>

                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={isCurrentUrl(create())}
                            tooltip={{ children: 'Nova solicitação' }}
                            className="h-10 justify-center rounded-lg bg-linear-to-br from-indigo-500 to-violet-600 font-medium text-white shadow-md shadow-indigo-500/25 transition hover:from-indigo-500 hover:to-violet-500 hover:text-white hover:shadow-indigo-500/40 active:text-white data-[active=true]:text-white [&>svg]:size-[18px]"
                            data-test="sidebar-new-request"
                        >
                            <Link href={create()} prefetch>
                                <Plus />
                                <span>Nova solicitação</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="pt-2">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter className="gap-3">
                <SidebarGroup className="p-0 group-data-[collapsible=icon]:hidden">
                    <div className="rounded-xl border border-sidebar-border bg-background/60 p-3.5 dark:bg-white/[0.03]">
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <span className="flex size-6 items-center justify-center rounded-md bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                <ShieldCheck className="size-3.5" />
                            </span>
                            Regras de aprovação
                        </div>
                        <ul className="mt-2.5 space-y-1.5 text-xs text-muted-foreground">
                            {approvalRules.map((rule) => (
                                <li key={rule} className="flex gap-2">
                                    <span className="mt-1.5 size-1 shrink-0 rounded-full bg-muted-foreground/60" />
                                    {rule}
                                </li>
                            ))}
                        </ul>
                    </div>
                </SidebarGroup>

                <SidebarSeparator className="mx-0" />

                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
