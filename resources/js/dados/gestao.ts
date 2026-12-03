/* =========================================================
   GESTÃO ESTRATÉGICA — visão 360° por mês
   Junta Financeiro, Empresas, Comercial, Marketing e operação.
   ========================================================= */

import { obter } from "../comum/api.ts";

export interface PeriodoGestao {
    id: string;
    rotulo: string;
}

export interface PontoSerie {
    periodo: string;
    valor: number;
}

/** Valor do mês, do mês anterior e os últimos 12 meses até o escolhido. */
export interface Indicador {
    atual: number;
    anterior: number;
    serie: PontoSerie[];
}

export interface ResumoGestao {
    periodo: string;
    rotulo: string;
    financeiro: {
        receita: Indicador;
    };
    clientes: {
        ativos: number;
        emAbertura: number;
        emDesligamento: number;
        novos: Indicador;
    };
    comercial: {
        leads: Indicador;
        vendas: Indicador;
        reunioes: Indicador;
        /** Nulo quando o mês não tem leads. */
        conversao: number | null;
    };
    marketing: {
        views: Indicador;
        seguidores: Partial<Record<"youtube" | "instagram", number>>;
    };
    operacao: {
        reunioes: Indicador;
        relatoriosEntregues: Indicador;
        relatoriosAtrasados: number;
        projetos: Record<string, number>;
    };
}

export function carregarPeriodosGestao(): Promise<PeriodoGestao[]> {
    return obter<PeriodoGestao[]>("/gestao/periodos");
}

export function carregarGestao(periodo: string): Promise<ResumoGestao> {
    return obter<ResumoGestao>(`/gestao/${encodeURIComponent(periodo || "atual")}`);
}
