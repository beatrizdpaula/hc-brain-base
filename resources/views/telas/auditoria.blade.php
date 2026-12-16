@extends('layouts.app', [
    'tela' => 'auditoria',
    'titulo' => 'Auditoria',
    'descricao' => 'Quem criou, alterou, excluiu ou abriu cada registro, quando e se foi pela tela ou pela Sofia.',
])

@section('conteudo')
  {{-- Trilha de auditoria: as linhas vêm paginadas da API. --}}
  <section class="page active" id="auditoria">
    <div class="page-header">
      <div class="page-header-copy">
        <span class="page-overline">Administração</span>
        <h1>Auditoria</h1>
        <p class="muted">
          Quem criou, alterou, excluiu ou abriu cada registro do HC Brain,
          quando, e se foi pela tela ou pela Sofia.
        </p>
      </div>
    </div>

    <form class="filtros" id="auditoriaFiltros">
      <div class="campo">
        <label for="auditoriaBusca">Buscar</label>
        <input id="auditoriaBusca" placeholder="Pessoa, registro ou tipo..." autocomplete="off" />
      </div>
      <div class="campo">
        <label for="auditoriaAcao">Ação</label>
        <select id="auditoriaAcao">
          <option value="">Todas</option>
          <option value="criou">Criou</option>
          <option value="alterou">Alterou</option>
          <option value="excluiu">Excluiu</option>
          <option value="abriu">Abriu</option>
          <option value="entrou">Entrou</option>
          <option value="saiu">Saiu</option>
        </select>
      </div>
      <div class="campo">
        <label for="auditoriaEntidade">Tipo de registro</label>
        <select id="auditoriaEntidade">
          <option value="">Todos</option>
        </select>
      </div>
      <div class="campo">
        <label for="auditoriaOrigem">Origem</label>
        <select id="auditoriaOrigem">
          <option value="">Tela e Sofia</option>
          <option value="Tela">Tela</option>
          <option value="Sofia">Sofia</option>
        </select>
      </div>
      <div class="campo">
        <label for="auditoriaDe">De</label>
        <input id="auditoriaDe" type="date" />
      </div>
      <div class="campo">
        <label for="auditoriaAte">Até</label>
        <input id="auditoriaAte" type="date" />
      </div>
      <button class="clear-filters" id="auditoriaLimpar" type="button">Limpar filtros</button>
    </form>

    <div class="panel">
      <div class="panel-head">
        <div>
          <h2>Trilha</h2>
          <p>Do mais recente ao mais antigo. Clique numa linha para ver o que mudou.</p>
        </div>
        <span class="panel-count" id="auditoriaTotal">0 registros</span>
      </div>
      <div class="tabela-wrap">
        <table class="tabela auditoria-tabela">
          <thead>
            <tr>
              <th>Quando</th>
              <th>Quem</th>
              <th>O quê</th>
              <th>Origem</th>
            </tr>
          </thead>
          <tbody id="auditoriaLista">
            <tr><td colspan="4"><div class="estado-carregando">Carregando a trilha…</div></td></tr>
          </tbody>
        </table>
      </div>
      <div class="auditoria-paginacao" id="auditoriaPaginacao" hidden>
        <button class="secondary" id="auditoriaAnterior" type="button">Anterior</button>
        <span id="auditoriaPagina"></span>
        <button class="secondary" id="auditoriaProxima" type="button">Próxima</button>
      </div>
    </div>
  </section>
@endsection
