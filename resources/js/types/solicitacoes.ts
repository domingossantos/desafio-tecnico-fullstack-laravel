export type SituacaoSolicitacao =
    | 'rascunho'
    | 'aguardando_processamento'
    | 'processando'
    | 'processada'
    | 'falha';

export type SolicitacaoResumo = {
    id: number;
    protocolo: string;
    nome_solicitante: string | null;
    created_at: string;
    total_solicitado_centavos: number;
    total_aprovado_centavos: number | null;
    situacao: SituacaoSolicitacao;
    ciclo_processamento: number;
    concluida_em: string | null;
    url?: string | null;
};

export type IdentificacaoSolicitante = {
    nome_solicitante: string | null;
    cpf: string | null;
    email: string | null;
    departamento: string | null;
    justificativa: string | null;
};

export type DespesaEmEdicao = {
    chave: number;
    id: number | null;
    categoria_id: number | null;
    descricao: string;
    data_despesa: string;
    valor: string;
    numero_comprovante: string;
    observacoes: string;
};

export type CategoriaDespesa = {
    id: number;
    nome: string;
    em_uso: boolean;
};

export type DespesaPersistida = {
    id: number;
    categoria_id: number | null;
    categoria_nome: string | null;
    descricao: string | null;
    data_despesa: string | null;
    valor_centavos: number | null;
    numero_comprovante: string | null;
    observacoes: string | null;
};

export type DespesaAnalisada = DespesaPersistida & {
    resultado: 'aprovada' | 'reprovada' | null;
    motivos_reprovacao: { codigo: string; mensagem: string }[];
};

export type SolicitacaoDetalhada = {
    protocolo: string;
    ciclo_processamento: number;
    situacao: SituacaoSolicitacao;
    created_at: string;
    enviada_em: string | null;
    concluida_em: string | null;
    total_solicitado_centavos: number;
    total_aprovado_centavos: number | null;
    total_reprovado_centavos: number | null;
    quantidade_aprovada: number | null;
    quantidade_reprovada: number | null;
    identificacao: IdentificacaoSolicitante;
    despesas: DespesaAnalisada[];
};
