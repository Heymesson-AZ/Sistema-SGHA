<?php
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
    <title>Recuperar Senha - Sistema SGHA</title>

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
            <img src="assets/img/logo.jpg" alt="Logo Sistema SGHA" class="tam_img rounded-circle shadow" />
            <h4 class="fw-bold text-white mt-3 mb-1">Recuperar Senha - Sistema SGHA</h4>
            <p class="text-white-50 small mb-0">Informe seu e-mail cadastrado para receber uma nova senha</p>

            <div class="card login-card shadow-lg p-4 p-sm-5 border-0 mt-4" style="max-width: 440px; width: 100%;">

                <form action="index.php" method="POST" autocomplete="off" id="recoveryForm" class="needs-validation" novalidate>

                    <div class="mb-4 text-start">
                        <label for="email" class="form-label">E-mail</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="fas fa-envelope text-primary"></i></span>
                            <input type="email" id="email" name="email" class="form-control"
                                placeholder="Digite seu e-mail" required autocomplete="off" />
                            <div class="invalid-feedback">
                                Informe um endereço de e-mail válido.
                            </div>
                        </div>
                    </div>

                    <?php if ($recaptchaAtivo): ?>
                    <div class="mb-3 d-flex justify-content-center">
                        <div class="g-recaptcha" data-sitekey="6LdgIPwrAAAAALE8-aI4jtCwV49iNjYmaHBHI8wq"></div>
                    </div>

                    <div id="recaptchaError" class="text-danger small mb-3" style="display: none;">
                        Por favor, marque a caixa "Não sou um robô".
                    </div>
                    <?php endif; ?>

                    <button type="submit" name="recuperar_senha" class="btn btn-primary w-100 rounded-pill">
                        <i class="fas fa-paper-plane me-2"></i>Enviar e-mail de Recuperação
                    </button>

                    <div class="text-center mt-3">
                        <a href="login.php" class="text-decoration-none small text-muted link-primary">
                            <i class="fas fa-arrow-left me-1"></i>Voltar para login
                        </a>
                    </div>
                </form>
            </div>
        </main>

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
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

    <?php if ($recaptchaAtivo): ?>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php endif; ?>

    <script src="assets/js/utils.js"></script>
    <script src="assets/js/recuperar.js"></script>
</body>

</html>
