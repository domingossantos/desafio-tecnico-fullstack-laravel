import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Home } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

const messages: Record<number, { title: string; description: string }> = {
    403: {
        title: 'Acesso negado',
        description: 'Você não tem permissão para acessar esta página.',
    },
    404: {
        title: 'Página não encontrada',
        description:
            'O endereço pode estar errado ou a página não existe mais.',
    },
    419: {
        title: 'Sessão expirada',
        description:
            'A página ficou aberta por muito tempo. Recarregue e tente de novo.',
    },
    500: {
        title: 'Erro no servidor',
        description:
            'Algo deu errado do nosso lado. Tente novamente em instantes.',
    },
    503: {
        title: 'Sistema em manutenção',
        description: 'Voltamos em instantes.',
    },
};

/**
 * Página de erro no mesmo visual do sistema. Não usa o menu lateral porque
 * pode ser vista por quem não está logado (ex.: endereço inexistente).
 */
export default function ErrorPage({ status }: { status: number }) {
    const message = messages[status] ?? messages[500];

    return (
        <div className="flex min-h-svh flex-col items-center justify-center bg-background p-6">
            <Head title={message.title} />

            <div className="flex w-full max-w-md flex-col items-center text-center">
                <div className="flex size-12 items-center justify-center rounded-xl bg-linear-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-500/30">
                    <AppLogoIcon className="size-6" />
                </div>

                <p className="mt-8 bg-linear-to-br from-indigo-500 to-violet-600 bg-clip-text text-7xl font-bold tracking-tight text-transparent tabular-nums">
                    {status}
                </p>
                <h1 className="mt-3 text-2xl font-semibold tracking-tight">
                    {message.title}
                </h1>
                <p className="mt-2 text-muted-foreground">
                    {message.description}
                </p>

                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    <Button variant="outline" onClick={() => history.back()}>
                        <ArrowLeft />
                        Voltar
                    </Button>
                    <Button asChild>
                        <Link href={home()}>
                            <Home />
                            Ir para o início
                        </Link>
                    </Button>
                </div>
            </div>
        </div>
    );
}
