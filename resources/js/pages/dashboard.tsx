import { Head } from '@inertiajs/react';
import { LayoutDashboard } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
    },
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <PageHeader title="Dashboard" />
            <SectionCard contentClassName="py-4">
                <EmptyState
                    icon={LayoutDashboard}
                    title="Nada por aqui ainda"
                    description="Os dados do painel aparecerão aqui quando estiverem disponíveis."
                />
            </SectionCard>
        </AppLayout>
    );
}
