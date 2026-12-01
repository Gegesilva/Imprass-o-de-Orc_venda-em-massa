<?php
session_start();
include_once dirname(__DIR__) . '/config/database.php';

$login = isset($_POST['login']) ? trim($_POST['login']) : '';
$senha = isset($_POST['password']) ? (string) $_POST['password'] : '';

$stmt = sqlsrv_query(
    $conn,
    'SELECT TB01066_USUARIO Usuario, TB01066_SENHA Senha FROM TB01066 WHERE TB01066_USUARIO = ? AND TB01066_SENHA = ?',
    array($login, $senha)
);
if ($stmt === false) {
    die('<pre>' . htmlspecialchars(exibirErroSql('Login'), ENT_QUOTES, 'UTF-8') . '</pre>');
}

$usuario = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
if (!$usuario) {
    echo "<script>alert('Usuário e/ou senha inválidos!');location.href='../views/login.php';</script>";
    exit;
}

session_regenerate_id(true);
$_SESSION['login'] = $usuario['Usuario'];
$_SESSION['password'] = $usuario['Senha'];
header('Location: ../views/index.php');
exit;

