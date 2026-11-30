@extends('layouts.app', [
    'tela' => 'relatorios',
    'titulo' => 'Solicitações de relatórios',
    'descricao' => 'Pedidos de relatório com solicitante, responsável, prazo e link da entrega.',
])

@section('conteudo')
  {{-- Fila de pedidos de relatório: as linhas vêm da API. --}}
  <section class="page active" id="relatorios">
    <div class="page-header">
      <div class="page-header-copy">
        <span class="page-overline">Acompanhamento</span>
        <h1>Solicitações de relatórios</h1>
        <p class="muted">
          Cada pedido com quem solicitou, quem vai montar, o prazo combinado e
          onde ficou o relatório entregue.
        </p>
      </div>

      <div class="page-header-actions">
        <button class="primary" id="novoRelatorio" type="button">Nova solicitação</button>
      </div>
    </div>

    <div class="relatorios-kpis" id="relatoriosKpis"></div>

    <div class="filtros">
      <div class="campo">
        <label for="relatorioSearch">Buscar solicitação</label>
        <input id="relatorioSearch" placeholder="Relatório, solicitante, área ou cliente..." autocomplete="off" />
      </div>
      <div class="campo">
        <label for="relatorioStatusFilter">Status</label>
        <select id="relatorioStatusFilter">
          <option value="Abertas" selected>Abertas</option>
          <option value="Todos">Todos</option>
          <option value="Pendente">Pendente</option>
          <option value="Em produção">Em produção</option>
          <option value="Entregue">Entregue</option>
          <option value="Cancelada">Cancelada</option>
        </select>
      </div>
      <div class="campo">
        <label for="relatorioResponsavelFilter">Responsável</label>
        <select id="relatorioResponsavelFilter">
          <option value="Todos">Todos</option>
        </select>
      </div>
      <button class="clear-filters" id="clearRelatorioFilters" type="button">
        Limpar filtros
      </button>
    </div>

    <div class="panel">
      <div class="panel-head">
        <div>
          <h2>Fila de relatórios</h2>
          <p>Ordenada pelo prazo, do mais próximo ao mais distante.</p>
        </div>
        <span class="panel-count" id="relatoriosCount">0 solicitações</span>
      </div>
      <div class="tabela-wrap">
        <table class="tabela relatorios-table">
          <thead>
            <tr>
              <th>Relatório</th>
              <th>Solicitante</th>
              <th>Responsável</th>
              <th>Prazo</th>
              <th>Prioridade</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="relatoriosLista">
            <tr><td colspan="6"><div class="estado-carregando">Carregando solicitações…</div></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
@endsection
