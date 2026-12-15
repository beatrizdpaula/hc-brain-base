/* =========================================================
   AUDITORIA
   Trilha de quem viu ou alterou o quê, paginada no servidor:
   ela cresce a cada clique e não cabe inteira no navegador.
   ========================================================= */

import { obter } from "../comum/api.ts";

export interface AlteracaoDeCampo {
    de: string | null;
    para: string | null;
}

export interface RegistroDeAuditoria {
    id: number;
    /** ISO 8601 com fuso. */
    quando: string;
    usuarioId: number | null;
    usuario: string;
    acao: string;
    entidade: string;
    entidadeId: string | null;
    titulo: string;
    alteracoes: Record<string, AlteracaoDeCampo>;
    ip: string | null;
}

export interface PaginaDeAuditoria {
    data: RegistroDeAuditoria[];
    meta: { pagina: number; ultimaPagina: number; total: number; porPagina: number };
    opcoes: {
        acoes: string[];
        entidades: string[];
        usuarios: { id: number; nome: string }[];
    };
}

export interface FiltrosDeAuditoria {
    busca: string;
    usuario: string;
    acao: string;
    entidade: string;
    de: string;
    ate: string;
    pagina: number;
}

export function carregarAuditoria(filtros: FiltrosDeAuditoria): Promise<PaginaDeAuditoria> {
    const parametros = new URLSearchParams();

    for (const [chave, valor] of Object.entries(filtros)) {
        if (valor !== "" && valor !== null) parametros.set(chave, String(valor));
    }

    return obter<PaginaDeAuditoria>(`/auditoria?${parametros.toString()}`);
}
