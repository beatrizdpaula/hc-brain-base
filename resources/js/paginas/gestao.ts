/* =========================================================
   TELA DE GESTÃO ESTRATÉGICA
   Um painel por mês com os números das outras telas, cada um
   comparado com o mês anterior e com a série de 12 meses.
   ========================================================= */

import {
    carregarGestao,
    carregarPeriodosGestao,
    type Indicador,
    type ResumoGestao,
} from "../dados/gestao.ts";
import { porId, selecao } from "../comum/dom.ts";
import { atualizarSecao, observarEstado, obterSecao } from "../comum/estado.ts";
import { escapar, moeda, moedaCurta, numero, percentual } from "../comum/formato.ts";
import { iniciarPagina } from "../comum/shell.ts";

iniciarPagina("gestao");

const filtroPeriodo = selecao("gestaoMonthFilter");

const periodos = await carregarPeriodosGestao();

filtroPeriodo.innerHTML = periodos
    .map(({ id, rotulo }) => `<option value="${id}">${escapar(rotulo)}</option>`)
    .join("");

const MESES_CURTOS = ["jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"];

function mesCurto(periodo: string): string {
    const [ano, mes] = periodo.split("-");
    return `${MESES_CURTOS[Number(mes) - 1]}/${ano.slice(2)}`;
}

function variacao(indicador: Indicador): string {
    if (!indicador.anterior) {
        return `<span class="gestao-delta neutral">sem base no mês anterior</span>`;
    }

    const percentualDeVariacao = ((indicador.atual - indicador.anterior) / indicador.anterior) * 100;
    const direcao = percentualDeVariacao > 0 ? "up" : percentualDeVariacao < 0 ? "down" : "neutral";
    const sinal = percentualDeVariacao > 0 ? "+" : "";

    return `<span class="gestao-delta ${direcao}">${sinal}${percentual(percentualDeVariacao)}</span><span>vs. mês anterior</span>`;
}

function serie(indicador: Indicador, formatar: (valor: number) => string): string {
    const maximo = Math.max(1, ...indicador.serie.map((ponto) => ponto.valor));

    return `<div class="gestao-spark" aria-hidden="true">${indicador.serie
        .map(
            (ponto, indice) =>
                `<span class="gestao-spark-bar${indice === indicador.serie.length - 1 ? " current" : ""}" style="height:${Math.max(4, (ponto.valor / maximo) * 100)}%" title="${escapar(`${mesCurto(ponto.periodo)}: ${formatar(ponto.valor)}`)}"></span>`,
        )
        .join("")}</div>`;
}

function cartao(rotulo: string, indicador: Indicador, formatar: (valor: number) => string): string {
    return `<div class="gestao-kpi">
      <span class="gestao-kpi-label">${escapar(rotulo)}</span>
      <strong class="gestao-kpi-value">${formatar(indicador.atual)}</strong>
      <div class="gestao-kpi-foot">${variacao(indicador)}</div>
      ${serie(indicador, formatar)}
    </div>`;
}

function linha(rotulo: string, valor: string, detalhe = ""): string {
    return `<div class="gestao-stat"><span>${escapar(rotulo)}</span><strong>${valor}</strong>${detalhe ? `<small>${escapar(detalhe)}</small>` : ""}</div>`;
}

function renderGestao(dados: ResumoGestao): void {
    const { financeiro, clientes, comercial, marketing, operacao } = dados;

    porId("gestaoKpis").innerHTML = [
        cartao("Receita recebida", financeiro.receita, moedaCurta),
        cartao("Novos clientes", clientes.novos, numero),
        cartao("Vendas fechadas", comercial.vendas, numero),
        cartao("Leads", comercial.leads, numero),
        cartao("Views nas redes", marketing.views, numero),
        cartao("Reuniões realizadas", operacao.reunioes, numero),
    ].join("");

    porId("gestaoClientes").innerHTML = [
        linha("Clientes ativos", numero(clientes.ativos)),
        linha("Em abertura", numero(clientes.emAbertura)),
        linha("Em desligamento", numero(clientes.emDesligamento)),
        linha("Novos no mês", numero(clientes.novos.atual), "pela data de início do contrato"),
    ].join("");

    porId("gestaoComercial").innerHTML = [
        linha("Leads", numero(comercial.leads.atual)),
        linha("Reuniões", numero(comercial.reunioes.atual)),
        linha("Vendas fechadas", numero(comercial.vendas.atual)),
        linha("Conversão", comercial.conversao === null ? "—" : percentual(comercial.conversao), "vendas sobre leads"),
    ].join("");

    porId("gestaoMarketing").innerHTML = [
        linha("Views no mês", numero(marketing.views.atual), "YouTube + Instagram"),
        linha("Inscritos no YouTube", marketing.seguidores.youtube ? numero(marketing.seguidores.youtube) : "—"),
        linha("Seguidores no Instagram", marketing.seguidores.instagram ? numero(marketing.seguidores.instagram) : "—"),
    ].join("");

    const projetos = Object.entries(operacao.projetos);
    const maiorStatus = Math.max(1, ...projetos.map(([, quantidade]) => quantidade));
    porId("gestaoProjetos").innerHTML = projetos.some(([, quantidade]) => quantidade > 0)
        ? projetos
              .map(
                  ([status, quantidade]) => `
        <div class="gestao-bar-row">
          <span>${escapar(status)}</span>
          <div class="gestao-bar-track"><div class="gestao-bar-fill" style="width:${(quantidade / maiorStatus) * 100}%"></div></div>
          <strong>${numero(quantidade)}</strong>
        </div>`,
              )
              .join("")
        : `<div class="empty-state">Nenhum projeto cadastrado.</div>`;

    porId("gestaoOperacao").innerHTML = [
        linha("Reuniões realizadas", numero(operacao.reunioes.atual), "concluídas no mês"),
        linha("Relatórios entregues", numero(operacao.relatoriosEntregues.atual), "no mês"),
        linha("Relatórios atrasados", numero(operacao.relatoriosAtrasados), "pendentes com prazo vencido"),
        linha("Receita do mês", moeda(financeiro.receita.atual), "honorários recebidos"),
    ].join("");

    filtroPeriodo.value = dados.periodo;
}

async function carregarEExibir(): Promise<void> {
    renderGestao(await carregarGestao(obterSecao("gestao").periodo));
}

filtroPeriodo.addEventListener("change", () =>
    atualizarSecao("gestao", { periodo: filtroPeriodo.value }),
);

observarEstado(["gestao"], () => {
    void carregarEExibir();
});

await carregarEExibir();
