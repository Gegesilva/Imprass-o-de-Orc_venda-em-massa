<?php
function exigirLogin($conn)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $login = isset($_SESSION['login']) ? $_SESSION['login'] : '';
    $senha = isset($_SESSION['password']) ? $_SESSION['password'] : '';
    if ($login === '' || $senha === '') {
        header('Location: ../views/login.php');
        exit;
    }

    $stmt = sqlsrv_query(
        $conn,
        'SELECT TB01066_USUARIO Usuario FROM TB01066 WHERE TB01066_USUARIO = ? AND TB01066_SENHA = ?',
        array($login, $senha)
    );
    if ($stmt === false) {
        die('<pre>' . htmlspecialchars(exibirErroSql('Validação do usuário'), ENT_QUOTES, 'UTF-8') . '</pre>');
    }

    $usuario = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    if (!$usuario) {
        $_SESSION = array();
        header('Location: ../views/login.php');
        exit;
    }

    return $usuario['Usuario'];
}

