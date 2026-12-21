import { useForm } from '@inertiajs/react';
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
import { reprocessar } from '@/routes/solicitacoes';

type Props = {
    protocolo: string;
    cicloProcessamento: number;
    retornarAosDetalhes?: boolean;
};

export default function BotaoReprocessarSolicitacao({
    protocolo,
    cicloProcessamento,
    retornarAosDetalhes = false,
}: Props) {
    const [aberto, setAberto] = useState(false);
    const formulario = useForm({
        ciclo_processamento: cicloProcessamento,
        retornar_aos_detalhes: retornarAosDetalhes,
    });

    function alterarAbertura(abertura: boolean) {
        if (formulario.processing) return;

        if (abertura) {
            formulario.setData('ciclo_processamento', cicloProcessamento);
            formulario.clearErrors();
        }

        setAberto(abertura);
    }

    function confirmarReprocessamento() {
        formulario.post(reprocessar.url(protocolo), {
            preserveScroll: true,
            preserveState: 'errors',
            onSuccess: () => setAberto(false),
            onError: () => setAberto(false),
        });
    }

    return (
        <Dialog open={aberto} onOpenChange={alterarAbertura}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant={retornarAosDetalhes ? 'default' : 'ghost'}
                    size={retornarAosDetalhes ? 'default' : 'sm'}
                >
                    <RotateCcw />
                    Reprocessar
                </Button>
            </DialogTrigger>
            <DialogContent className="[&>button]:cursor-pointer">
                <DialogHeader>
                    <DialogTitle>Reprocessar solicitação?</DialogTitle>
                    <DialogDescription>
                        Será iniciado um novo ciclo de análise, com até três
                        tentativas automáticas. Os dados enviados e o histórico
                        das tentativas serão preservados.
                    </DialogDescription>
                </DialogHeader>
                <div className="rounded-md border bg-muted/30 p-3 text-left">
                    <p className="text-sm text-muted-foreground">Protocolo</p>
                    <p className="font-mono text-xs break-all">{protocolo}</p>
                </div>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={formulario.processing}
                        >
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        onClick={confirmarReprocessamento}
                        disabled={formulario.processing}
                    >
                        {formulario.processing
                            ? 'Enviando...'
                            : 'Confirmar reprocessamento'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
