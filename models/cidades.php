<?php
header('Content-Type: application/json; charset=utf-8');
include_once dirname(__DIR__) . '/config/database.php';
include_once __DIR__ . '/autenticacao.php';
include_once dirname(__DIR__) . '/models/dados.php';

exigirLogin($conn);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(array('erro' => 'Método não permitido.'));
    exit;
}

$estado = isset($_POST['estado']) ? trim($_POST['estado']) : '';
try {
    $linhas = carregarCidades($conn, $estado);
    $cidades = array();
    foreach ($linhas as $linha)
        $cidades[] = $linha['Cidade'];
    echo json_encode($cidades, JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(array('erro' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}

