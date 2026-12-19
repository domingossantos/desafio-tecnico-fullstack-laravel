import { Link } from '@inertiajs/react';
import { Menu, Plus } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { create } from '@/routes/reimbursements';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { setOpenMobile } = useSidebar();

    return (
        <>
            {/* Celular: barra fixa com o menu (hambúrguer), o logo e um atalho para nova solicitação. */}
            <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center justify-between gap-2 border-b bg-background/85 px-3 backdrop-blur-md md:hidden">
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-10"
                    onClick={() => setOpenMobile(true)}
                    data-test="mobile-menu-button"
                >
                    <Menu className="size-5" />
                    <span className="sr-only">Abrir menu</span>
                </Button>

                <Link
                    href={dashboard()}
                    className="flex items-center gap-2 font-semibold tracking-tight"
                >
                    <span className="flex size-7 items-center justify-center rounded-lg bg-linear-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                        <AppLogoIcon className="size-4" />
                    </span>
                    Reembolsos
                </Link>

                <Button
                    size="icon"
                    className="size-10 rounded-full bg-linear-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-500/25"
                    asChild
                >
                    <Link href={create()}>
                        <Plus className="size-5" />
                        <span className="sr-only">Nova solicitação</span>
                    </Link>
                </Button>
            </header>

            {/* Telas maiores: botão de recolher o menu e o caminho da página. */}
            <header className="hidden h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:flex">
                <div className="flex items-center gap-2">
                    <SidebarTrigger className="-ml-1" />
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </header>
        </>
    );
}
