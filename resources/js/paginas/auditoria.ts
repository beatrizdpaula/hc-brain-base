/* =========================================================
   TELA AUDITORIA
   A lista vem paginada do servidor com os filtros aplicados;
   aqui só se monta a tabela e se guarda o filtro escolhido.
   ========================================================= */

import {
    carregarAuditoria,
    type AlteracaoDeCampo,
    type PaginaDeAuditoria,
    type RegistroDeAuditoria,
} from "../dados/auditoria.ts";
import type { CorTag } from "../dados/empresas.ts";
import { campo, dado, porId, selecao, todos } from "../comum/dom.ts";
import { atualizarSecao, observarEstado, obterSecao, type EstadoAuditoria } from "../comum/estado.ts";
import { escapar, numero, plural } from "../comum/formato.ts";
import { caminhoDaPagina, paginaPorId } from "../comum/paginas.ts";
import { iniciarPagina } from "../comum/shell.ts";

iniciarPagina("auditoria");

const busca = campo("auditoriaBusca");
const usuario = selecao("auditoriaUsuario");
const acao = selecao("auditoriaAcao");
const entidade = selecao("auditoriaEntidade");
const de = campo("auditoriaDe");
const ate = campo("auditoriaAte");
const corpo = porId("auditoriaCorpo");

const COR_DA_ACAO: Record<string, CorTag> = {
    Criou: "green",
    Alterou: "blue",
    Excluiu: "red",
    Visualizou: "gray",
    Entrou: "purple",
    Saiu: "gray",
    "Login recusado": "yellow",
};

const NOME_DO_CAMPO: Record<string, string> = {
    empresa_id: "Empresa",
    password: "Senha",
    name: "Nome",
    status_tag: "Cor da etiqueta",
    app_secret: "Segredo do app",
    refresh_token: "Token de acesso",
    conteudo: "Conteúdo",
};

/** O servidor grava em UTC; a equipe lê no horário de Brasília. */
const QUANDO = new Intl.DateTimeFormat("pt-BR", {
    timeZone: "America/Sao_Paulo",
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
});

function nomeDoCampo(chave: string): string {
    if (NOME_DO_CAMPO[chave]) return NOME_DO_CAMPO[chave];
    const texto = chave.replace(/_id$/, "").replace(/_/g, " ");
    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

function alvo(registro: RegistroDeAuditoria): string {
    const titulo = escapar(registro.titulo);

    if (registro.entidade === "Empresa" && registro.entidadeId && registro.acao !== "Excluiu") {
        return `<a href="${escapar(caminhoDaPagina("cliente", { id: registro.entidadeId }))}">${titulo}</a>`;
    }
    if (registro.entidade === "Tela" && registro.entidadeId && paginaPorId(registro.entidadeId)) {
        return `<a href="${escapar(caminhoDaPagina(registro.entidadeId))}">${titulo}</a>`;
    }
    return titulo;
}

function mudancas(alteracoes: Record<string, AlteracaoDeCampo>): string {
    const campos = Object.entries(alteracoes);
    if (!campos.length) return `<span class="auditoria-vazio">—</span>`;

    return `<ul class="auditoria-mudancas">${campos
        .map(
            ([chave, { de: antes, para: depois }]) => `
        <li>
          <strong>${escapar(nomeDoCampo(chave))}</strong>
          ${antes === null && depois === "(alterado)" ? `<span>alterado</span>` : `<span class="auditoria-de">${escapar(antes ?? "vazio")}</span><span aria-hidden="true">→</span><span class="auditoria-para">${escapar(depois ?? "vazio")}</span>`}
        </li>`,
        )
        .join("")}</ul>`;
}

function linha(registro: RegistroDeAuditoria): string {
    return `<tr>
      <td class="auditoria-quando">${escapar(QUANDO.format(new Date(registro.quando)))}</td>
      <td>${escapar(registro.usuario)}</td>
      <td><span class="tag ${COR_DA_ACAO[registro.acao] ?? "gray"}">${escapar(registro.acao)}</span></td>
      <td>
        <div class="auditoria-alvo">
          <small>${escapar(registro.entidade)}</small>
          <span>${alvo(registro)}</span>
        </div>
      </td>
      <td>${mudancas(registro.alteracoes)}</td>
      <td class="auditoria-ip">${escapar(registro.ip ?? "—")}</td>
    </tr>`;
}

function opcoes(select: HTMLSelectElement, todas: string, itens: { valor: string; rotulo: string }[], escolhido: string): void {
    select.innerHTML = [
        `<option value="">${escapar(todas)}</option>`,
        ...itens.map((item) => `<option value="${escapar(item.valor)}">${escapar(item.rotulo)}</option>`),
    ].join("");
    select.value = itens.some((item) => item.valor === escolhido) ? escolhido : "";
}

function paginacao(pagina: PaginaDeAuditoria): void {
    const { pagina: atual, ultimaPagina, total, porPagina } = pagina.meta;
    porId("auditoriaPaginacao").hidden = total === 0;

    const inicio = (atual - 1) * porPagina + 1;
    porId("auditoriaPaginacaoInfo").textContent = total
        ? `${numero(inicio)}–${numero(Math.min(total, atual * porPagina))} de ${numero(total)}`
        : "";

    const nav = porId("auditoriaPaginacaoNav");
    nav.innerHTML = `
      <button type="button" class="auditoria-pagina" data-pagina="${atual - 1}" ${atual <= 1 ? "disabled" : ""}>« Anterior</button>
      <span class="auditoria-pagina-atual">Página ${numero(atual)} de ${numero(ultimaPagina)}</span>
      <button type="button" class="auditoria-pagina" data-pagina="${atual + 1}" ${atual >= ultimaPagina ? "disabled" : ""}>Próxima »</button>`;

    todos("[data-pagina]", nav).forEach((botao) => {
        botao.addEventListener("click", () => {
            atualizarSecao("auditoria", { pagina: Number(dado(botao, "pagina")) });
        });
    });
}

function preencherControles(estado: EstadoAuditoria): void {
    if (document.activeElement !== busca) busca.value = estado.busca;
    de.value = estado.de;
    ate.value = estado.ate;
}

async function carregarEExibir(): Promise<void> {
    const estado = obterSecao("auditoria");
    preencherControles(estado);

    const pagina = await carregarAuditoria(estado);

    opcoes(usuario, "Todos", pagina.opcoes.usuarios.map((item) => ({ valor: String(item.id), rotulo: item.nome })), estado.usuario);
    opcoes(acao, "Todas", pagina.opcoes.acoes.map((item) => ({ valor: item, rotulo: item })), estado.acao);
    opcoes(entidade, "Todos", pagina.opcoes.entidades.map((item) => ({ valor: item, rotulo: item })), estado.entidade);

    porId("auditoriaCount").textContent = plural(pagina.meta.total, "registro", "registros");
    corpo.innerHTML = pagina.data.length
        ? pagina.data.map(linha).join("")
        : `<tr><td colspan="6"><div class="empty-state">Nenhum registro com os filtros atuais.</div></td></tr>`;

    paginacao(pagina);
}

let espera: number | undefined;
busca.addEventListener("input", () => {
    window.clearTimeout(espera);
    espera = window.setTimeout(() => atualizarSecao("auditoria", { busca: busca.value.trim(), pagina: 1 }), 300);
});

usuario.addEventListener("change", () => atualizarSecao("auditoria", { usuario: usuario.value, pagina: 1 }));
acao.addEventListener("change", () => atualizarSecao("auditoria", { acao: acao.value, pagina: 1 }));
entidade.addEventListener("change", () => atualizarSecao("auditoria", { entidade: entidade.value, pagina: 1 }));
de.addEventListener("change", () => atualizarSecao("auditoria", { de: de.value, pagina: 1 }));
ate.addEventListener("change", () => atualizarSecao("auditoria", { ate: ate.value, pagina: 1 }));

porId("limparAuditoria").addEventListener("click", () =>
    atualizarSecao("auditoria", { busca: "", usuario: "", acao: "", entidade: "", de: "", ate: "", pagina: 1 }),
);

observarEstado(["auditoria"], () => {
    void carregarEExibir();
});

await carregarEExibir();
