<?php

function lerFiltros($fonte)
{
    $fuso = new DateTimeZone('America/Sao_Paulo');
    $hoje = new DateTimeImmutable('today', $fuso);
    $inicioPadrao = $hoje->sub(new DateInterval('P60D'))->format('Y-m-d');
    $fimPadrao = $hoje->format('Y-m-d');
    $dataInicio = isset($fonte['data_inicio']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fonte['data_inicio']) ? $fonte['data_inicio'] : $inicioPadrao;
    $dataFim = isset($fonte['data_fim']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fonte['data_fim']) ? $fonte['data_fim'] : $fimPadrao;
    return array(
        'data_inicio' => $dataInicio,
        'data_fim' => $dataFim,
        'empresa' => isset($fonte['empresa']) ? trim($fonte['empresa']) : '',
        'classificacao' => isset($fonte['classificacao']) ? trim($fonte['classificacao']) : '',
        'operacao' => isset($fonte['operacao']) ? trim($fonte['operacao']) : '',
        'status' => isset($fonte['status']) ? trim($fonte['status']) : '',
        'cidade' => isset($fonte['cidade']) ? trim($fonte['cidade']) : '',
        'estado' => isset($fonte['estado']) ? trim($fonte['estado']) : ''
    );
}

function consultarLista($conn, $sql, $parametros, $contexto)
{
    $stmt = sqlsrv_query($conn, $sql, $parametros);
    if ($stmt === false) {
        throw new RuntimeException(exibirErroSql($contexto));
    }

    $linhas = array();
    while ($linha = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $linhas[] = $linha;
    }
    return $linhas;
}

function carregarCidades($conn, $estado)
{
    if ($estado === '')
        return array();
    return consultarLista(
        $conn,
        "SELECT DISTINCT TB00012_CIDADE Cidade FROM TB00012 WHERE TB00012_TABELA = 'TB01008' AND TB00012_TIPO = '01' AND TB00012_ESTADO LIKE ? AND NULLIF(LTRIM(RTRIM(TB00012_CIDADE)), '') IS NOT NULL ORDER BY TB00012_CIDADE",
        array($estado . '%'),
        'Consulta de cidades'
    );
}

function carregarFiltros($conn, $estado)
{
    return array(
        'empresas' => consultarLista(
            $conn,
            "SELECT TB01007_CODIGO Codigo, TB01007_NOME Nome FROM TB01007 ORDER BY TB01007_NOME",
            array(),
            'Consulta de empresas'
        ),
        'classificacoes' => consultarLista(
            $conn,
            "SELECT TB01068_CODIGO Codigo, TB01068_NOME Nome FROM TB01068 WHERE TB01068_SITUACAO = 'A' ORDER BY TB01068_NOME",
            array(),
            'Consulta de classificações de venda'
        ),
        'operacoes' => consultarLista(
            $conn,
            "SELECT TB01022_CODIGO Codigo, TB01022_NOME Nome FROM TB01022 WHERE TB01022_SITUACAO = 'A' ORDER BY TB01022_NOME",
            array(),
            'Consulta de operações'
        ),
        'status' => consultarLista(
            $conn,
            "SELECT TB01021_CODIGO Codigo, TB01021_NOME Nome FROM TB01021 WHERE TB01021_SITUACAO = 'A' ORDER BY TB01021_NOME",
            array(),
            'Consulta de status'
        ),
        'estados' => consultarLista(
            $conn,
            "SELECT DISTINCT TB00012_ESTADO Estado FROM TB00012 WHERE TB00012_TABELA = 'TB01008' AND TB00012_TIPO = '01' AND NULLIF(LTRIM(RTRIM(TB00012_ESTADO)), '') IS NOT NULL ORDER BY TB00012_ESTADO",
            array(),
            'Consulta de estados'
        ),
        'cidades' => carregarCidades($conn, $estado)
    );
}

function configuracaoDocumento($tipo)
{
    if ($tipo === 'venda') {
        return array('cabecalho' => 'TB02021', 'itens' => 'TB02022', 'prefixo' => 'TB02021', 'prefixoItem' => 'TB02022', 'rotulo' => 'Venda');
    }
    return array('cabecalho' => 'TB02018', 'itens' => 'TB02019', 'prefixo' => 'TB02018', 'prefixoItem' => 'TB02019', 'rotulo' => 'Orçamento');
}

function codigoSugerido($valor)
{
    if (preg_match('/^\s*([^\-]+?)\s+-\s+.+$/u', $valor, $partes)) {
        return trim($partes[1]);
    }
    return null;
}

function adicionarFiltroDigitavel(&$condicoes, &$parametros, $valor, $campoCodigo, $campoNome)
{
    if ($valor === '') return;
    $codigo = codigoSugerido($valor);
    if ($codigo !== null) {
        $condicoes[] = $campoCodigo . ' = ?';
        $parametros[] = $codigo;
        return;
    }

    $condicoes[] = '(' . $campoCodigo . ' LIKE ? OR ' . $campoNome . ' LIKE ?)';
    $termo = '%' . $valor . '%';
    $parametros[] = $termo;
    $parametros[] = $termo;
}

function montarConsultaDocumento($cfg, $filtros, &$parametros)
{
    $tabela = $cfg['cabecalho'];
    $tabelaItens = $cfg['itens'];
    $p = $cfg['prefixo'];
    $pi = $cfg['prefixoItem'];
    $ehVenda = $cfg['rotulo'] === 'Venda';
    $joinRoteirizacao = $ehVenda
        ? "LEFT JOIN TB02096 ROT ON ROT.TB02096_CODIGO = H.{$p}_CODIGO AND ROT.TB02096_TIPO = 'V'\n    LEFT JOIN TB01077 MOT ON MOT.TB01077_CODIGO = ROT.TB02096_CODMOTO"
        : "LEFT JOIN TB02096 ROT ON 1 = 0\n    LEFT JOIN TB01077 MOT ON 1 = 0";
    $condicoes = array();

    $condicoes[] = "H.{$p}_DTCAD >= ?";
    $parametros[] = $filtros['data_inicio'] . ' 00:00:00';
    $condicoes[] = "H.{$p}_DTCAD < DATEADD(DAY, 1, CAST(? AS date))";
    $parametros[] = $filtros['data_fim'];

    adicionarFiltroDigitavel($condicoes, $parametros, $filtros['empresa'], "H.{$p}_CODEMP", 'EMP.TB01007_NOME');
    adicionarFiltroDigitavel($condicoes, $parametros, $filtros['classificacao'], "H.{$p}_CLATENDE", 'CLA.TB01068_NOME');
    adicionarFiltroDigitavel($condicoes, $parametros, $filtros['operacao'], "H.{$p}_TIPODESC", 'OPE.TB01022_NOME');
    adicionarFiltroDigitavel($condicoes, $parametros, $filtros['status'], "H.{$p}_STATUS", 'STA.TB01021_NOME');
    if ($filtros['cidade'] !== '') {
        $condicoes[] = 'ENDCLI.TB00012_CIDADE LIKE ?';
        $parametros[] = '%' . $filtros['cidade'] . '%';
    }
    if ($filtros['estado'] !== '') {
        $condicoes[] = 'ENDCLI.TB00012_ESTADO LIKE ?';
        $parametros[] = '%' . $filtros['estado'] . '%';
    }

    $where = $condicoes ? 'WHERE ' . implode(' AND ', $condicoes) : '';
    $tipo = $cfg['rotulo'] === 'Venda' ? 'venda' : 'orcamento';
    return "SELECT
        '{$tipo}' TipoDocumento,
        N'{$cfg['rotulo']}' TipoRotulo,
        H.{$p}_DTCAD DataCadastro,
        H.{$p}_CODIGO Codigo,
        H.{$p}_CODEMP EmpresaCodigo,
        H.{$p}_CODCLI ClienteCodigo,
        H.{$p}_DATA DataDocumento,
        H.{$p}_DTENT DataEntrega,
        H.{$p}_CONDPAG CondicaoPagamento,
        H.{$p}_CODTEC TecnicoCodigo,
        H.{$p}_HORASTRAB HorasTrabalhadas,
        H.{$p}_HORASCOM HoraInicio,
        H.{$p}_HORASFIM HoraFim,
        H.{$p}_OS OrdemServico,
        H.{$p}_NTFISC NotaFiscal,
        CAST(H.{$p}_OBS AS varchar(max)) Observacoes,
        CAST(H.{$p}_OBSADD AS varchar(max)) ObservacoesAdicionais,
        H.{$p}_TIPODESC OperacaoCodigo,
        H.{$p}_STATUS StatusCodigo,
        H.{$p}_VEND VendedorCodigo,
        H.{$p}_QTDE QuantidadeCabecalho,
        COALESCE(H.{$p}_CONTTOTAL, 0) ContadorTotal,
        COALESCE(H.{$p}_CONTPB, 0) ContadorPB,
        COALESCE(H.{$p}_CONTCOLOR, 0) ContadorColor,
        H.{$p}_CLATENDE ClassificacaoCodigo,
        H.{$p}_NUMSERIE Serie,
        H.{$p}_CODSITE SiteCodigo,
        SITE.TB02176_NOME SiteNome,
        PRODEQUIP.TB01010_NOME EquipamentoDestinado,
        EQUIP.TB02054_PAT PAT,
        LOCEQUIP.TB02112_LOCAL LocalEquipamento,
        ROT.TB02096_CODMOTO MotoristaCodigo,
        COALESCE(MOT.TB01077_NOME, ROT.TB02096_MOTORISTA) MotoristaNome,
        ROT.TB02096_CONFERIDO ConferidoPor,
        ROT.TB02096_DTSAIDA SaidaRoteirizacao,
        ROT.TB02096_DTENTREGA EntregaRoteirizacao,
        CLI.TB01008_NOME ClienteNome,
        CLI.TB01008_FANTASIA ClienteFantasia,
        CLI.TB01008_CNPJ ClienteCnpj,
        CLI.TB01008_CPF ClienteCpf,
        CLI.TB01008_INSCEST ClienteInscricaoEstadual,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_END
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_END
            ELSE ENDCLI.TB00012_END
        END ClienteEndereco,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_NUM
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_NUM
            ELSE ENDCLI.TB00012_NUM
        END ClienteNumero,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_COMP
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_COMP
            ELSE ENDCLI.TB00012_COMP
        END ClienteComplemento,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_BAIRRO
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_BAIRRO
            ELSE ENDCLI.TB00012_BAIRRO
        END ClienteBairro,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_CIDADE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_CIDADE
            ELSE ENDCLI.TB00012_CIDADE
        END ClienteCidade,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_ESTADO
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_ESTADO
            ELSE ENDCLI.TB00012_ESTADO
        END ClienteEstado,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_CEP
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_CEP
            ELSE ENDCLI.TB00012_CEP
        END ClienteCep,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_FONE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_FONE
            ELSE ENDCLI.TB00012_FONE
        END ClienteFone,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_CONTATO
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_CONTATO
            ELSE ENDCLI.TB00012_CONTATO
        END ClienteContato,
        CASE
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_NUMSERIE)), '') IS NOT NULL THEN LOCEQUIP.TB02112_EMAIL
            WHEN NULLIF(LTRIM(RTRIM(H.{$p}_CODSITE)), '') IS NOT NULL THEN SITE.TB02176_EMAIL
            ELSE ENDCLI.TB00012_EMAIL
        END ClienteEmail,
        EMP.TB01007_NOME EmpresaNome,
        EMP.TB01007_CNPJ EmpresaCnpj,
        ENDEMP.TB00012_END EmpresaEndereco,
        ENDEMP.TB00012_NUM EmpresaNumero,
        ENDEMP.TB00012_BAIRRO EmpresaBairro,
        ENDEMP.TB00012_CIDADE EmpresaCidade,
        ENDEMP.TB00012_ESTADO EmpresaEstado,
        ENDEMP.TB00012_CEP EmpresaCep,
        ENDEMP.TB00012_FONE EmpresaFone,
        TEC.TB01024_NOME TecnicoNome,
        VEN.TB01006_NOME VendedorNome,
        OPE.TB01022_NOME OperacaoNome,
        STA.TB01021_NOME StatusNome,
        CLA.TB01068_NOME ClassificacaoNome
    FROM {$tabela} H
    LEFT JOIN TB01008 CLI ON CLI.TB01008_CODIGO = H.{$p}_CODCLI
    LEFT JOIN TB00012 ENDCLI ON ENDCLI.TB00012_CODIGO = CLI.TB01008_CODIGO AND ENDCLI.TB00012_TABELA = 'TB01008' AND ENDCLI.TB00012_TIPO = '01'
    LEFT JOIN TB01007 EMP ON EMP.TB01007_CODIGO = H.{$p}_CODEMP
    LEFT JOIN TB00012 ENDEMP ON ENDEMP.TB00012_CODIGO = EMP.TB01007_CODIGO AND ENDEMP.TB00012_TABELA = 'TB01007' AND ENDEMP.TB00012_TIPO = '01'
    LEFT JOIN TB01024 TEC ON TEC.TB01024_CODIGO = H.{$p}_CODTEC
    LEFT JOIN TB01006 VEN ON VEN.TB01006_CODIGO = H.{$p}_VEND
    LEFT JOIN TB01022 OPE ON OPE.TB01022_CODIGO = H.{$p}_TIPODESC
    LEFT JOIN TB01021 STA ON STA.TB01021_CODIGO = H.{$p}_STATUS
    LEFT JOIN TB01068 CLA ON CLA.TB01068_CODIGO = H.{$p}_CLATENDE
    LEFT JOIN TB02054 EQUIP ON EQUIP.TB02054_NUMSERIE = H.{$p}_NUMSERIE
        AND EQUIP.TB02054_CODEMP = H.{$p}_CODEMP
        AND EXISTS (
            SELECT 1
            FROM {$tabelaItens} IE
            WHERE IE.{$pi}_CODEMP = H.{$p}_CODEMP
              AND IE.{$pi}_CODIGO = H.{$p}_CODIGO
              AND IE.{$pi}_PRODUTO = EQUIP.TB02054_PRODUTO
        )
    LEFT JOIN TB01010 PRODEQUIP ON PRODEQUIP.TB01010_CODIGO = EQUIP.TB02054_PRODUTO
    LEFT JOIN TB02112 LOCEQUIP ON LOCEQUIP.TB02112_NUMSERIE = H.{$p}_NUMSERIE
        AND LOCEQUIP.TB02112_CODIGO = H.{$p}_CONTRATO
        AND LOCEQUIP.TB02112_SITUACAO = 'A'
    LEFT JOIN TB02176 SITE ON SITE.TB02176_CODIGO = H.{$p}_CODSITE
    {$joinRoteirizacao}
    {$where}";
}

function consultarDocumentos($conn, $filtros)
{
    if ($filtros['data_inicio'] > $filtros['data_fim']) {
        throw new RuntimeException('A data inicial do período não pode ser maior que a data final.');
    }

    $parametrosOrcamento = array();
    $parametrosVenda = array();
    $orcamentos = montarConsultaDocumento(configuracaoDocumento('orcamento'), $filtros, $parametrosOrcamento);
    $vendas = montarConsultaDocumento(configuracaoDocumento('venda'), $filtros, $parametrosVenda);
    $sql = "SELECT * FROM ({$orcamentos} UNION ALL {$vendas}) Documentos ORDER BY DataCadastro DESC, Codigo DESC";
    $parametros = array_merge($parametrosOrcamento, $parametrosVenda);

    return consultarLista($conn, $sql, $parametros, 'Consulta unificada de orçamentos e vendas');
}

function consultarItensDocumento($conn, $tipo, $empresa, $codigo)
{
    $cfg = configuracaoDocumento($tipo);
    $tabela = $cfg['itens'];
    $p = $cfg['prefixoItem'];
    $sql = "SELECT
        I.{$p}_PRODUTO ProdutoCodigo,
        I.{$p}_QTPROD Quantidade,
        P.TB01010_REFERENCIA Referencia,
        P.TB01010_NOME ProdutoNome,
        P.TB01010_UNPROD Unidade,
        P.TB01010_LOCPPROD LocalEstoque
    FROM {$tabela} I
    LEFT JOIN TB01010 P ON P.TB01010_CODIGO = I.{$p}_PRODUTO
    WHERE I.{$p}_CODEMP = ? AND I.{$p}_CODIGO = ?
    ORDER BY I.{$p}_DTCAD, I.{$p}_PRODUTO";

    return consultarLista($conn, $sql, array($empresa, $codigo), 'Consulta dos itens do documento ' . $codigo);
}

