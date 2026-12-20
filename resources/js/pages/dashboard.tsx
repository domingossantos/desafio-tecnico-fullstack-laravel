import { Head, Link } from '@inertiajs/react';
import { LayoutDashboard, Plus, ReceiptText } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import {
    create as createRoute,
    index as indexRoute,
} from '@/routes/reimbursement-requests';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Painel',
        href: dashboard(),
    },
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Painel" />
            <PageHeader
                title="Painel"
                eyebrow="Reembolsos"
                actions={
                    <>
                        <Button
                            asChild
                            variant="outline"
                            className="max-sm:w-full"
                        >
                            <Link href={indexRoute.url()}>
                                <ReceiptText aria-hidden="true" />
                                Ver solicitações
                            </Link>
                        </Button>
                        <Button asChild className="max-sm:w-full">
                            <Link href={createRoute.url()}>
                                <Plus aria-hidden="true" />
                                Nova solicitação
                            </Link>
                        </Button>
                    </>
                }
            />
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
