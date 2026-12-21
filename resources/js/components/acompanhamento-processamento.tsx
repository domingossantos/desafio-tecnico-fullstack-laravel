import { router, usePoll } from '@inertiajs/react';
import { CircleAlert, RefreshCw } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';

const cabecalhoConsulta = 'X-Acompanhamento-Processamento';
const intervaloConsulta = 5000;

type ErroDeConsulta = Error & {
    config?: { headers?: { get?: (nome: string) => unknown } };
};

export default function AcompanhamentoProcessamento({
    propriedades,
}: {
    propriedades: string[];
}) {
    const [indisponivel, setIndisponivel] = useState(false);
    const cancelarConsulta = useRef<(() => void) | null>(null);

    const { start, stop } = usePoll(
        intervaloConsulta,
        () => ({
            only: propriedades,
            headers: { [cabecalhoConsulta]: '1' },
            onCancelToken: (token) => {
                cancelarConsulta.current = token.cancel;
            },
            onFinish: () => {
                cancelarConsulta.current = null;
            },
            onSuccess: () => setIndisponivel(false),
            onError: () => setIndisponivel(false),
        }),
        { autoStart: false, mode: 'rest' },
    );

    const iniciar = useEffectEvent(() => start());
    const interromper = useEffectEvent(() => {
        stop();
        cancelarConsulta.current?.();
    });

    useEffect(() => {
        const removerInicio = router.on('start', ({ detail: { visit } }) => {
            if (!visit.async && !visit.prefetch) interromper();
        });
        const removerFim = router.on('finish', ({ detail: { visit } }) => {
            if (!visit.async && !visit.prefetch) iniciar();
        });
        const removerRespostaInvalida = router.on(
            'invalid',
            ({ detail: { response } }) => {
                const consultaAutomatica =
                    response.config.headers.get(cabecalhoConsulta) === '1';
                const indisponibilidade =
                    response.status >= 500 ||
                    response.status === 429 ||
                    response.status === 408;

                if (consultaAutomatica && indisponibilidade) {
                    setIndisponivel(true);
                    return false;
                }
            },
        );
        const removerExcecao = router.on(
            'exception',
            ({ detail: { exception } }) => {
                const erro = exception as ErroDeConsulta;

                if (erro.config?.headers?.get?.(cabecalhoConsulta) === '1') {
                    setIndisponivel(true);
                    return false;
                }
            },
        );

        iniciar();

        return () => {
            removerInicio();
            removerFim();
            removerRespostaInvalida();
            removerExcecao();
            interromper();
        };
    }, []);

    return indisponivel ? (
        <p
            role="status"
            className="flex items-center gap-2 text-sm text-destructive"
        >
            <CircleAlert aria-hidden="true" className="size-4 shrink-0" />
            Atualização temporariamente indisponível. Tentando novamente.
        </p>
    ) : (
        <p
            role="status"
            className="flex items-center gap-2 text-sm text-muted-foreground"
        >
            <RefreshCw aria-hidden="true" className="size-4 shrink-0" />
            Atualização automática a cada cinco segundos.
        </p>
    );
}
