import { Head } from '@inertiajs/react';
import { ErrorPage } from '@/components/error-page';
import type { ErrorAction, ErrorPageCode } from '@/components/error-page';

type ErrorContent = {
    title: string;
    description: string;
    primaryAction: ErrorAction;
    secondaryAction?: ErrorAction;
};

const supportedCodes: ErrorPageCode[] = [403, 404, 419, 500, 503];

const contents: Record<ErrorPageCode, ErrorContent> = {
    403: {
        title: 'Acesso negado',
        description:
            'Você não tem permissão para acessar este recurso. Confira se está conectado à conta correta.',
        primaryAction: { label: 'Voltar ao início', href: '/' },
    },
    404: {
        title: 'Página não encontrada',
        description:
            'O endereço que você tentou acessar não existe ou foi movido.',
        primaryAction: { label: 'Voltar ao início', href: '/' },
    },
    419: {
        title: 'Sessão expirada',
        description:
            'Sua sessão expirou. Recarregue a página e tente novamente.',
        primaryAction: {
            label: 'Recarregar página',
            onClick: () => window.location.reload(),
        },
        secondaryAction: { label: 'Voltar ao início', href: '/' },
    },
    500: {
        title: 'Algo deu errado',
        description:
            'Ocorreu um erro inesperado no servidor. Tente novamente em instantes.',
        primaryAction: {
            label: 'Tentar novamente',
            onClick: () => window.location.reload(),
        },
        secondaryAction: { label: 'Voltar ao início', href: '/' },
    },
    503: {
        title: 'Serviço indisponível',
        description:
            'O sistema está temporariamente indisponível. Tente novamente em alguns instantes.',
        primaryAction: {
            label: 'Tentar novamente',
            onClick: () => window.location.reload(),
        },
        secondaryAction: { label: 'Voltar ao início', href: '/' },
    },
};

function normalizeStatus(status: number): ErrorPageCode {
    return supportedCodes.includes(status as ErrorPageCode)
        ? (status as ErrorPageCode)
        : 500;
}

export default function Error({ status }: { status: number }) {
    const code = normalizeStatus(status);
    const content = contents[code];

    return (
        <>
            <Head title={content.title} />
            <ErrorPage
                code={code}
                title={content.title}
                description={content.description}
                primaryAction={content.primaryAction}
                secondaryAction={content.secondaryAction}
            />
        </>
    );
}
