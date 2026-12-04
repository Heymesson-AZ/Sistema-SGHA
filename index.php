<?php
session_start();

// Carregamento do autoload do Composer
require __DIR__ . '/vendor/autoload.php';
// Seu autoload personalizado
include_once "autoload.php";

// Carregamento manual do .env (sem sobrescrever variáveis já definidas no ambiente/Docker)
if (file_exists(__DIR__ . '/.env')) {
    $env = parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW) ?: [];
    foreach ($env as $key => $value) {
        $value = trim($value, "\"'");
        if (getenv($key) === false) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

// Configuração de exibição de erros
if (getenv('APP_ENV') === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
}

// --- INSTANCIA O CONTROLLER NO INÍCIO ---
$objController = new Controller();


// 1. Controle do reCAPTCHA (temporariamente desativado para testes; defina RECAPTCHA_ENABLED=true no .env para reativar)
$recaptchaAtivo = filter_var(getenv('RECAPTCHA_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$recaptchaSecret = getenv('RECAPTCHA_SECRET_KEY');
if ($recaptchaAtivo && !$recaptchaSecret) {
    $objController->mostrarMensagemErro("Erro: Chave secreta do reCAPTCHA não configurada no ambiente.");
    exit();
}
// 2. Função para validar o reCAPTCHA
function validarRecaptcha($secret, $controller, $paginaRetorno = 'login.php', $ativo = true) {
    if (!$ativo) {
        return;
    }
    if (isset($_POST['g-recaptcha-response']) && !empty($_POST['g-recaptcha-response'])) {
        $gRecaptchaResponse = $_POST['g-recaptcha-response'];
        $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';
        $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';

        $data = [
            'secret'   => $secret,
            'response' => $gRecaptchaResponse,
            'remoteip' => $remoteIp
        ];
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data),
                'timeout' => 10
            ]
        ];
        $context  = stream_context_create($options);
        $response = @file_get_contents($verifyUrl, false, $context);
        $responseData = $response ? json_decode($response) : null;

        if (!$responseData || empty($responseData->success)) {
            $controller->mostrarMensagemErro("Erro: Falha na verificação do reCAPTCHA. Tente novamente.");
            include_once $paginaRetorno;
            exit();
        }
    } else {
        $controller->mostrarMensagemErro("Por favor, marque a caixa 'Não sou um robô'");
        include_once $paginaRetorno;
        exit();
    }
}
// --- Fim da função de validação ---


// --- ROTAS DE AÇÃO (POST) ---

// 1. Recuperar senha
if (isset($_POST['recuperar_senha'])) {

    // MUDANÇA: Chamar a validação do reCAPTCHA aqui
    validarRecaptcha($recaptchaSecret, $objController, 'recuperarSenha.php', $recaptchaAtivo);
    // O script só continua se o reCAPTCHA for válido
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $objController->mostrarMensagemErro("Erro: Formato de e-mail inválido.");
        include_once 'recuperarSenha.php';
        exit();
    }
    $objController->recuperarSenha($email);
    exit();
}


// 2. Login do usuário
if (isset($_POST['login'])) {
    validarRecaptcha($recaptchaSecret, $objController, 'login.php', $recaptchaAtivo);
    // O script só chega aqui se o reCAPTCHA for válido.
    $cpf = isset($_POST['cpf']) ? trim($_POST['cpf']) : '';
    $senha = isset($_POST['senha']) ? trim($_POST['senha']) : '';

    if (empty($cpf) || empty($senha)) {
        $objController->mostrarMensagemErro("Erro: CPF e Senha são obrigatórios.");
        include_once 'login.php';
        exit();
    }
    $cpfLimpo = preg_replace('/[^0-9]/', '', $cpf);
    if (strlen($cpfLimpo) != 11) {
        $objController->mostrarMensagemErro("Erro: Formato de CPF inválido.");
        include_once 'login.php';
        exit();
    }
    // Captura a opção "Manter logado" marcada na tela de login
    $manterLogado = !empty($_POST['manter_logado']);
    // Agora validamos o usuário
    $objController->validar($cpfLimpo, $senha, $manterLogado);
    exit();
}
// Roteamento principal
$objController->validarSessao();
include_once "router.php";