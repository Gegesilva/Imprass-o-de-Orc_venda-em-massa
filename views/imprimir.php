<?php
header('Content-Type: text/html; charset=utf-8');
date_default_timezone_set('America/Sao_Paulo');
include_once dirname(__DIR__) . '/config/database.php';
include_once dirname(__DIR__) . '/models/autenticacao.php';
include_once dirname(__DIR__) . '/models/dados.php';

exigirLogin($conn);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: index.php');
  exit;
}

$filtros = lerFiltros($_POST);
try {
  $documentos = consultarDocumentos($conn, $filtros);
  $selecionados = isset($_POST['selecionados']) && is_array($_POST['selecionados']) ? $_POST['selecionados'] : array();
  $chavesSelecionadas = array();
  foreach ($selecionados as $token) {
    $json = base64_decode((string) $token, true);
    $identificacao = $json !== false ? json_decode($json, true) : null;
    if (is_array($identificacao) && isset($identificacao['tipo'], $identificacao['empresa'], $identificacao['codigo'])) {
      $chavesSelecionadas[(string) $identificacao['tipo'] . '|' . (string) $identificacao['empresa'] . '|' . (string) $identificacao['codigo']] = true;
    }
  }
  $documentos = array_values(array_filter($documentos, function ($documento) use ($chavesSelecionadas) {
    $chave = (string) $documento['TipoDocumento'] . '|' . (string) $documento['EmpresaCodigo'] . '|' . (string) $documento['Codigo'];
    return isset($chavesSelecionadas[$chave]);
  }));
  foreach ($documentos as $indice => $documento) {
    $documentos[$indice]['Itens'] = consultarItensDocumento(
      $conn,
      $documento['TipoDocumento'],
      $documento['EmpresaCodigo'],
      $documento['Codigo']
    );
  }
} catch (RuntimeException $e) {
  die('<pre>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>');
}

$tituloImpressao = count($documentos) === 1
  ? 'Requisição - ' . (string) $documentos[0]['Codigo']
  : 'Requisições - múltiplas';

function h($valor)
{
  return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function valor($linha, $campo)
{
  return isset($linha[$campo]) && $linha[$campo] !== null ? $linha[$campo] : '';
}

function dataBr($valor)
{
  return $valor instanceof DateTimeInterface ? $valor->format('d/m/Y') : '';
}

function dataCodigo($valor)
{
  return $valor instanceof DateTimeInterface ? $valor->format('dmY') : '';
}

function horaBr($valor)
{
  return $valor instanceof DateTimeInterface ? $valor->format('H:i') : '';
}

function telefoneBr($valor)
{
  $original = trim((string) $valor);
  $digitos = preg_replace('/\D+/', '', $original);
  $prefixo = '';

  if ((strlen($digitos) === 12 || strlen($digitos) === 13) && substr($digitos, 0, 2) === '55') {
    $prefixo = '+55 ';
    $digitos = substr($digitos, 2);
  }

  if (strlen($digitos) === 11) {
    return $prefixo . '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 5) . '-' . substr($digitos, 7);
  }
  if (strlen($digitos) === 10) {
    return $prefixo . '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 4) . '-' . substr($digitos, 6);
  }
  if (strlen($digitos) === 9) {
    return substr($digitos, 0, 5) . '-' . substr($digitos, 5);
  }
  if (strlen($digitos) === 8) {
    return substr($digitos, 0, 4) . '-' . substr($digitos, 4);
  }

  return $original;
}

function documentoPessoa($doc)
{
  $cnpj = preg_replace('/\D+/', '', (string) valor($doc, 'ClienteCnpj'));
  if ($cnpj !== '')
    return $cnpj;
  return preg_replace('/\D+/', '', (string) valor($doc, 'ClienteCpf'));
}

function quantidadeTotal($itens)
{
  $total = 0;
  foreach ($itens as $item)
    $total += (float) valor($item, 'Quantidade');
  return rtrim(rtrim(number_format($total, 3, ',', '.'), '0'), ',');
}

function limitarObservacao($valor, $limite = 350)
{
  $texto = preg_replace('/\s+/u', ' ', trim((string) $valor));
  if (mb_strlen($texto, 'UTF-8') <= $limite) {
    return $texto;
  }

  return rtrim(mb_substr($texto, 0, $limite - 3, 'UTF-8')) . '...';
}
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($tituloImpressao) ?></title>
  <link rel="stylesheet" href="../assets/css/impressao.css">
</head>

<body>
  <div class="screen-toolbar">
    <div><strong><?= count($documentos) ?> documento(s)</strong><span>Uma requisição por folha A4</span></div>
    <div class="toolbar-actions">
      <form action="index.php" method="post">
        <input type="hidden" name="data_inicio" value="<?= h($filtros['data_inicio']) ?>">
        <input type="hidden" name="data_fim" value="<?= h($filtros['data_fim']) ?>">
        <input type="hidden" name="empresa" value="<?= h($filtros['empresa']) ?>">
        <input type="hidden" name="classificacao" value="<?= h($filtros['classificacao']) ?>">
        <input type="hidden" name="operacao" value="<?= h($filtros['operacao']) ?>">
        <input type="hidden" name="status" value="<?= h($filtros['status']) ?>">
        <input type="hidden" name="estado" value="<?= h($filtros['estado']) ?>">
        <input type="hidden" name="cidade" value="<?= h($filtros['cidade']) ?>">
        <button type="submit" name="consultar" value="1" class="back-button">Voltar</button>
      </form>
      <button type="button" onclick="window.print()">Imprimir</button>
    </div>
  </div>

  <?php if (!$documentos): ?>
    <div class="no-print empty-print">Nenhum documento encontrado para os filtros informados.</div>
  <?php endif; ?>

  <?php foreach ($documentos as $doc):
    $cfgDocumento = configuracaoDocumento($doc['TipoDocumento']);
    $itens = $doc['Itens'];
    $pessoa = documentoPessoa($doc);
    $codigoComposto = dataCodigo($doc['DataDocumento']) . '*' . $pessoa . '*' . valor($doc, 'Codigo');
    ?>
    <article class="paper">
      <div class="paper-content">
        <header class="document-header">
          <div class="company-block">
            <img src="../img/logo.png" alt="Logo" class="document-logo">
            <div class="company-data">
              <strong><?= h(valor($doc, 'EmpresaNome')) ?></strong>
              <span>CNPJ: <?= h(valor($doc, 'EmpresaCnpj')) ?></span>
              <span><?= h(trim(valor($doc, 'EmpresaEndereco') . ', ' . valor($doc, 'EmpresaNumero'), ', ')) ?></span>
              <span><?= h(trim(valor($doc, 'EmpresaBairro') . ' - ' . valor($doc, 'EmpresaCidade') . '/' . valor($doc, 'EmpresaEstado'), ' -/')) ?></span>
              <span>CEP: <?= h(valor($doc, 'EmpresaCep')) ?> &nbsp; Fone: <?= h(telefoneBr(valor($doc, 'EmpresaFone'))) ?></span>
            </div>
          </div>
          <div class="title-block">
            <div class="document-caption">Controle de Requisição</div>
            <div class="generated-at"><?= h(date('d/m/Y H:i:s')) ?></div>
            <h1>REQUISIÇÃO DE <?= h(mb_strtoupper($cfgDocumento['rotulo'], 'UTF-8')) ?></h1>
            <p><b>REQUISIÇÃO:</b> <?= h(valor($doc, 'Codigo')) ?>
              <b><?= h(mb_strtoupper($cfgDocumento['rotulo'], 'UTF-8')) ?>
                Nº:</b> <?= h(valor($doc, 'Codigo')) ?>
            </p>
            <p><b>VENDEDOR:</b> <?= h(trim(valor($doc, 'VendedorCodigo') . ' ' . valor($doc, 'VendedorNome'))) ?></p>
            <p><b>PAGTO:</b> <?= h(valor($doc, 'CondicaoPagamento')) ?> &nbsp; <b>OPERAÇÃO:</b>
              <?= h(trim(valor($doc, 'OperacaoCodigo') . ' ' . valor($doc, 'OperacaoNome'))) ?>
            </p>
            <p><b>TÉCNICO:</b> <?= h(trim(valor($doc, 'TecnicoCodigo') . ' ' . valor($doc, 'TecnicoNome'))) ?></p>
            <p><b>STATUS:</b> <?= h(trim(valor($doc, 'StatusCodigo') . ' ' . valor($doc, 'StatusNome'))) ?></p>
          </div>
          <div class="timing-block">
            <p><b>DATA:</b> <?= h(dataBr($doc['DataDocumento'])) ?></p>
            <p><b>HORAS:</b> <?= h(valor($doc, 'HorasTrabalhadas')) ?></p>
            <p><b>INÍCIO:</b> <?= h(valor($doc, 'HoraInicio')) ?></p>
            <p><b>FIM:</b> <?= h(valor($doc, 'HoraFim')) ?></p>
            <p><b>O.S.:</b> <?= h(valor($doc, 'OrdemServico')) ?></p>
            <p><b>N.FISCAL:</b> <?= h(valor($doc, 'NotaFiscal')) ?></p>
          </div>
        </header>

        <section class="client-section ruled-top">
          <div><b>CLIENTE:</b> <span><?= h(valor($doc, 'ClienteCodigo')) ?> &nbsp;
              <?= h(valor($doc, 'ClienteNome')) ?></span></div>
          <div><b>FANTASIA:</b> <span><?= h(valor($doc, 'ClienteFantasia')) ?></span></div>
          <div><b>CLASSIFICAÇÃO:</b>
            <span><?= h(trim(valor($doc, 'ClassificacaoCodigo') . ' ' . valor($doc, 'ClassificacaoNome'))) ?></span>
          </div>
          <div class="wide"><b>ENDEREÇO:</b> <span><?= h(valor($doc, 'ClienteEndereco')) ?></span><b>Nº:</b>
            <span><?= h(valor($doc, 'ClienteNumero')) ?></span><b>COMPLEMENTO:</b>
            <span><?= h(valor($doc, 'ClienteComplemento')) ?></span>
          </div>
          <div class="wide"><b>BAIRRO:</b> <span><?= h(valor($doc, 'ClienteBairro')) ?></span><b>CIDADE:</b>
            <span><?= h(valor($doc, 'ClienteCidade')) ?></span><b>ESTADO:</b>
            <span><?= h(valor($doc, 'ClienteEstado')) ?></span><b>CEP:</b>
            <span><?= h(valor($doc, 'ClienteCep')) ?></span>
          </div>
          <div class="wide"><b>FONE:</b> <span><?= h(telefoneBr(valor($doc, 'ClienteFone'))) ?></span><b>CPF/CNPJ:</b>
            <span><?= h($pessoa) ?></span><b>INSC. EST:</b>
            <span><?= h(valor($doc, 'ClienteInscricaoEstadual')) ?></span><b>CONTATO:</b>
            <span><?= h(valor($doc, 'ClienteContato')) ?></span>
          </div>
          <div><b>EMAIL:</b> <span><?= h(valor($doc, 'ClienteEmail')) ?></span></div>
        </section>

        <section class="requester-section">
          <h2>Consumidor Final / Solicitante</h2>
          <p><?= h(valor($doc, 'SolicitanteNome')) ?></p>
          <div class="requester-contact">
            <span><b>Telefone:</b> <?= h(telefoneBr(valor($doc, 'SolicitanteTelefone'))) ?></span>
            <span><b>Email:</b> <?= h(valor($doc, 'SolicitanteEmail')) ?></span>
          </div>
        </section>

        <section class="equipment-section">
          <div><b>Equipamento Destinado:</b> <span><?= h(valor($doc, 'EquipamentoDestinado')) ?></span></div>
          <div class="equipment-grid">
            <b>PAT:</b><span><?= h(valor($doc, 'PAT')) ?></span><b>SÉRIE:</b><span><?= h(valor($doc, 'Serie')) ?></span><b>Local:</b><span><?= h(valor($doc, 'LocalEquipamento')) ?></span>
          </div>
          <div class="counter-line"><b>ENTREGA:</b><span><?= h(dataBr(valor($doc, 'DataEntrega'))) ?></span><b>Contador
              TOTAL:</b><span><?= h(valor($doc, 'ContadorTotal')) ?></span><b>Contador
              P/B:</b><span><?= h(valor($doc, 'ContadorPB')) ?></span><b>Contador
              COLOR:</b><span><?= h(valor($doc, 'ContadorColor')) ?></span></div>
        </section>

        <table class="items-table">
          <thead>
            <tr>
              <th>CÓDIGO</th>
              <th>REFERÊNCIA</th>
              <th>DESCRIÇÃO DOS PRODUTOS</th>
              <th>UN</th>
              <th>QTDE</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($itens as $item): ?>
              <tr>
                <td><?= h(valor($item, 'ProdutoCodigo')) ?></td>
                <td><?= h(valor($item, 'Referencia')) ?></td>
                <td><?= h(valor($item, 'ProdutoNome')) ?></td>
                <td><?= h(valor($item, 'Unidade')) ?></td>
                <td><?= h(valor($item, 'Quantidade')) ?></td>
              </tr>
              <tr class="item-storage-row">
                <td colspan="2"><b>USO:</b> <?= h(valor($item, 'Uso')) ?></td>
                <td colspan="3"><b>LOCAL:</b> <?= h(valor($item, 'Prateleira')) ?></td>
              </tr><?php endforeach; ?>
            <?php if (!$itens): ?>
              <tr>
                <td colspan="5" class="empty-row">Nenhum item localizado</td>
              </tr><?php endif; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4"><b>QUANTIDADE DE PEÇAS:</b></td>
              <td><b><?= h(quantidadeTotal($itens)) ?></b></td>
            </tr>
          </tfoot>
        </table>

        <section class="notes-box"><b>OBSERVAÇÕES</b>
          <p><?= h(limitarObservacao(valor($doc, 'Observacoes'))) ?></p>
        </section>
        <section class="delivery-box">
          <h2>INFORMAÇÕES DE ENTREGA</h2>
          <div class="delivery-grid">
            <div>
              <p><b>MOTORISTA:</b> <?= h(trim(valor($doc, 'MotoristaCodigo') . ' ' . valor($doc, 'MotoristaNome'))) ?></p>
              <p><b>CONFERIDO POR:</b> <?= h(valor($doc, 'ConferidoPor')) ?></p>
              <p><b>RECEBIDO POR:</b></p>
            </div>
            <div>
              <p><b>DATA ENTREGA:</b> <?= h(dataBr(valor($doc, 'EntregaRoteirizacao'))) ?></p>
              <p><b>CÓD. SEDEX:</b></p>
              <p><b>HR. SAÍDA:</b> <?= h(horaBr(valor($doc, 'SaidaRoteirizacao'))) ?> &nbsp;&nbsp; <b>HR. ENTREGA:</b>
                <?= h(horaBr(valor($doc, 'EntregaRoteirizacao'))) ?> &nbsp;&nbsp; <b>HR. RETORNO:</b></p>
            </div>
          </div>
        </section>

        <section class="signatures">
          <div class="signature date-sign"><span>____/____/____</span><b>Data</b></div>
          <div class="signature client-sign"><span></span><b>Assinatura do Cliente</b></div>
          <div class="barcode-unit request-barcode">
            <div class="barcode-fallback"></div><svg class="barcode"
              data-value="<?= h(valor($doc, 'Codigo')) ?>"></svg><b>REQUISIÇÃO: <?= h(valor($doc, 'Codigo')) ?></b>
          </div>
          <div class="signature warehouse-sign"><span></span><b>Assinatura Almoxarifado</b></div>
          <div class="signature shipping-sign"><span></span><b>Assinatura Expedição</b></div>
          <div class="barcode-unit composite-barcode"><strong>DATA * CPF/CNPJ * CÓDIGO</strong>
            <div class="barcode-fallback"></div><svg class="barcode"
              data-value="<?= h($codigoComposto) ?>"></svg><b><?= h($codigoComposto) ?></b>
          </div>
        </section>
        <section class="additional-notes"><b>OBSERVAÇÕES ADICIONAIS</b>
          <p><?= h(limitarObservacao(valor($doc, 'ObservacoesAdicionais'))) ?></p>
        </section>
      </div>
    </article>
  <?php endforeach; ?>

  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <script>
    function renderBarcodes() {
      if (typeof JsBarcode !== 'function') return;
      document.querySelectorAll('.barcode').forEach(function (element) {
        try {
          JsBarcode(element, element.dataset.value || '0', { format: 'CODE128', displayValue: false, height: 38, width: 1.25, margin: 0 });
          const fallback = element.parentElement.querySelector('.barcode-fallback');
          if (fallback) fallback.style.display = 'none';
        } catch (error) { }
      });
    }
    function fitObservationBoxes() {
      document.querySelectorAll('.notes-box').forEach(function (box) {
        const text = box.querySelector('p');
        if (!text) return;

        text.style.fontSize = '';
        let fontSize = parseFloat(window.getComputedStyle(text).fontSize);
        const minimumFontSize = 6;

        while (box.scrollHeight > box.clientHeight && fontSize > minimumFontSize) {
          fontSize = Math.max(minimumFontSize, fontSize - 0.25);
          text.style.fontSize = fontSize + 'px';
        }
      });
    }
    function fitPages() {
      document.querySelectorAll('.paper').forEach(function (paper) {
        const content = paper.querySelector('.paper-content');
        content.style.transform = '';
        content.style.width = '';
        const available = paper.clientHeight;
        const needed = content.scrollHeight;
        if (needed > available) {
          const scale = available / needed;
          content.style.transform = 'scale(' + scale + ')';
          content.style.width = (100 / scale) + '%';
        }
      });
    }
    function preparePages() {
      fitObservationBoxes();
      fitPages();
    }
    window.addEventListener('load', function () { renderBarcodes(); setTimeout(preparePages, 80); });
    window.addEventListener('beforeprint', preparePages);
  </script>
</body>

</html>
