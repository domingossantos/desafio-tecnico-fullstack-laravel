import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <a
                href="#main-content"
                className="sr-only rounded-lg bg-card px-3 py-2 text-sm font-medium text-foreground shadow-pop focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:ring-[3px] focus:ring-ring/50 focus:outline-none"
            >
                Pular para o conteúdo principal
            </a>
            <AppSidebar />
            <AppContent variant="sidebar" className="overflow-x-hidden">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div
                    id="main-content"
                    tabIndex={-1}
                    className="mx-auto w-full max-w-[1120px] flex-1 px-4 pt-4 pb-6 focus:outline-none md:px-8 md:pt-7 md:pb-9"
                >
                    {children}
                </div>
            </AppContent>
        </AppShell>
    );
}
