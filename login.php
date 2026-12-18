<?php
// Quando acessado diretamente via GET, redireciona automaticamente se já houver sessão ativa
// ou cookie válido de "Manter logado" (evita interferir quando incluído por index.php após erro).
if (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__) &&
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['usuario']) && isset($_SESSION['perfil'])) {
        header('Location: index.php?principal');
        exit();
    }
    if (!empty($_COOKIE['sgha_manter_logado'])) {
        if (file_exists(__DIR__ . '/.env')) {
            $envBoot = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW) ?: [];
            foreach ($envBoot as $k => $v) {
                $v = trim($v, "\"'");
                if (getenv($k) === false) {
                    putenv("$k=$v");
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                }
            }
        }
        if (file_exists(__DIR__ . '/vendor/autoload.php')) {
            require_once __DIR__ . '/vendor/autoload.php';
        }
        include_once __DIR__ . '/autoload.php';
        $controllerAutoLogin = new Controller();
        if ($controllerAutoLogin->tentarLoginPorCookie()) {
            header('Location: index.php?principal');
            exit();
        }
    }
}

$recaptchaEnabledEnv = getenv('RECAPTCHA_ENABLED');
if ($recaptchaEnabledEnv === false && file_exists(__DIR__ . '/.env')) {
    $envLocal = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW) ?: [];
    $recaptchaEnabledEnv = isset($envLocal['RECAPTCHA_ENABLED']) ? trim($envLocal['RECAPTCHA_ENABLED'], "\"'") : 'false';
}
$recaptchaAtivo = filter_var($recaptchaEnabledEnv ?: 'false', FILTER_VALIDATE_BOOLEAN);
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sistema SGHA - Login</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css" rel="stylesheet" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="icon" type="image/png" href="assets/img/favicon.png" />
  <link rel="apple-touch-icon" href="assets/img/favicon.png" />
  <link rel="stylesheet" href="assets/css/style.css" />
  <link rel="stylesheet" href="assets/css/modal.css" />
</head>

<body>
  <div class="container-principal d-flex flex-column min-vh-100">
    <main class="flex-grow-1 d-flex flex-column align-items-center justify-content-center text-center px-3 py-4">

      <img src="assets/img/logo.jpg" alt="Logo Sistema SGHA" class="tam_img rounded-circle shadow mb-3" />
      <h4 class="fw-bold text-white mb-1">Sistema SGHA</h4>
      <p class="text-white-50 small mb-0">Acesse com suas credenciais para continuar</p>

      <div class="card login-card shadow-lg p-4 p-sm-5 border-0 mt-4" style="max-width: 460px; width: 100%;">

        <form action="index.php" method="POST" autocomplete="off" id="loginForm" class="needs-validation" novalidate>

          <div class="mb-3 text-start">
            <label for="cpf" class="form-label">Usuário</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="fas fa-user text-primary"></i></span>
              <input type="text"
                id="cpf"
                name="cpf"
                class="form-control"
                placeholder="Digite seu usuário (CPF)"
                required
                pattern="\d{3}\.\d{3}\.\d{3}-\d{2}"
                title="Digite os 11 números do CPF" />
              <div class="invalid-feedback">
                Por favor, digite um CPF válido.
              </div>
            </div>
          </div>

          <div class="mb-3 text-start">
            <label for="senha" class="form-label">Senha</label>
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="fas fa-lock text-primary"></i></span>
              <input type="password"
                id="senha"
                name="senha"
                class="form-control"
                placeholder="Digite sua senha"
                required
                autocomplete="current-password" />
              <button type="button" class="input-group-text bg-white border-start-0" onclick="toggleSenha()" aria-label="Mostrar ou ocultar senha">
                <i class="fas fa-eye text-secondary" id="toggleSenhaIcon"></i>
              </button>
              <div class="invalid-feedback">
                Por favor, informe sua senha.
              </div>
            </div>
          </div>

          <!-- Opção Manter logado + link de recuperação de senha -->
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 text-start">
            <div class="form-check form-switch mb-0" title="Mantém sua sessão ativa neste navegador por até 30 dias">
              <input class="form-check-input" type="checkbox" role="switch" id="manter_logado" name="manter_logado" value="1">
              <label class="form-check-label small text-secondary fw-medium" for="manter_logado">Manter logado</label>
            </div>
            <a href="recuperarSenha.php" class="text-decoration-none small text-muted link-primary">
              <i class="fas fa-key me-1"></i>Esqueci minha senha
            </a>
          </div>

          <?php if ($recaptchaAtivo): ?>
          <div class="mb-3 d-flex justify-content-center">
            <div class="g-recaptcha" data-sitekey="6LdgIPwrAAAAALE8-aI4jtCwV49iNjYmaHBHI8wq"></div>
          </div>

          <div id="recaptchaError" class="text-danger small mb-3" style="display: none;">
            Por favor, marque a caixa "Não sou um robô".
          </div>
          <?php endif; ?>

          <div class="d-grid gap-2">
            <button type="submit" name="login" class="btn btn-primary w-100 rounded-pill">
              <i class="fas fa-sign-in-alt me-2"></i>Entrar
            </button>
          </div>

        </form>
      </div>
    </main>

    <!-- Rodapé -->
    <footer class="text-center text-muted small py-2">
      <p class="mb-1">&copy; <?= date('Y') ?> Sistema SGHA.</p>
      <p class="mb-0">
        Desenvolvido por
        <a href="https://github.com/Heymesson-AZ" target="_blank" rel="noopener noreferrer" class="text-decoration-none fw-semibold text-primary">
          <i class="fab fa-github me-1"></i>Heymesson Azevêdo
        </a>
      </p>
    </footer>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
  <?php if ($recaptchaAtivo): ?>
  <script src="https://www.google.com/recaptcha/api.js" async defer></script>
  <?php endif; ?>
  <script src="assets/js/utils.js"></script>
  <script src="assets/js/login.js"></script>
</body>

</html>
