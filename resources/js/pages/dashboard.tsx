import { Head, usePage } from '@inertiajs/react';
import { ArrowRight, CircleCheck, FilePen, FilePlus2, ListChecks } from 'lucide-react';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';
import { create, index } from '@/routes/reimbursements';
import type { BreadcrumbItem } from '@/types';

type Draft = {
    id: number;
    justification: string;
    department: string;
    total: string;
    updatedAt: string;
    editUrl: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Início',
        href: dashboard(),
    },
];

// Links comuns (<a>): o wizard e os rascunhos ainda são Livewire.
const shortcuts = [
    {
        title: 'Nova solicitação',
        description: 'Cadastre as despesas e envie para análise.',
        href: create().url,
        icon: FilePlus2,
    },
    {
        title: 'Minhas solicitações',
        description: 'Acompanhe a situação e o resultado de cada uma.',
        href: index().url,
        icon: ListChecks,
    },
];

export default function Dashboard({ drafts }: { drafts: Draft[] }) {
    const { auth, flash } = usePage().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Início" />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-6">
                {flash.status && (
                    <Alert data-test="status-message">
                        <CircleCheck className="text-green-600" />
                        <AlertTitle>{flash.status}</AlertTitle>
                    </Alert>
                )}

                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Olá, {firstName}!
                    </h1>
                    <p className="text-muted-foreground">
                        O que você quer fazer hoje?
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    {shortcuts.map((shortcut) => (
                        <a
                            key={shortcut.title}
                            href={shortcut.href}
                            className="group rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Card className="h-full transition-colors group-hover:border-primary/40 group-hover:bg-accent/40">
                                <CardHeader className="flex flex-row items-center gap-4">
                                    <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <shortcut.icon className="size-5" />
                                    </div>
                                    <div className="flex-1 space-y-1">
                                        <CardTitle>{shortcut.title}</CardTitle>
                                        <CardDescription>
                                            {shortcut.description}
                                        </CardDescription>
                                    </div>
                                    <ArrowRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-1" />
                                </CardHeader>
                            </Card>
                        </a>
                    ))}
                </div>

                <section className="space-y-4">
                    <div>
                        <h2 className="text-lg font-semibold">Meus rascunhos</h2>
                        <p className="text-sm text-muted-foreground">
                            Solicitações ainda não enviadas. Continue de onde
                            parou.
                        </p>
                    </div>

                    {drafts.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            Você não tem rascunhos. Comece uma nova
                            solicitação.
                        </div>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {drafts.map((draft) => (
                                <li
                                    key={draft.id}
                                    className="flex flex-wrap items-center gap-4 p-4"
                                    data-test="draft-item"
                                >
                                    <FilePen className="size-5 shrink-0 text-muted-foreground" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {draft.justification}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {draft.department} · R${' '}
                                            {draft.total} · atualizado em{' '}
                                            {draft.updatedAt}
                                        </p>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={draft.editUrl}>Continuar</a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
