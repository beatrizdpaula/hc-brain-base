@extends('layouts.app', [
    'tela' => 'clientes',
    'titulo' => 'Empresas & clientes',
    'descricao' => 'Banco central de empresas da HC, com sócio responsável, fontes e reuniões vinculadas.',
])

@section('conteudo')
  {{-- Lista das empresas. O detalhe de cada uma tem página própria. --}}
  <section class="page active" id="clientes">
    <div class="page-header">
      <div class="page-header-copy">
        <span class="page-overline">Banco central • só consulta</span>
        <h1>Empresas &amp; clientes</h1>
        <p class="muted">
          Consulta das empresas sincronizadas com a automação: sócio responsável,
          fontes vinculadas e as reuniões do relacionamento. O cadastro e a edição
          não são feitos por aqui.
        </p>
      </div>
    </div>

    <div class="empresas-filtros" id="empresasFiltros">
      <div class="empresas-filtro">
        <label for="empresaSearch">Empresa</label>
        <input
          id="empresaSearch"
          autocomplete="off"
          placeholder="Código, CNPJ ou nome"
        />
      </div>
      <div class="empresas-filtro">
        <label for="empresaStatusFilter">Status</label>
        <select id="empresaStatusFilter">
          <option value="Todos">Todos</option>
        </select>
      </div>
      <div class="empresas-filtro">
        <label for="empresaRegimeFilter">Regime tributário</label>
        <select id="empresaRegimeFilter">
          <option value="Todos">Todos</option>
          <option value="Lucro Presumido">Lucro Presumido</option>
          <option value="MEI">MEI</option>
          <option value="Simples Nacional">Simples Nacional</option>
          <option value="Pessoa Física">Pessoa Física</option>
          <option value="Sem regime">Sem regime</option>
        </select>
      </div>
      <div class="empresas-filtro">
        <label for="empresaHistoricoFilter">Histórico de conhecimento</label>
        <select id="empresaHistoricoFilter">
          <option value="Todos">Todos</option>
          <option value="Com PDF">Com PDF</option>
          <option value="Sem PDF">Sem PDF</option>
        </select>
      </div>
      <div class="empresas-filtro-acoes">
        <div class="view-toggle" id="empresaViewToggle">
          <button type="button" class="active" data-empresa-view="list">Lista</button>
          <button type="button" data-empresa-view="cards">Cards</button>
        </div>
        <button type="button" class="empresas-limpar" id="empresaLimparFiltros">Limpar filtros</button>
      </div>
    </div>

    <div class="empresas-tabela-wrap" id="empresasTabelaWrap">
      <table class="empresas-tabela" id="empresasTabela">
        <thead>
          <tr>
            <th>Status</th>
            <th>
              <button type="button" class="empresas-ordena" data-ordem-base="codigo">
                Código
                <span class="empresas-ordena-seta" aria-hidden="true"></span>
              </button>
            </th>
            <th>
              <button type="button" class="empresas-ordena" data-ordem-base="nome">
                Nome
                <span class="empresas-ordena-seta" aria-hidden="true"></span>
              </button>
            </th>
            <th>Documento</th>
            <th>Regime tributário</th>
            <th class="empresas-col-acoes">Ações</th>
          </tr>
        </thead>
        <tbody id="empresasList">
          <tr>
            <td colspan="6">
              <div class="estado-carregando">Carregando empresas…</div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="empresas-grid hidden-view" id="empresasGrid"></div>
    <div class="empresas-mais" id="empresasMais" aria-live="polite" hidden></div>
  </section>
@endsection
