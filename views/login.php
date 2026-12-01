<!DOCTYPE html>
<html lang="pt-br">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Controle de Requisições</title>
  <link rel="icon" type="image/png" href="../img/icon.png">
  <link rel="stylesheet" href="../assets/css/EstiloLogin.css">
</head>

<body>
  <div id="loadingOverlay" class="loading-overlay" role="status" aria-live="polite" aria-hidden="true">
    <div class="loading-box">
      <div class="spinner"></div><strong>Entrando...</strong><small>Aguarde um momento</small>
    </div>
  </div>
  <main class="login-wrapper">
    <section class="login-card">
      <img src="../img/logo.png" class="login-logo" alt="Logo">
      <h1>Controle de Requisições</h1>
      <form action="../models/loginExec.php" method="post" id="loginForm">
        <label for="login">Usuário</label>
        <input type="text" id="login" name="login" autocomplete="username" required autofocus>
        <label for="password">Senha</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="submit">Entrar</button>
      </form>
    </section>
  </main>
  <script>
    document.getElementById('loginForm').addEventListener('submit', function () {
      document.getElementById('loadingOverlay').classList.add('is-visible');
    });
    window.addEventListener('pageshow', function () {
      document.getElementById('loadingOverlay').classList.remove('is-visible');
    });
  </script>
</body>

</html>