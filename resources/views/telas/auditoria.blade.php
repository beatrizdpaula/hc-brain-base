@extends('layouts.app', [
    'tela' => 'auditoria',
    'titulo' => 'Auditoria',
    'descricao' => 'Quem viu ou alterou o quê no HC Brain, e quando.',
])

@section('conteudo')
  <section class="page active" id="auditoria">
    <div class="page-header">
      <div class="page-header-copy">
        <span class="page-overline">Administração • segurança</span>
        <h1>Auditoria</h1>
        <p class="muted">
          Cada entrada no sistema, tela aberta, cadastro criado, alterado ou excluído, com
          quem fez, quando e o que mudou. A trilha fica guardada por um ano.
        </p>
      </div>
    </div>

    <div class="filtros auditoria-filtros">
      <div class="campo">
        <label for="auditoriaBusca">Buscar</label>
        <input id="auditoriaBusca" placeholder="Registro, pessoa ou e-mail..." autocomplete="off" />
      </div>
      <div class="campo">
        <label for="auditoriaUsuario">Quem</label>
        <select id="auditoriaUsuario"><option value="">Todos</option></select>
      </div>
      <div class="campo">
        <label for="auditoriaAcao">Ação</label>
        <select id="auditoriaAcao"><option value="">Todas</option></select>
      </div>
      <div class="campo">
        <label for="auditoriaEntidade">Tipo</label>
        <select id="auditoriaEntidade"><option value="">Todos</option></select>
      </div>
      <div class="campo">
        <label for="auditoriaDe">De</label>
        <input id="auditoriaDe" type="date" />
      </div>
      <div class="campo">
        <label for="auditoriaAte">Até</label>
        <input id="auditoriaAte" type="date" />
      </div>
      <button class="clear-filters" id="limparAuditoria" type="button">Limpar filtros</button>
    </div>

    <div class="panel">
      <div class="panel-head">
        <h2>Registros</h2>
        <span class="panel-count" id="auditoriaCount">0 registros</span>
      </div>
      <div class="tabela-wrap">
        <table class="tabela auditoria-tabela">
          <thead>
            <tr>
              <th>Quando</th>
              <th>Quem</th>
              <th>Ação</th>
              <th>O quê</th>
              <th>O que mudou</th>
              <th>IP</th>
            </tr>
          </thead>
          <tbody id="auditoriaCorpo">
            <tr>
              <td colspan="6"><div class="estado-carregando">Carregando registros…</div></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="auditoria-paginacao" id="auditoriaPaginacao" hidden>
        <span id="auditoriaPaginacaoInfo"></span>
        <nav class="auditoria-paginacao-nav" id="auditoriaPaginacaoNav" aria-label="Páginas da auditoria"></nav>
      </div>
    </div>
  </section>
@endsection
