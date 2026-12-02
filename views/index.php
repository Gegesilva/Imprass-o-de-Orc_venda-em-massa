<?php
header('Content-Type: text/html; charset=utf-8');
include_once dirname(__DIR__) . '/config/database.php';
include_once dirname(__DIR__) . '/models/autenticacao.php';
include_once dirname(__DIR__) . '/models/dados.php';

$usuarioLogado = exigirLogin($conn);
$filtros = lerFiltros($_POST);
$consultaSolicitada = isset($_POST['consultar']);
$documentos = array();
$erro = '';

try {
  $opcoes = carregarFiltros($conn, $filtros['estado']);
  if ($consultaSolicitada) {
    $documentos = consultarDocumentos($conn, $filtros);
  }
} catch (RuntimeException $e) {
  $erro = $e->getMessage();
  $opcoes = array('empresas' => array(), 'classificacoes' => array(), 'operacoes' => array(), 'status' => array(), 'cidades' => array(), 'estados' => array());
}

function h($valor)
{
  return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function dataBr($valor)
{
  return $valor instanceof DateTimeInterface ? $valor->format('d/m/Y') : '';
}
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Controle de Requisições</title>
  <link rel="icon" href="../img/icon.png" type="image/png">
  <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>
  <div id="loadingOverlay" class="loading-overlay" aria-hidden="true">
    <div class="loading-box">
      <div class="spinner"></div><strong id="loadingMessage">Carregando...</strong><small>Aguarde um momento</small>
    </div>
  </div>

  <header class="app-header">
    <div class="brand">
      <img src="../img/logo.png" alt="Logo">
      <div><span>Databit Sistemas</span>
        <h1>Controle de Requisições</h1>
      </div>
    </div>
    <div class="user-actions">
      <span><?= h($usuarioLogado) ?></span>
      <form action="../models/logout.php" method="post" data-no-loading><button type="submit"
          class="btn btn-ghost">Sair</button></form>
    </div>
  </header>

  <main class="page-shell">
    <section class="hero-card">
      <div>
        <p class="eyebrow">Impressão em lote</p>
        <h2>Orçamentos e vendas</h2>
        <p>Use os filtros abaixo e gere uma requisição por folha.</p>
      </div>
      <div class="hero-icon" aria-hidden="true">▤</div>
    </section>

    <?php if ($erro !== ''): ?>
      <div class="alert-error"><strong>Não foi possível consultar.</strong><br><?= h($erro) ?></div><?php endif; ?>

    <section class="filter-card">
      <form action="index.php" method="post" id="filterForm">
        <div class="filter-heading">
          <div>
            <h3>Filtros</h3>
            <p>Digite nos filtros ou escolha uma sugestão da lista.</p>
          </div><button class="btn btn-light" type="button" id="clearFilters">Limpar</button>
        </div>
        <div class="filter-grid">
          <label><span>Período inicial</span><input type="date" class="period-input" name="data_inicio"
              value="<?= h($filtros['data_inicio']) ?>"
              data-default="<?= h((new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->sub(new DateInterval('P60D'))->format('Y-m-d')) ?>"
              required></label>
          <label><span>Período final</span><input type="date" class="period-input" name="data_fim"
              value="<?= h($filtros['data_fim']) ?>"
              data-default="<?= h((new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d')) ?>"
              required></label>
          <label><span>Empresa</span><input type="text" class="autocomplete-filter" name="empresa" list="empresasLista"
              value="<?= h($filtros['empresa']) ?>" placeholder="Digite código ou nome" autocomplete="off"><datalist
              id="empresasLista"><?php foreach ($opcoes['empresas'] as $item): ?>
                <option value="<?= h($item['Codigo'] . ' - ' . $item['Nome']) ?>"></option><?php endforeach; ?>
            </datalist></label>
          <label><span>Classificação de venda</span><input type="text" class="autocomplete-filter" name="classificacao"
              list="classificacoesLista" value="<?= h($filtros['classificacao']) ?>" placeholder="Digite código ou nome"
              autocomplete="off"><datalist
              id="classificacoesLista"><?php foreach ($opcoes['classificacoes'] as $item): ?>
                <option value="<?= h($item['Codigo'] . ' - ' . $item['Nome']) ?>"></option><?php endforeach; ?>
            </datalist></label>
          <label><span>Operação</span><input type="text" class="autocomplete-filter" name="operacao"
              list="operacoesLista" value="<?= h($filtros['operacao']) ?>" placeholder="Digite código ou nome"
              autocomplete="off"><datalist id="operacoesLista"><?php foreach ($opcoes['operacoes'] as $item): ?>
                <option value="<?= h($item['Codigo'] . ' - ' . $item['Nome']) ?>"></option><?php endforeach; ?>
            </datalist></label>
          <label><span>Status</span><input type="text" class="autocomplete-filter" name="status" list="statusLista"
              value="<?= h($filtros['status']) ?>" placeholder="Digite código ou nome" autocomplete="off"><datalist
              id="statusLista"><?php foreach ($opcoes['status'] as $item): ?>
                <option value="<?= h($item['Codigo'] . ' - ' . $item['Nome']) ?>"></option><?php endforeach; ?>
            </datalist></label>
          <label><span>Estado</span><input type="text" class="autocomplete-filter" name="estado" id="estadoFiltro"
              list="estadosLista" value="<?= h($filtros['estado']) ?>" placeholder="Digite a UF"
              autocomplete="off"><datalist id="estadosLista"><?php foreach ($opcoes['estados'] as $item): ?>
                <option value="<?= h($item['Estado']) ?>"></option><?php endforeach; ?>
            </datalist></label>
          <label><span>Cidade</span><input type="text" class="autocomplete-filter" name="cidade" id="cidadeFiltro"
              list="cidadesLista" value="<?= h($filtros['cidade']) ?>"
              placeholder="<?= $filtros['estado'] === '' ? 'Digite primeiro o estado' : 'Digite a cidade' ?>"
              autocomplete="off" <?= $filtros['estado'] === '' ? 'disabled' : '' ?>><datalist
              id="cidadesLista"><?php foreach ($opcoes['cidades'] as $item): ?>
                <option value="<?= h($item['Cidade']) ?>"></option><?php endforeach; ?>
            </datalist></label>
        </div>
        <div class="filter-actions"><button class="btn btn-primary" type="submit" name="consultar" value="1">Filtrar
            documentos</button></div>
      </form>
    </section>

    <?php if ($consultaSolicitada && $erro === ''): ?>
      <section class="results-card">
        <div class="results-header">
          <div>
            <p class="eyebrow">Resultado</p>
            <h3><?= count($documentos) ?> documento(s) encontrado(s)</h3>
            <?php if ($documentos): ?>
              <div class="results-meta"><span id="visibleDocumentCount"><?= count($documentos) ?> visível(is)</span><span
                  id="printSelectionCount"><?= count($documentos) ?> selecionado(s)</span></div><?php endif; ?>
          </div>
          <?php if ($documentos): ?>
            <form action="imprimir.php" method="post" target="_blank" id="printForm">
              <input type="hidden" name="data_inicio" value="<?= h($filtros['data_inicio']) ?>">
              <input type="hidden" name="data_fim" value="<?= h($filtros['data_fim']) ?>">
              <input type="hidden" name="empresa" value="<?= h($filtros['empresa']) ?>">
              <input type="hidden" name="classificacao" value="<?= h($filtros['classificacao']) ?>">
              <input type="hidden" name="operacao" value="<?= h($filtros['operacao']) ?>">
              <input type="hidden" name="status" value="<?= h($filtros['status']) ?>">
              <input type="hidden" name="cidade" value="<?= h($filtros['cidade']) ?>">
              <input type="hidden" name="estado" value="<?= h($filtros['estado']) ?>">
              <button class="btn btn-primary btn-print" type="submit" id="printSelectedButton">Imprimir todas
                selecionadas</button>
            </form>
          <?php endif; ?>
        </div>
        <?php if ($documentos): ?>
          <div class="table-wrap">
            <table id="documentsTable">
              <thead>
                <tr>
                  <th class="selection-column"><input type="checkbox" id="checkAllDocuments" checked
                      aria-label="Selecionar todos os documentos"></th>
                  <th>Número</th>
                  <th>Tipo</th>
                  <th>Data</th>
                  <th>Cliente</th>
                  <th>Operação</th>
                  <th>Status</th>
                  <th>Classificação</th>
                </tr>
                <tr class="column-filters">
                  <th class="selection-column"></th>
                  <th><input type="search" data-column="1" placeholder="Pesquisar número" aria-label="Pesquisar por número"
                      autocomplete="off"></th>
                  <th><input type="search" data-column="2" placeholder="Pesquisar tipo" aria-label="Pesquisar por tipo"
                      autocomplete="off"></th>
                  <th><input type="search" data-column="3" placeholder="Pesquisar data" aria-label="Pesquisar por data"
                      autocomplete="off"></th>
                  <th><input type="search" data-column="4" placeholder="Pesquisar cliente"
                      aria-label="Pesquisar por cliente" autocomplete="off"></th>
                  <th><input type="search" data-column="5" placeholder="Pesquisar operação"
                      aria-label="Pesquisar por operação" autocomplete="off"></th>
                  <th><input type="search" data-column="6" placeholder="Pesquisar status" aria-label="Pesquisar por status"
                      autocomplete="off"></th>
                  <th><input type="search" data-column="7" placeholder="Pesquisar classificação"
                      aria-label="Pesquisar por classificação" autocomplete="off"></th>
                </tr>
              </thead>
              <tbody id="documentsTableBody">
                <?php foreach ($documentos as $doc): ?>
                  <tr class="document-row">
                    <td class="selection-column"><input type="checkbox" class="document-check" name="selecionados[]"
                        value="<?= h(base64_encode(json_encode(array('tipo' => $doc['TipoDocumento'], 'empresa' => $doc['EmpresaCodigo'], 'codigo' => $doc['Codigo'])))) ?>"
                        form="printForm" checked aria-label="Selecionar documento <?= h($doc['Codigo']) ?>"></td>
                    <td><strong><?= h($doc['Codigo']) ?></strong></td>
                    <td><?= h($doc['TipoRotulo']) ?></td>
                    <td><?= h(dataBr($doc['DataDocumento'])) ?></td>
                    <td><strong><?= h($doc['ClienteNome']) ?></strong><small><?= h($doc['ClienteCodigo']) ?></small></td>
                    <td><?= h($doc['OperacaoCodigo']) ?></td>
                    <td><span class="status-pill"><?= h($doc['StatusNome']) ?></span></td>
                    <td><?= h($doc['ClassificacaoNome']) ?></td>
                  </tr><?php endforeach; ?>
                <tr id="noColumnResults" hidden>
                  <td colspan="8" class="column-empty-state">Nenhum documento corresponde às pesquisas informadas.</td>
                </tr>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="empty-state">
            <div>⌕</div>
            <h4>Nenhum documento encontrado</h4>
            <p>Revise os filtros e faça uma nova consulta.</p>
          </div><?php endif; ?>
      </section>
    <?php endif; ?>
  </main>
  <script src="../assets/js/inicio.js"></script>
</body>

</html>