<?php

function lerFiltros($fonte)
{
    $tipo = isset($fonte['tipo']) && $fonte['tipo'] === 'venda' ? 'venda' : 'orcamento';
    $fuso = new DateTimeZone('America/Sao_Paulo');
    $hoje = new DateTimeImmutable('today', $fuso);
    $inicioPadrao = $hoje->sub(new DateInterval('P60D'))->format('Y-m-d');
    $fimPadrao = $hoje->format('Y-m-d');
    $dataInicio = isset($fonte['data_inicio']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fonte['data_inicio']) ? $fonte['data_inicio'] : $inicioPadrao;
    $dataFim = isset($fonte['data_fim']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fonte['data_fim']) ? $fonte['data_fim'] : $fimPadrao;
    return array(
        'tipo' => $tipo,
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
        "SELECT DISTINCT TB00012_CIDADE Cidade FROM TB00012 WHERE TB00012_TABELA = 'TB01008' AND TB00012_TIPO = '01' AND TB00012_ESTADO = ? AND NULLIF(LTRIM(RTRIM(TB00012_CIDADE)), '') IS NOT NULL ORDER BY TB00012_CIDADE",
        array($estado),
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

function consultarDocumentos($conn, $filtros)
{
    $cfg = configuracaoDocumento($filtros['tipo']);
    $tabela = $cfg['cabecalho'];
    $p = $cfg['prefixo'];
    $condicoes = array();
    $parametros = array();

    if ($filtros['data_inicio'] > $filtros['data_fim']) {
        throw new RuntimeException('A data inicial do período não pode ser maior que a data final.');
    }

    $condicoes[] = "H.{$p}_DTCAD >= ?";
    $parametros[] = $filtros['data_inicio'] . ' 00:00:00';
    $condicoes[] = "H.{$p}_DTCAD < DATEADD(DAY, 1, CAST(? AS date))";
    $parametros[] = $filtros['data_fim'];

    if ($filtros['empresa'] !== '') {
        $condicoes[] = "H.{$p}_CODEMP = ?";
        $parametros[] = $filtros['empresa'];
    }
    if ($filtros['classificacao'] !== '') {
        $condicoes[] = "H.{$p}_CLATENDE = ?";
        $parametros[] = $filtros['classificacao'];
    }
    if ($filtros['operacao'] !== '') {
        $condicoes[] = "H.{$p}_TIPODESC = ?";
        $parametros[] = $filtros['operacao'];
    }
    if ($filtros['status'] !== '') {
        $condicoes[] = "H.{$p}_STATUS = ?";
        $parametros[] = $filtros['status'];
    }
    if ($filtros['cidade'] !== '') {
        $condicoes[] = 'ENDCLI.TB00012_CIDADE = ?';
        $parametros[] = $filtros['cidade'];
    }
    if ($filtros['estado'] !== '') {
        $condicoes[] = 'ENDCLI.TB00012_ESTADO = ?';
        $parametros[] = $filtros['estado'];
    }

    $where = $condicoes ? 'WHERE ' . implode(' AND ', $condicoes) : '';
    $sql = "SELECT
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
        H.{$p}_NTFISC NotaFiscal,
        H.{$p}_OBS Observacoes,
        H.{$p}_OBSADD ObservacoesAdicionais,
        H.{$p}_TIPODESC OperacaoCodigo,
        H.{$p}_STATUS StatusCodigo,
        H.{$p}_VEND VendedorCodigo,
        H.{$p}_QTDE QuantidadeCabecalho,
        COALESCE(H.{$p}_CONTTOTAL, 0) ContadorTotal,
        COALESCE(H.{$p}_CONTPB, 0) ContadorPB,
        COALESCE(H.{$p}_CONTCOLOR, 0) ContadorColor,
        H.{$p}_CLATENDE ClassificacaoCodigo,
        CLI.TB01008_NOME ClienteNome,
        CLI.TB01008_FANTASIA ClienteFantasia,
        CLI.TB01008_CNPJ ClienteCnpj,
        CLI.TB01008_CPF ClienteCpf,
        CLI.TB01008_INSCEST ClienteInscricaoEstadual,
        ENDCLI.TB00012_END ClienteEndereco,
        ENDCLI.TB00012_NUM ClienteNumero,
        ENDCLI.TB00012_COMP ClienteComplemento,
        ENDCLI.TB00012_BAIRRO ClienteBairro,
        ENDCLI.TB00012_CIDADE ClienteCidade,
        ENDCLI.TB00012_ESTADO ClienteEstado,
        ENDCLI.TB00012_CEP ClienteCep,
        ENDCLI.TB00012_FONE ClienteFone,
        ENDCLI.TB00012_CONTATO ClienteContato,
        ENDCLI.TB00012_EMAIL ClienteEmail,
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
    {$where}
    ORDER BY H.{$p}_DATA DESC, H.{$p}_CODIGO DESC";

    return consultarLista($conn, $sql, $parametros, 'Consulta de ' . strtolower($cfg['rotulo']));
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

