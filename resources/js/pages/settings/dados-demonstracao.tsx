import { Head, useForm } from '@inertiajs/react';
import { Database, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { editar, gerar } from '@/routes/dados-demonstracao';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dados de demonstração', href: editar() },
];

export default function DadosDemonstracao() {
    const [aberto, setAberto] = useState(false);
    const formulario = useForm({ confirmacao: true });

    function confirmarGeracao() {
        formulario.post(gerar.url(), {
            onSuccess: () => setAberto(false),
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dados de demonstração" />
            <h1 className="sr-only">Dados de demonstração</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Dados de demonstração"
                        description="Preencha sua conta com exemplos para testar o sistema de reembolsos."
                    />

                    <div className="space-y-4 rounded-xl border bg-card p-5">
                        <div className="flex items-start gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                <Database
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </div>
                            <div className="space-y-1">
                                <h2 className="font-semibold">
                                    150 solicitações fictícias
                                </h2>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    Inclui rascunhos, solicitações aguardando
                                    processamento, em processamento, processadas
                                    e em falha, com diferentes despesas e
                                    resultados de análise.
                                </p>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    A carga preserva as solicitações existentes
                                    e cria apenas os exemplos que ainda faltam
                                    na sua conta.
                                </p>
                            </div>
                        </div>

                        <Dialog
                            open={aberto}
                            onOpenChange={(valor) => {
                                if (!formulario.processing) setAberto(valor);
                            }}
                        >
                            <DialogTrigger asChild>
                                <Button
                                    type="button"
                                    disabled={formulario.processing}
                                >
                                    <Database />
                                    Gerar dados fictícios
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="[&>button]:cursor-pointer">
                                <DialogHeader>
                                    <DialogTitle>
                                        Gerar dados de demonstração?
                                    </DialogTitle>
                                    <DialogDescription>
                                        Serão criadas até 150 solicitações
                                        fictícias para a sua conta. Após a
                                        conclusão, você será direcionado à
                                        listagem.
                                    </DialogDescription>
                                </DialogHeader>
                                <InputError
                                    message={formulario.errors.confirmacao}
                                />
                                {formulario.processing && (
                                    <p
                                        role="status"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Gerando solicitações. Aguarde alguns
                                        instantes.
                                    </p>
                                )}
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            variant="outline"
                                            type="button"
                                            disabled={formulario.processing}
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="button"
                                        onClick={confirmarGeracao}
                                        disabled={formulario.processing}
                                    >
                                        {formulario.processing && (
                                            <LoaderCircle className="animate-spin" />
                                        )}
                                        {formulario.processing
                                            ? 'Gerando...'
                                            : 'Confirmar geração'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
