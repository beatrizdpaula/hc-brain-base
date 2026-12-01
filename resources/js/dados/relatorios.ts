/* =========================================================
   SOLICITAÇÕES DE RELATÓRIOS
   Quem pediu, o que precisa, para quando e onde ficou a entrega.
   ========================================================= */

import { atualizar, enviar, obterColecao, remover } from "../comum/api.ts";
import type { CorTag } from "./empresas.ts";

export type StatusDeRelatorio = "Pendente" | "Em produção" | "Entregue" | "Cancelada";

export type PrioridadeDeRelatorio = "Alta" | "Média" | "Baixa";

export interface SolicitacaoDeRelatorio {
    id: number;
    titulo: string;
    descricao: string;
    solicitante: string;
    area: string;
    responsavel: string | null;
    status: StatusDeRelatorio;
    prioridade: PrioridadeDeRelatorio;
    /** Em ISO (AAAA-MM-DD), que é o que o campo de data entende. */
    prazo: string;
    /** Só existe enquanto o pedido está aberto; negativo quando atrasou. */
    diasRestantes: number | null;
    entregueEm: string | null;
    linkEntrega: string | null;
    pedidoEm: string | null;
    empresaId: string | null;
    empresa: string | null;
}

export interface DadosDeRelatorio {
    titulo: string;
    descricao: string;
    solicitante: string;
    area: string;
    responsavel: string | null;
    status: string;
    prioridade: string;
    prazo: string;
    linkEntrega: string | null;
    empresaId: string | null;
}

export const STATUS_DE_RELATORIO: StatusDeRelatorio[] = [
    "Pendente",
    "Em produção",
    "Entregue",
    "Cancelada",
];

export const PRIORIDADES_DE_RELATORIO: PrioridadeDeRelatorio[] = ["Alta", "Média", "Baixa"];

export const tagDoStatusDeRelatorio: Record<StatusDeRelatorio, CorTag> = {
    Pendente: "yellow",
    "Em produção": "blue",
    Entregue: "green",
    Cancelada: "gray",
};

export function carregarRelatorios(): Promise<SolicitacaoDeRelatorio[]> {
    return obterColecao<SolicitacaoDeRelatorio>("/relatorios");
}

export async function cadastrarRelatorio(
    dados: DadosDeRelatorio,
): Promise<SolicitacaoDeRelatorio> {
    const resposta = await enviar<{ data: SolicitacaoDeRelatorio }>("/relatorios", dados);
    return resposta.data;
}

export async function salvarRelatorio(
    id: number,
    dados: DadosDeRelatorio,
): Promise<SolicitacaoDeRelatorio> {
    const resposta = await atualizar<{ data: SolicitacaoDeRelatorio }>(
        `/relatorios/${id}`,
        dados,
    );
    return resposta.data;
}

export function excluirRelatorio(id: number): Promise<void> {
    return remover(`/relatorios/${id}`);
}
