import { Trash2 } from 'lucide-react';
import GestaoCategorias from '@/components/gestao-categorias';
import InputError from '@/components/input-error';
import SeletorData from '@/components/seletor-data';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    converterValorParaCentavos,
    formatarValorDecimal,
} from '@/lib/valores-monetarios';
import type { CategoriaDespesa, DespesaEmEdicao } from '@/types';

type Props = {
    despesa: DespesaEmEdicao;
    numero: number;
    categorias: CategoriaDespesa[];
    erros: Record<string, string>;
    processando: boolean;
    aoAlterar: (dados: Partial<Omit<DespesaEmEdicao, 'chave'>>) => void;
    aoExcluirCategoria: (categoriaId: number) => void;
    aoRemover: () => void;
};

export default function FormularioDespesa({
    despesa,
    numero,
    categorias,
    erros,
    processando,
    aoAlterar,
    aoExcluirCategoria,
    aoRemover,
}: Props) {
    const prefixo = `despesa-${despesa.chave}`;
    const valorCentavos = converterValorParaCentavos(despesa.valor);

    function erro(campo: string): string | undefined {
        return erros[`despesas.${numero - 1}.${campo}`];
    }

    const erroValor =
        erro('valor_centavos') ??
        (despesa.valor !== '' && valorCentavos === null
            ? 'Informe um valor positivo de até R$ 9.999.999.999,99, com até duas casas decimais.'
            : undefined);

    function atributosErro(campo: string, mensagem = erro(campo)) {
        return {
            'aria-invalid': !!mensagem,
            'aria-describedby': mensagem
                ? `${prefixo}-erro-${campo}`
                : undefined,
        };
    }

    return (
        <Card aria-labelledby={`${prefixo}-titulo`}>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 border-b pb-4">
                <CardTitle>
                    <h3 id={`${prefixo}-titulo`} className="text-base">
                        Despesa {numero}
                    </h3>
                </CardTitle>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                    aria-label={`Remover despesa ${numero}`}
                    onClick={aoRemover}
                    disabled={processando}
                >
                    <Trash2 />
                    Remover
                </Button>
            </CardHeader>
            <CardContent className="grid items-start gap-5 sm:grid-cols-2">
                <InputError
                    className="sm:col-span-2"
                    message={erro('id') || erros[`despesas.${numero - 1}`]}
                />
                <div className="grid min-w-0 gap-2 sm:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <Label htmlFor={`${prefixo}-categoria`}>
                            Categoria *
                        </Label>
                        <GestaoCategorias
                            categorias={categorias}
                            aoSelecionar={(categoriaId) =>
                                aoAlterar({ categoria_id: categoriaId })
                            }
                            aoExcluir={aoExcluirCategoria}
                            desabilitado={processando}
                        />
                    </div>
                    <Select
                        value={
                            categorias.some(
                                (categoria) =>
                                    categoria.id === despesa.categoria_id,
                            )
                                ? String(despesa.categoria_id)
                                : ''
                        }
                        onValueChange={(valor) =>
                            aoAlterar({ categoria_id: Number(valor) })
                        }
                        required
                        disabled={processando}
                    >
                        <SelectTrigger
                            id={`${prefixo}-categoria`}
                            className="w-full"
                            {...atributosErro('categoria_id')}
                        >
                            <SelectValue placeholder="Selecione a categoria" />
                        </SelectTrigger>
                        <SelectContent>
                            {categorias.map((categoria) => (
                                <SelectItem
                                    key={categoria.id}
                                    value={String(categoria.id)}
                                    className="cursor-pointer"
                                >
                                    {categoria.nome}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        id={`${prefixo}-erro-categoria_id`}
                        message={erro('categoria_id')}
                    />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor={`${prefixo}-descricao`}>Descrição *</Label>
                    <Input
                        id={`${prefixo}-descricao`}
                        value={despesa.descricao}
                        onChange={(evento) =>
                            aoAlterar({ descricao: evento.target.value })
                        }
                        placeholder="Ex.: Almoço durante reunião externa"
                        required
                        disabled={processando}
                        {...atributosErro('descricao')}
                    />
                    <InputError
                        id={`${prefixo}-erro-descricao`}
                        message={erro('descricao')}
                    />
                </div>
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor={`${prefixo}-data`}>Data da despesa *</Label>
                    <SeletorData
                        id={`${prefixo}-data`}
                        valor={despesa.data_despesa}
                        aoAlterar={(valor) =>
                            aoAlterar({ data_despesa: valor })
                        }
                        disabled={processando}
                        {...atributosErro('data_despesa')}
                    />
                    <InputError
                        id={`${prefixo}-erro-data_despesa`}
                        message={erro('data_despesa')}
                    />
                </div>
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor={`${prefixo}-valor`}>Valor (R$) *</Label>
                    <Input
                        id={`${prefixo}-valor`}
                        inputMode="decimal"
                        placeholder="0,00"
                        value={despesa.valor}
                        onChange={(evento) =>
                            aoAlterar({ valor: evento.target.value })
                        }
                        onBlur={() => {
                            if (valorCentavos !== null) {
                                const valorFormatado =
                                    formatarValorDecimal(valorCentavos);
                                if (valorFormatado !== despesa.valor)
                                    aoAlterar({ valor: valorFormatado });
                            }
                        }}
                        required
                        disabled={processando}
                        {...atributosErro('valor_centavos', erroValor)}
                    />
                    <InputError
                        id={`${prefixo}-erro-valor_centavos`}
                        message={erroValor}
                    />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor={`${prefixo}-comprovante`}>
                        Número do comprovante *
                    </Label>
                    <Input
                        id={`${prefixo}-comprovante`}
                        value={despesa.numero_comprovante}
                        onChange={(evento) =>
                            aoAlterar({
                                numero_comprovante: evento.target.value,
                            })
                        }
                        placeholder="Ex.: 000123"
                        maxLength={255}
                        required
                        disabled={processando}
                        {...atributosErro('numero_comprovante')}
                    />
                    <InputError
                        id={`${prefixo}-erro-numero_comprovante`}
                        message={erro('numero_comprovante')}
                    />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor={`${prefixo}-observacoes`}>
                        Observações (opcional)
                    </Label>
                    <textarea
                        id={`${prefixo}-observacoes`}
                        value={despesa.observacoes}
                        onChange={(evento) =>
                            aoAlterar({ observacoes: evento.target.value })
                        }
                        rows={3}
                        placeholder="Informações complementares sobre a despesa"
                        disabled={processando}
                        {...atributosErro('observacoes')}
                        className="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive md:text-sm"
                    />
                    <InputError
                        id={`${prefixo}-erro-observacoes`}
                        message={erro('observacoes')}
                    />
                </div>
            </CardContent>
        </Card>
    );
}
