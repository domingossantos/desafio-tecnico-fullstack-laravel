import { format, parseISO } from 'date-fns';
import { CalendarDays } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useState } from 'react';
import type { Matcher } from 'react-day-picker';
import { ptBR } from 'react-day-picker/locale';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

type Props = Pick<
    ComponentProps<'button'>,
    'id' | 'aria-invalid' | 'aria-describedby' | 'disabled'
> & {
    valor: string;
    aoAlterar: (valor: string) => void;
    minimo?: string;
    maximo?: string;
};

export default function SeletorData({
    valor,
    aoAlterar,
    minimo,
    maximo,
    ...props
}: Props) {
    const [aberto, setAberto] = useState(false);
    const selecionada = valor ? parseISO(valor) : undefined;
    const dataMinima = minimo ? parseISO(minimo) : undefined;
    const dataMaxima = maximo ? parseISO(maximo) : undefined;
    const datasDesabilitadas: Matcher[] = [];

    if (dataMinima) datasDesabilitadas.push({ before: dataMinima });
    if (dataMaxima) datasDesabilitadas.push({ after: dataMaxima });

    function selecionarData(data: Date | undefined) {
        aoAlterar(data ? format(data, 'yyyy-MM-dd') : '');
        setAberto(false);
    }

    return (
        <Popover open={aberto} onOpenChange={setAberto}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    data-empty={!selecionada}
                    className="w-full justify-start text-left font-normal data-[empty=true]:text-muted-foreground"
                    {...props}
                >
                    <CalendarDays aria-hidden="true" />
                    {selecionada
                        ? format(selecionada, 'dd/MM/yyyy')
                        : 'Selecione a data'}
                </Button>
            </PopoverTrigger>

            <PopoverContent align="start" className="w-auto p-0">
                <Calendar
                    mode="single"
                    locale={ptBR}
                    selected={selecionada}
                    onSelect={selecionarData}
                    defaultMonth={selecionada ?? dataMinima ?? dataMaxima}
                    disabled={datasDesabilitadas}
                    autoFocus
                />
                {selecionada && (
                    <div className="border-t p-2">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="w-full"
                            onClick={() => selecionarData(undefined)}
                        >
                            Limpar data
                        </Button>
                    </div>
                )}
            </PopoverContent>
        </Popover>
    );
}
