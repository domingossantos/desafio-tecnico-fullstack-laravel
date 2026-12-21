import { router, useForm } from '@inertiajs/react';
import { PencilLine, Plus, Settings2, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { atualizar, cadastrar, excluir } from '@/routes/categorias';
import type { CategoriaDespesa } from '@/types';

type Props = {
    categorias: CategoriaDespesa[];
    aoSelecionar?: (categoriaId: number) => void;
    aoExcluir: (categoriaId: number) => void;
    desabilitado?: boolean;
};

export default function GestaoCategorias({
    categorias,
    aoSelecionar,
    aoExcluir,
    desabilitado = false,
}: Props) {
    const identificador = useId();
    const [aberto, setAberto] = useState(false);
    const [editando, setEditando] = useState<number | null>(null);
    const [confirmandoExclusao, setConfirmandoExclusao] = useState<
        number | null
    >(null);
    const [excluindo, setExcluindo] = useState(false);
    const [erroOperacao, setErroOperacao] = useState('');
    const [mensagem, setMensagem] = useState('');
    const form = useForm({ nome: '' });
    const processando = form.processing || excluindo;
    const edicaoBloqueada =
        editando !== null &&
        !categorias.some(
            (categoria) => categoria.id === editando && !categoria.em_uso,
        );

    function limparFormulario() {
        setEditando(null);
        form.reset();
        form.clearErrors();
        setErroOperacao('');
    }

    function alterarAbertura(valor: boolean) {
        if (processando) return;

        setAberto(valor);

        if (!valor) {
            limparFormulario();
            setConfirmandoExclusao(null);
            setMensagem('');
        }
    }

    function iniciarEdicao(categoria: CategoriaDespesa) {
        setConfirmandoExclusao(null);
        setMensagem('');
        setErroOperacao('');
        setEditando(categoria.id);
        form.clearErrors();
        form.setData('nome', categoria.nome);
    }

    function salvar(evento: FormEvent<HTMLFormElement>) {
        evento.preventDefault();

        if (processando || edicaoBloqueada) return;

        const nome = form.data.nome.trim();
        const criando = editando === null;

        setErroOperacao('');
        setMensagem('');
        form.submit(criando ? cadastrar() : atualizar(editando), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (pagina) => {
                if (criando) {
                    const catalogo = pagina.props.categorias as
                        CategoriaDespesa[] | undefined;
                    const novaCategoria = catalogo?.find(
                        (categoria) => categoria.nome === nome,
                    );

                    if (novaCategoria) aoSelecionar?.(novaCategoria.id);
                }

                limparFormulario();
                setMensagem(
                    criando ? 'Categoria criada.' : 'Categoria atualizada.',
                );
            },
            onError: (erros) => {
                setErroOperacao(erros.categoria ?? '');
            },
        });
    }

    function solicitarExclusao(categoria: CategoriaDespesa) {
        setConfirmandoExclusao(categoria.id);
        setMensagem('');
        setErroOperacao('');
    }

    function confirmarExclusao(categoria: CategoriaDespesa) {
        if (processando) return;

        setErroOperacao('');
        router.delete(excluir.url(categoria.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setExcluindo(true),
            onSuccess: () => {
                aoExcluir(categoria.id);

                if (editando === categoria.id) limparFormulario();

                setConfirmandoExclusao(null);
                setMensagem('Categoria excluída.');
            },
            onError: (erros) => {
                setErroOperacao(
                    erros.categoria ?? 'Não foi possível excluir a categoria.',
                );
                setConfirmandoExclusao(null);
            },
            onFinish: () => setExcluindo(false),
        });
    }

    const categoriaExistente =
        editando === null
            ? categorias.find(
                  (categoria) =>
                      categoria.nome.toLocaleLowerCase('pt-BR') ===
                      form.data.nome.trim().toLocaleLowerCase('pt-BR'),
              )
            : undefined;

    return (
        <Sheet open={aberto} onOpenChange={alterarAbertura}>
            <SheetTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={desabilitado}
                >
                    <Settings2 />
                    Gestão de Categorias
                </Button>
            </SheetTrigger>
            <SheetContent
                side="right"
                className="w-full gap-0 overflow-hidden sm:max-w-lg [&>button]:cursor-pointer"
            >
                <SheetHeader className="border-b p-5 pr-12">
                    <SheetTitle className="text-lg">
                        Gestão de Categorias
                    </SheetTitle>
                    <SheetDescription>
                        Gerencie o catálogo compartilhado. Categorias em uso
                        possuem edição e exclusão bloqueadas.
                    </SheetDescription>
                </SheetHeader>

                <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-5">
                    <form
                        noValidate
                        onSubmit={salvar}
                        className="grid gap-3 rounded-xl border bg-card p-4"
                        aria-busy={form.processing}
                    >
                        <h3 className="text-sm font-semibold">
                            {editando === null
                                ? 'Criar categoria'
                                : 'Editar categoria'}
                        </h3>
                        <div className="grid gap-2">
                            <Label htmlFor={`${identificador}-nome`}>
                                Nome da categoria
                            </Label>
                            <Input
                                id={`${identificador}-nome`}
                                name="nome"
                                value={form.data.nome}
                                onChange={(evento) => {
                                    form.setData('nome', evento.target.value);
                                    form.clearErrors('nome');
                                    setErroOperacao('');
                                    setMensagem('');
                                }}
                                maxLength={100}
                                required
                                disabled={processando || edicaoBloqueada}
                                placeholder="Ex.: Estacionamento"
                                aria-invalid={
                                    !!form.errors.nome || !!categoriaExistente
                                }
                                aria-describedby={
                                    form.errors.nome || categoriaExistente
                                        ? `${identificador}-erro`
                                        : undefined
                                }
                            />
                            <InputError
                                id={`${identificador}-erro`}
                                message={
                                    form.errors.nome ||
                                    (categoriaExistente
                                        ? 'Já existe uma categoria com esse nome.'
                                        : undefined)
                                }
                            />
                        </div>
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {editando !== null && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={limparFormulario}
                                    disabled={processando}
                                >
                                    Cancelar
                                </Button>
                            )}
                            {categoriaExistente && aoSelecionar ? (
                                <Button
                                    type="button"
                                    onClick={() => {
                                        aoSelecionar(categoriaExistente.id);
                                        limparFormulario();
                                        setMensagem('Categoria selecionada.');
                                    }}
                                    disabled={processando}
                                >
                                    Usar categoria existente
                                </Button>
                            ) : (
                                <Button
                                    type="submit"
                                    disabled={
                                        processando ||
                                        edicaoBloqueada ||
                                        !!categoriaExistente
                                    }
                                >
                                    {editando === null && <Plus />}
                                    {form.processing
                                        ? 'Salvando...'
                                        : editando === null
                                          ? 'Criar categoria'
                                          : 'Salvar edição'}
                                </Button>
                            )}
                        </div>
                    </form>

                    {erroOperacao && (
                        <InputError role="alert" message={erroOperacao} />
                    )}
                    {mensagem && (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {mensagem}
                        </p>
                    )}

                    <section
                        aria-labelledby={`${identificador}-lista`}
                        className="grid gap-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <h3
                                id={`${identificador}-lista`}
                                className="text-sm font-semibold"
                            >
                                Categorias cadastradas
                            </h3>
                            <span className="text-sm text-muted-foreground">
                                {categorias.length}
                            </span>
                        </div>
                        {categorias.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                Nenhuma categoria cadastrada.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {categorias.map((categoria) => (
                                    <li
                                        key={categoria.id}
                                        className="flex flex-col gap-2 p-3"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <div className="flex min-w-0 flex-col items-start gap-1">
                                                <span className="text-sm font-medium break-words">
                                                    {categoria.nome}
                                                </span>
                                                {categoria.em_uso && (
                                                    <Badge variant="secondary">
                                                        Em uso
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="flex shrink-0 gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar categoria ${categoria.nome}`}
                                                    title={
                                                        categoria.em_uso
                                                            ? 'Categoria em uso'
                                                            : 'Editar categoria'
                                                    }
                                                    disabled={
                                                        processando ||
                                                        categoria.em_uso
                                                    }
                                                    onClick={() =>
                                                        iniciarEdicao(categoria)
                                                    }
                                                >
                                                    <PencilLine />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                    aria-label={`Excluir categoria ${categoria.nome}`}
                                                    title={
                                                        categoria.em_uso
                                                            ? 'Categoria em uso'
                                                            : 'Excluir categoria'
                                                    }
                                                    disabled={
                                                        processando ||
                                                        categoria.em_uso
                                                    }
                                                    onClick={() =>
                                                        solicitarExclusao(
                                                            categoria,
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        </div>
                                        {confirmandoExclusao ===
                                            categoria.id && (
                                            <div className="flex flex-col gap-3 rounded-md border border-destructive/30 p-3">
                                                <p className="text-sm">
                                                    Excluir a categoria{' '}
                                                    {categoria.nome} do catálogo
                                                    compartilhado?
                                                </p>
                                                <div className="flex flex-wrap justify-end gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processando}
                                                        onClick={() =>
                                                            setConfirmandoExclusao(
                                                                null,
                                                            )
                                                        }
                                                    >
                                                        Cancelar
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={
                                                            processando ||
                                                            categoria.em_uso
                                                        }
                                                        onClick={() =>
                                                            confirmarExclusao(
                                                                categoria,
                                                            )
                                                        }
                                                    >
                                                        {excluindo
                                                            ? 'Excluindo...'
                                                            : 'Confirmar exclusão'}
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </SheetContent>
        </Sheet>
    );
}
