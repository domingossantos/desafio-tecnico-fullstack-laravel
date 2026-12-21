import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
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
import { reprocessarEmLote } from '@/routes/solicitacoes';
import type { SolicitacaoResumo } from '@/types';

type Props = {
    solicitacoes: SolicitacaoResumo[];
    desabilitado: boolean;
    aoConcluir: () => void;
};

export default function BotaoReprocessarSolicitacoes({
    solicitacoes,
    desabilitado,
    aoConcluir,
}: Props) {
    const [aberto, setAberto] = useState(false);
    const [enviando, setEnviando] = useState(false);
    const quantidade = solicitacoes.length;

    function confirmarReprocessamento() {
        if (enviando || quantidade === 0) return;

        setEnviando(true);
        router.post(
            reprocessarEmLote.url(),
            {
                solicitacoes: solicitacoes.map((solicitacao) => ({
                    protocolo: solicitacao.protocolo,
                    ciclo_processamento: solicitacao.ciclo_processamento,
                })),
            },
            {
                preserveScroll: true,
                preserveState: 'errors',
                onSuccess: () => {
                    setAberto(false);
                    aoConcluir();
                },
                onError: () => setAberto(false),
                onFinish: () => setEnviando(false),
            },
        );
    }

    return (
        <Dialog
            open={aberto}
            onOpenChange={(abertura) => {
                if (!enviando) setAberto(abertura);
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    disabled={desabilitado || enviando || quantidade === 0}
                >
                    <RotateCcw />
                    Reprocessar selecionadas ({quantidade})
                </Button>
            </DialogTrigger>
            <DialogContent className="[&>button]:cursor-pointer">
                <DialogHeader>
                    <DialogTitle>
                        Reprocessar {quantidade}{' '}
                        {quantidade === 1 ? 'solicitação' : 'solicitações'}?
                    </DialogTitle>
                    <DialogDescription>
                        Cada solicitação selecionada iniciará um novo ciclo de
                        análise, preservando os dados enviados e o histórico das
                        tentativas. Todas devem continuar em situação de falha
                        para que o envio seja concluído.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={enviando}
                        >
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        onClick={confirmarReprocessamento}
                        disabled={enviando || quantidade === 0}
                    >
                        {enviando ? 'Enviando...' : 'Confirmar reprocessamento'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
