/* =========================================================
   TELA SOLICITAÇÕES DE RELATÓRIOS
   Os pedidos vêm da API ordenados pelo prazo. O atraso é lido de
   `diasRestantes`, calculado no servidor e só para pedidos abertos.
   ========================================================= */

import {
    cadastrarRelatorio,
    carregarRelatorios,
    excluirRelatorio,
    PRIORIDADES_DE_RELATORIO,
    salvarRelatorio,
    STATUS_DE_RELATORIO,
    tagDoStatusDeRelatorio,
    type DadosDeRelatorio,
    type SolicitacaoDeRelatorio,
} from "../dados/relatorios.ts";
import { tagDaPrioridade } from "../dados/projetos.ts";
import { carregarEmpresas, type CorTag } from "../dados/empresas.ts";
import { combina, termoDeBusca } from "../comum/busca.ts";
import { campo, dado, porId, selecao, todos } from "../comum/dom.ts";
import { dataCurta, escapar, plural } from "../comum/formato.ts";
import { abrirFormulario } from "../comum/formulario.ts";
import { iniciarPagina } from "../comum/shell.ts";

iniciarPagina("relatorios");

const corpo = porId("relatoriosLista");
const busca = campo("relatorioSearch");
const statusFiltro = selecao("relatorioStatusFilter");
const responsavelFiltro = selecao("relatorioResponsavelFilter");

const ABERTAS = "Abertas";
const SEM_RESPONSAVEL = "__sem__";

let relatorios = await carregarRelatorios();
const empresas = await carregarEmpresas();

function estaAberta(relatorio: SolicitacaoDeRelatorio): boolean {
    return relatorio.status === "Pendente" || relatorio.status === "Em produção";
}

function estaAtrasada(relatorio: SolicitacaoDeRelatorio): boolean {
    return relatorio.diasRestantes !== null && relatorio.diasRestantes < 0;
}

// Os responsáveis do filtro saem dos próprios pedidos: alguém novo no time
// aparece aqui sem ninguém editar a lista.
function preencherResponsaveis(): void {
    const escolhido = responsavelFiltro.value;
    const nomes = [
        ...new Set(
            relatorios
                .map((relatorio) => relatorio.responsavel)
                .filter((nome): nome is string => Boolean(nome)),
        ),
    ].sort((a, b) => a.localeCompare(b, "pt-BR"));

    responsavelFiltro.innerHTML = [
        `<option value="Todos">Todos</option>`,
        `<option value="${SEM_RESPONSAVEL}">Sem responsável</option>`,
        ...nomes.map(
            (nome) => `<option value="${escapar(nome)}">${escapar(nome)}</option>`,
        ),
    ].join("");

    const continuaNaLista = escolhido === SEM_RESPONSAVEL || nomes.includes(escolhido);
    responsavelFiltro.value = continuaNaLista ? escolhido : "Todos";
}

/** Como o prazo é lido: atrasado, vence logo, tranquilo ou já resolvido. */
function prazo(relatorio: SolicitacaoDeRelatorio): { texto: string; cor: CorTag } {
    if (relatorio.status === "Entregue") {
        return {
            texto: relatorio.entregueEm ? `Entregue em ${dataCurta(relatorio.entregueEm)}` : "Entregue",
            cor: "green",
        };
    }
    if (relatorio.diasRestantes === null) {
        return { texto: "Cancelada", cor: "gray" };
    }
    if (relatorio.diasRestantes < 0) {
        const dias = Math.abs(relatorio.diasRestantes);
        return { texto: `${plural(dias, "dia", "dias")} em atraso`, cor: "red" };
    }
    if (relatorio.diasRestantes === 0) {
        return { texto: "Vence hoje", cor: "red" };
    }
    if (relatorio.diasRestantes <= 3) {
        return { texto: `Faltam ${plural(relatorio.diasRestantes, "dia", "dias")}`, cor: "yellow" };
    }
    return { texto: dataCurta(relatorio.prazo), cor: "gray" };
}

function dadosDoFormulario(valores: { texto(nome: string): string }): DadosDeRelatorio {
    return {
        titulo: valores.texto("titulo"),
        descricao: valores.texto("descricao"),
        solicitante: valores.texto("solicitante"),
        area: valores.texto("area"),
        responsavel: valores.texto("responsavel") || null,
        status: valores.texto("status"),
        prioridade: valores.texto("prioridade"),
        prazo: valores.texto("prazo"),
        linkEntrega: valores.texto("linkEntrega") || null,
        empresaId: valores.texto("empresaId") || null,
    };
}

async function abrirFormularioDe(relatorio?: SolicitacaoDeRelatorio): Promise<void> {
    const salvou = await abrirFormulario({
        titulo: relatorio ? "Editar solicitação" : "Nova solicitação de relatório",
        campos: [
            {
                nome: "titulo",
                rotulo: "Relatório",
                valor: relatorio?.titulo,
                obrigatorio: true,
                largo: true,
            },
            {
                nome: "descricao",
                rotulo: "O que precisa conter",
                tipo: "longo",
                valor: relatorio?.descricao,
                obrigatorio: true,
                largo: true,
                dica: "Período, indicadores e formato esperado.",
            },
            {
                nome: "solicitante",
                rotulo: "Quem pediu",
                valor: relatorio?.solicitante,
                obrigatorio: true,
            },
            {
                nome: "area",
                rotulo: "Área",
                valor: relatorio?.area,
                obrigatorio: true,
            },
            {
                nome: "responsavel",
                rotulo: "Responsável",
                valor: relatorio?.responsavel ?? undefined,
                dica: "Quem vai montar o relatório.",
            },
            {
                nome: "prazo",
                rotulo: "Prazo",
                tipo: "data",
                valor: relatorio?.prazo,
                obrigatorio: true,
            },
            {
                nome: "status",
                rotulo: "Status",
                tipo: "selecao",
                valor: relatorio?.status ?? "Pendente",
                opcoes: STATUS_DE_RELATORIO.map((status) => ({ valor: status, rotulo: status })),
            },
            {
                nome: "prioridade",
                rotulo: "Prioridade",
                tipo: "selecao",
                valor: relatorio?.prioridade ?? "Média",
                opcoes: PRIORIDADES_DE_RELATORIO.map((prioridade) => ({
                    valor: prioridade,
                    rotulo: prioridade,
                })),
            },
            {
                nome: "empresaId",
                rotulo: "Cliente",
                tipo: "selecao",
                valor: relatorio?.empresaId ?? "",
                opcoes: [
                    { valor: "", rotulo: "Uso interno" },
                    ...empresas.map((empresa) => ({ valor: empresa.id, rotulo: empresa.nome })),
                ],
            },
            {
                nome: "linkEntrega",
                rotulo: "Link da entrega",
                valor: relatorio?.linkEntrega ?? undefined,
                largo: true,
                dica: "Onde o relatório pronto está (Drive, BI, planilha).",
            },
        ],
        excluir: relatorio
            ? {
                  confirmacao: `Excluir a solicitação "${relatorio.titulo}"? Essa ação não pode ser desfeita.`,
                  aoExcluir: () => excluirRelatorio(relatorio.id),
              }
            : undefined,
        async aoSalvar(valores) {
            const dados = dadosDoFormulario(valores);
            await (relatorio ? salvarRelatorio(relatorio.id, dados) : cadastrarRelatorio(dados));
        },
    });

    if (salvou) await recarregar();
}

async function recarregar(): Promise<void> {
    relatorios = await carregarRelatorios();
    preencherResponsaveis();
    renderKpis();
    renderLista();
}

function relatoriosFiltrados(): SolicitacaoDeRelatorio[] {
    const palavras = termoDeBusca(busca.value);

    return relatorios.filter((relatorio) => {
        const texto = `${relatorio.titulo} ${relatorio.descricao} ${relatorio.solicitante} ${relatorio.area} ${relatorio.responsavel ?? ""} ${relatorio.empresa ?? ""}`;
        const status = statusFiltro.value;
        const responsavel = responsavelFiltro.value;

        return (
            combina(texto, palavras) &&
            (status === "Todos" ||
                (status === ABERTAS ? estaAberta(relatorio) : relatorio.status === status)) &&
            (responsavel === "Todos" ||
                (responsavel === SEM_RESPONSAVEL
                    ? !relatorio.responsavel
                    : relatorio.responsavel === responsavel))
        );
    });
}

function renderKpis(): void {
    const abertas = relatorios.filter(estaAberta).length;
    const emProducao = relatorios.filter((relatorio) => relatorio.status === "Em produção").length;
    const atrasadas = relatorios.filter(estaAtrasada).length;
    const entregues = relatorios.filter((relatorio) => relatorio.status === "Entregue").length;

    const cartoes = [
        ["Abertas", String(abertas), "aguardando entrega"],
        ["Em produção", String(emProducao), "sendo montadas agora"],
        ["Atrasadas", String(atrasadas), atrasadas ? "passaram do prazo" : "tudo em dia"],
        ["Entregues", String(entregues), "com histórico guardado"],
    ];

    porId("relatoriosKpis").innerHTML = cartoes
        .map(
            ([rotulo, valor, apoio]) => `
        <div class="relatorio-kpi">
          <span>${rotulo}</span>
          <strong>${valor}</strong>
          <small>${apoio}</small>
        </div>
      `,
        )
        .join("");
}

function renderLista(): void {
    const filtrados = relatoriosFiltrados();
    porId("relatoriosCount").textContent = plural(filtrados.length, "solicitação", "solicitações");

    corpo.innerHTML = filtrados.length
        ? filtrados
              .map((relatorio) => {
                  const limite = prazo(relatorio);
                  return `
            <tr class="relatorio-linha" data-relatorio-id="${relatorio.id}" tabindex="0">
              <td>
                <strong class="relatorio-titulo">${escapar(relatorio.titulo)}</strong>
                <span class="relatorio-detalhe">${escapar(relatorio.empresa ?? "Uso interno")}</span>
              </td>
              <td>
                ${escapar(relatorio.solicitante)}
                <span class="relatorio-detalhe">${escapar(relatorio.area)}</span>
              </td>
              <td>${relatorio.responsavel ? escapar(relatorio.responsavel) : `<span class="muted">Sem responsável</span>`}</td>
              <td><span class="tag ${limite.cor}">${escapar(limite.texto)}</span></td>
              <td><span class="tag ${tagDaPrioridade[relatorio.prioridade] ?? "gray"}">${escapar(relatorio.prioridade)}</span></td>
              <td><span class="tag ${tagDoStatusDeRelatorio[relatorio.status] ?? "gray"}">${escapar(relatorio.status)}</span></td>
            </tr>
          `;
              })
              .join("")
        : `<tr><td colspan="6"><div class="empty-state">Nenhuma solicitação encontrada com os filtros atuais.</div></td></tr>`;

    // Clicar na linha abre a edição: é ali que o status anda e o link da
    // entrega é colado quando o relatório fica pronto.
    todos("[data-relatorio-id]", corpo).forEach((linha) => {
        const abrir = (): void => {
            const relatorio = relatorios.find(
                (registro) => String(registro.id) === dado(linha, "relatorioId"),
            );
            if (relatorio) void abrirFormularioDe(relatorio);
        };
        linha.addEventListener("click", abrir);
        linha.addEventListener("keydown", (evento) => {
            if (evento.key === "Enter") abrir();
        });
    });
}

for (const controle of [busca, statusFiltro, responsavelFiltro]) {
    controle.addEventListener("input", renderLista);
}

porId("clearRelatorioFilters").addEventListener("click", () => {
    busca.value = "";
    statusFiltro.value = ABERTAS;
    responsavelFiltro.value = "Todos";
    renderLista();
});

porId("novoRelatorio").addEventListener("click", () => void abrirFormularioDe());

preencherResponsaveis();
renderKpis();
renderLista();
