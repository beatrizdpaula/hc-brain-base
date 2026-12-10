/* =========================================================
   TELA EMPRESAS & CLIENTES
   Lista o banco central. Cada empresa abre em uma página própria
   (/clientes/{id}), mantendo busca e modo de exibição salvos para
   quando você voltar. A carteira é só consulta: criação e edição
   vêm da automação.

   A carteira tem mais de mil empresas, então só a visão ativa é
   montada, e em lotes: o próximo lote entra quando o fim da lista
   chega perto da tela. A busca continua valendo sobre todas.
   ========================================================= */

import { carregarEmpresas, type Empresa } from "../dados/empresas.ts";
import { combinaPreparado, termoDeBusca, textoDeBusca } from "../comum/busca.ts";
import { alvoMaisProximo, campo, dado, porId, selecao, todos } from "../comum/dom.ts";
import {
    atualizarSecao,
    observarEstado,
    obterSecao,
    type FiltroHistoricoConhecimento,
    type OrdemEmpresas,
    type VisualizacaoLista,
} from "../comum/estado.ts";
import { documento, escapar, iniciais, numero } from "../comum/formato.ts";
import { desenharIcones, icone } from "../comum/icones.ts";
import { caminhoDaPagina } from "../comum/paginas.ts";
import { iniciarPagina } from "../comum/shell.ts";

iniciarPagina("clientes");

const lista = porId("empresasList");
const grid = porId("empresasGrid");
const tabelaWrap = porId("empresasTabelaWrap");
const mais = porId("empresasMais");
const busca = campo("empresaSearch");
const statusFiltro = selecao("empresaStatusFilter");
const regimeFiltro = selecao("empresaRegimeFilter");
const historicoFiltro = selecao("empresaHistoricoFilter");

/** Quantas empresas entram na tela de cada vez. */
const LOTE = 60;

const ORDENS: readonly OrdemEmpresas[] = ["nome-asc", "nome-desc", "codigo-asc", "codigo-desc"];

const empresas = (await carregarEmpresas()).map((empresa) => ({
    empresa,
    texto: textoDeBusca(
        `${empresa.codigo ?? ""} ${empresa.nome} ${empresa.setor} ${empresa.documento ?? ""} ${empresa.socio.nome} ${empresa.status} ${empresa.regime ?? ""}`,
    ),
}));

preencherStatus();

let filtradas: Empresa[] = [];
let exibidas = 0;
let chaveFiltro: string | null = null;

function preencherStatus(): void {
    const atuais = new Set(empresas.map(({ empresa }) => empresa.status).filter(Boolean));
    for (const status of [...atuais].sort((a, b) => a.localeCompare(b, "pt-BR"))) {
        const opcao = document.createElement("option");
        opcao.value = status;
        opcao.textContent = status;
        statusFiltro.append(opcao);
    }
}

function chaveDosFiltros(): string {
    const estado = obterSecao("empresas");
    return [estado.busca, estado.status, estado.regime, estado.historico, estado.ordem].join("\0");
}

function regimeDa(empresa: Empresa): string {
    return empresa.regime?.trim() || "Sem regime";
}

function codigoDa(empresa: Empresa): string {
    return empresa.codigo?.trim() || "—";
}

function classeDoRegime(regime: string): string {
    return (
        {
            "Lucro Presumido": "regime-presumido",
            MEI: "regime-mei",
            "Simples Nacional": "regime-simples",
            "Pessoa Física": "regime-pf",
            "Sem regime": "regime-vazio",
        }[regime] ?? "regime-vazio"
    );
}

function empresasFiltradas(): Empresa[] {
    const estado = obterSecao("empresas");
    const palavras = termoDeBusca(estado.busca);

    const listaFiltrada = empresas
        .filter(({ empresa, texto }) => {
            if (!combinaPreparado(texto, palavras)) {
                return false;
            }

            if (estado.status !== "Todos" && empresa.status !== estado.status) {
                return false;
            }

            if (estado.regime !== "Todos" && regimeDa(empresa) !== estado.regime) {
                return false;
            }

            const totalPdfs = empresa.totalHistoricosConhecimento ?? 0;
            if (estado.historico === "Com PDF" && totalPdfs < 1) {
                return false;
            }
            if (estado.historico === "Sem PDF" && totalPdfs > 0) {
                return false;
            }

            return true;
        })
        .map(({ empresa }) => empresa);

    return ordenar(listaFiltrada, estado.ordem);
}

function ordenar(listaEmpresas: Empresa[], ordem: OrdemEmpresas): Empresa[] {
    const fator = ordem.endsWith("-desc") ? -1 : 1;
    const porCodigo = ordem.startsWith("codigo");

    return [...listaEmpresas].sort((a, b) => {
        if (porCodigo) {
            const codigoA = a.codigo?.trim() ?? "";
            const codigoB = b.codigo?.trim() ?? "";
            if (codigoA === "" && codigoB !== "") return 1;
            if (codigoB === "" && codigoA !== "") return -1;
            const numerico = Number(codigoA) - Number(codigoB);
            if (!Number.isNaN(numerico) && codigoA !== "" && codigoB !== "") {
                return numerico * fator;
            }
            return codigoA.localeCompare(codigoB, "pt-BR", { numeric: true }) * fator;
        }

        return a.nome.localeCompare(b.nome, "pt-BR") * fator;
    });
}

function renderEmpresaCard(empresa: Empresa): string {
    return `
    <a class="empresa-card" href="${caminhoDaPagina("cliente", { id: empresa.id })}">
      <div class="empresa-card-top">
        <span class="empresa-avatar">${iniciais(empresa.nome)}</span>
        <span class="tag ${empresa.statusTag}">${escapar(empresa.status)}</span>
      </div>

      <h3>${escapar(empresa.nome)}</h3>
      <span class="empresa-setor">${escapar(empresa.setor)}</span>
      <span class="empresa-doc">Código ${escapar(codigoDa(empresa))} • ${escapar(empresa.documentoTipo ?? "CNPJ")} ${escapar(cnpjDa(empresa))}</span>

      <div class="empresa-socio-line">
        <strong>${escapar(empresa.socio.nome)}</strong>
        ${escapar(empresa.socio.cargo)} • sócio responsável
      </div>

      <dl class="empresa-stats-row">
        <div><dt>Reuniões</dt><dd>${empresa.totalReunioes}</dd></div>
        <div><dt>Fontes</dt><dd>${empresa.totalFontes}</dd></div>
        <div><dt>PDFs</dt><dd>${empresa.totalHistoricosConhecimento ?? 0}</dd></div>
      </dl>
    </a>
  `;
}

function cnpjDa(empresa: Empresa): string {
    return empresa.documento ? documento(empresa.documento) : "—";
}

function renderEmpresaLinha(empresa: Empresa): string {
    const regime = regimeDa(empresa);

    return `
    <tr class="empresas-linha" data-href="${caminhoDaPagina("cliente", { id: empresa.id })}">
      <td><span class="tag ${empresa.statusTag}">${escapar(empresa.status)}</span></td>
      <td class="empresas-codigo">${escapar(codigoDa(empresa))}</td>
      <td>
        <a class="empresas-nome" href="${caminhoDaPagina("cliente", { id: empresa.id })}">${escapar(empresa.nome)}</a>
      </td>
      <td>
        <span class="empresas-doc-tipo">${escapar(empresa.documentoTipo ?? "CNPJ")}</span>
        <strong class="empresas-doc-valor">${escapar(cnpjDa(empresa))}</strong>
      </td>
      <td><span class="empresas-regime ${classeDoRegime(regime)}">${escapar(regime)}</span></td>
      <td class="empresas-col-acoes">
        <a class="empresas-acao" href="${caminhoDaPagina("cliente", { id: empresa.id })}" aria-label="Abrir ${escapar(empresa.nome)}">
          ${icone("ellipsis-vertical")}
        </a>
      </td>
    </tr>
  `;
}

function visaoAtiva(): { alvo: HTMLElement; render: (empresa: Empresa) => string } {
    return obterSecao("empresas").visualizacao === "cards"
        ? { alvo: grid, render: renderEmpresaCard }
        : { alvo: lista, render: renderEmpresaLinha };
}

function renderContador(): void {
    const restantes = filtradas.length - exibidas;

    mais.hidden = filtradas.length === 0;
    mais.innerHTML = `
    <span>Mostrando ${numero(exibidas)} de ${numero(filtradas.length)} empresas</span>
    ${restantes > 0 ? `<button class="secondary" type="button" data-mostrar-mais>Mostrar mais ${numero(Math.min(restantes, LOTE))}</button>` : ""}
  `;
}

function atualizarSetasDeOrdem(): void {
    const ordem = obterSecao("empresas").ordem;

    todos("[data-ordem-base]").forEach((botao) => {
        const base = dado(botao, "ordemBase");
        const ativa = ordem.startsWith(base);
        botao.classList.toggle("ativa", ativa);
        botao.dataset.ordem = ativa ? ordem : `${base}-asc`;
        const seta = botao.querySelector(".empresas-ordena-seta");
        if (seta) {
            seta.textContent = ativa ? (ordem.endsWith("-desc") ? "↓" : "↑") : "";
        }
    });
}

/** Acrescenta o próximo lote ao fim da visão ativa, sem redesenhar o que já está na tela. */
function mostrarMais(): void {
    if (exibidas >= filtradas.length) {
        return;
    }

    const { alvo, render } = visaoAtiva();
    const lote = filtradas.slice(exibidas, exibidas + LOTE);

    alvo.insertAdjacentHTML("beforeend", lote.map(render).join(""));
    exibidas += lote.length;

    renderContador();
    desenharIcones(alvo);
}

function renderEmpresas(): void {
    const estado = obterSecao("empresas");
    const { alvo } = visaoAtiva();
    const vazio =
        estado.visualizacao === "cards"
            ? `<div class="empty-state">Nenhuma empresa encontrada.</div>`
            : `<tr><td colspan="6"><div class="empty-state">Nenhuma empresa encontrada.</div></td></tr>`;

    const chave = chaveDosFiltros();
    if (chave !== chaveFiltro) {
        filtradas = empresasFiltradas();
        chaveFiltro = chave;
    }

    grid.innerHTML = "";
    lista.innerHTML = "";
    exibidas = 0;

    if (filtradas.length) {
        mostrarMais();
    } else {
        alvo.innerHTML = vazio;
        renderContador();
    }

    const emCards = estado.visualizacao === "cards";
    grid.classList.toggle("hidden-view", !emCards);
    tabelaWrap.classList.toggle("hidden-view", emCards);

    todos("[data-empresa-view]").forEach((botao) => {
        botao.classList.toggle("active", dado(botao, "empresaView") === estado.visualizacao);
    });

    if (busca.value !== estado.busca) busca.value = estado.busca;

    const statusExiste = [...statusFiltro.options].some((opcao) => opcao.value === estado.status);
    statusFiltro.value = statusExiste ? estado.status : "Todos";

    const regimeExiste = [...regimeFiltro.options].some((opcao) => opcao.value === estado.regime);
    regimeFiltro.value = regimeExiste ? estado.regime : "Todos";

    const historicoExiste = [...historicoFiltro.options].some(
        (opcao) => opcao.value === estado.historico,
    );
    historicoFiltro.value = historicoExiste ? estado.historico : "Todos";

    atualizarSetasDeOrdem();
}

busca.addEventListener("input", () => atualizarSecao("empresas", { busca: busca.value }));
statusFiltro.addEventListener("change", () =>
    atualizarSecao("empresas", { status: statusFiltro.value }),
);
regimeFiltro.addEventListener("change", () =>
    atualizarSecao("empresas", { regime: regimeFiltro.value }),
);
historicoFiltro.addEventListener("change", () =>
    atualizarSecao("empresas", {
        historico: historicoFiltro.value as FiltroHistoricoConhecimento,
    }),
);

porId("empresaLimparFiltros").addEventListener("click", () => {
    atualizarSecao("empresas", {
        busca: "",
        status: "Todos",
        regime: "Todos",
        historico: "Todos",
        ordem: "nome-asc",
    });
});

porId("empresasTabela").addEventListener("click", (evento) => {
    const ordena = alvoMaisProximo(evento, "[data-ordem-base]");
    if (ordena) {
        const base = dado(ordena, "ordemBase");
        const atual = obterSecao("empresas").ordem;
        const proxima: OrdemEmpresas =
            atual === `${base}-asc` ? (`${base}-desc` as OrdemEmpresas) : (`${base}-asc` as OrdemEmpresas);
        if (ORDENS.includes(proxima)) {
            atualizarSecao("empresas", { ordem: proxima });
        }
        return;
    }

    const linha = alvoMaisProximo(evento, "tr[data-href]");
    if (linha && !(evento.target instanceof HTMLAnchorElement)) {
        window.location.href = linha.dataset.href ?? "";
    }
});

mais.addEventListener("click", (evento) => {
    if (alvoMaisProximo(evento, "[data-mostrar-mais]")) {
        mostrarMais();
    }
});

new IntersectionObserver(
    (entradas) => {
        if (entradas.some((entrada) => entrada.isIntersecting)) {
            mostrarMais();
        }
    },
    { rootMargin: "400px" },
).observe(mais);

porId("empresaViewToggle").addEventListener("click", (evento) => {
    const botao = alvoMaisProximo(evento, "[data-empresa-view]");
    if (botao) {
        atualizarSecao("empresas", {
            visualizacao: dado(botao, "empresaView") as VisualizacaoLista,
        });
    }
});

observarEstado(["empresas"], renderEmpresas);
renderEmpresas();
