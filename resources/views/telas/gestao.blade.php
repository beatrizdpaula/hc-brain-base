@extends('layouts.app', [
    'tela' => 'gestao',
    'titulo' => 'Gestão estratégica',
    'descricao' => 'Visão 360° da HC: receita, clientes, comercial, marketing e operação no mesmo painel.',
])

@section('conteudo')
  <section class="page gestao-page active" id="gestao">
    <div class="gestao-head">
      <div>
        <span class="page-overline">GESTÃO ESTRATÉGICA • VISÃO 360°</span>
        <h1>Gestão estratégica</h1>
        <p class="muted">
          Os números de Financeiro, Empresas, Comercial, Marketing e da operação, mês a mês,
          comparados com o mês anterior.
        </p>
      </div>
      <div class="gestao-period">
        <label for="gestaoMonthFilter">Período</label>
        <select id="gestaoMonthFilter"></select>
      </div>
    </div>

    <div class="gestao-kpis" id="gestaoKpis">
      <div class="estado-carregando">Carregando período…</div>
    </div>

    <div class="gestao-grid-3">
      <div class="gestao-panel">
        <div class="gestao-card-head">
          <div>
            <h2>Carteira de clientes</h2>
            <p>Situação atual das empresas e entradas no mês.</p>
          </div>
        </div>
        <div class="gestao-stats" id="gestaoClientes"></div>
      </div>

      <div class="gestao-panel">
        <div class="gestao-card-head">
          <div>
            <h2>Comercial</h2>
            <p>Funil do CRM no mês selecionado.</p>
          </div>
        </div>
        <div class="gestao-stats" id="gestaoComercial"></div>
      </div>

      <div class="gestao-panel">
        <div class="gestao-card-head">
          <div>
            <h2>Marketing</h2>
            <p>Alcance e audiência no YouTube e no Instagram.</p>
          </div>
        </div>
        <div class="gestao-stats" id="gestaoMarketing"></div>
      </div>
    </div>

    <div class="gestao-grid-2">
      <div class="gestao-panel">
        <div class="gestao-card-head">
          <div>
            <h2>Projetos por status</h2>
            <p>Situação atual de todos os projetos cadastrados.</p>
          </div>
        </div>
        <div class="gestao-bars" id="gestaoProjetos"></div>
      </div>

      <div class="gestao-panel">
        <div class="gestao-card-head">
          <div>
            <h2>Operação</h2>
            <p>Reuniões com clientes e entregas de relatórios.</p>
          </div>
        </div>
        <div class="gestao-stats" id="gestaoOperacao"></div>
      </div>
    </div>
  </section>
@endsection
