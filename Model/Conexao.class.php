<?php

// Defina uma constante para indicar que a chamada é via API
if (!defined('IS_API_CALL')) {
    define('IS_API_CALL', false);
}

class Conexao
{
    private $host;
    private $dbname;
    private $user;
    private $password;
    private $link = null;

    // Conexão PDO compartilhada durante o ciclo de vida da requisição HTTP
    // Evita múltiplos handshakes TCP/MySQL quando vários Models executam consultas
    private static $conexaoCompartilhada = null;
    private static $chaveConexaoAtiva = null;
    private static $usuarioAuditoriaAtual = null;

    // Detecta automaticamente o ambiente (local ou online)
    private function ambiente()
    {
        // detecção de ambiente de desenvolvimento (localhost, Docker ou APP_ENV=development)
        $appEnv = getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '');
        if (
            $appEnv === 'development' ||
            !isset($_SERVER['SERVER_NAME']) ||
            in_array($_SERVER['SERVER_NAME'], ['localhost', '127.0.0.1', 'sgha_app'])
        ) {
            return 'local';
        } else {
            return 'online';
        }
    }

    // Carrega automaticamente o arquivo .env da raiz caso as variáveis ainda não tenham sido carregadas
    private function carregarEnvSeNecessario()
    {
        if (getenv('DB_HOST') !== false || getenv('DB_USER') !== false || !empty($_ENV['DB_HOST'])) {
            return;
        }
        $caminhoEnv = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        if (!file_exists($caminhoEnv)) {
            return;
        }
        $env = @parse_ini_file($caminhoEnv, false, INI_SCANNER_RAW);
        if (!is_array($env)) {
            return;
        }
        foreach ($env as $key => $value) {
            $value = trim((string)$value, "\"'");
            if (getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }

    // Configuração de Conexao com base no Servidor detectado
    private function configurarBanco()
    {
        $this->carregarEnvSeNecessario();
        $ambiente = $this->ambiente();
        // local {Ambiente de Teste}
        if ($ambiente === 'local') {
            $this->host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '');
            $this->dbname = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? '');
            $this->user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? '');
            $this->password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($_ENV['DB_PASS'] ?? '');
        } else {
            // Online {Ambiente de Produção}
            $this->host = getenv('DB_HOSTProduction') ?: ($_ENV['DB_HOSTProduction'] ?? (getenv('DB_HOSTPRoduction') ?: ($_ENV['DB_HOSTPRoduction'] ?? '')));
            $this->dbname = getenv('DB_NAMEProduction') ?: ($_ENV['DB_NAMEProduction'] ?? '');
            $this->user = getenv('DB_USERProduction') ?: ($_ENV['DB_USERProduction'] ?? '');
            $this->password = getenv('DB_PASSProduction') !== false ? getenv('DB_PASSProduction') : ($_ENV['DB_PASSProduction'] ?? '');
        }
    }

    // Método principal de conexão (reutiliza a instância PDO na mesma requisição)
    public function conectarBanco()
    {
        try {
            // Configura banco conforme ambiente
            $this->configurarBanco();

            // Só inicia sessão se ainda não houver dados carregados e os cabeçalhos não tiverem sido enviados
            // (Evita reabrir e travar o arquivo de sessão após session_write_close() em requisições AJAX somente leitura)
            if (session_status() === PHP_SESSION_NONE && !isset($_SESSION) && !headers_sent()) {
                session_start();
            }

            $chaveAtual = $this->host . '|' . $this->dbname . '|' . $this->user;

            // Reutiliza conexão já estabelecida nesta requisição se os parâmetros forem idênticos
            if (self::$conexaoCompartilhada instanceof PDO && self::$chaveConexaoAtiva === $chaveAtual) {
                $this->link = self::$conexaoCompartilhada;
            } else {
                // Cria conexão PDO única para a requisição
                $this->link = new PDO(
                    "mysql:host={$this->host};dbname={$this->dbname};charset=utf8mb4",
                    $this->user,
                    $this->password,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]
                );
                self::$conexaoCompartilhada = $this->link;
                self::$chaveConexaoAtiva = $chaveAtual;
                self::$usuarioAuditoriaAtual = null;
            }

            // Se houver usuário logado na sessão, define o usuário de auditoria apenas quando necessário
            $idUsuarioSessao = !empty($_SESSION['id_usuario']) ? (int)$_SESSION['id_usuario'] : null;
            if ($idUsuarioSessao !== null && self::$usuarioAuditoriaAtual !== $idUsuarioSessao) {
                $stmt = $this->link->prepare("SELECT SETAR_USUARIO(:id_usuario)");
                $stmt->bindValue(':id_usuario', $idUsuarioSessao, PDO::PARAM_INT);
                $stmt->execute();
                self::$usuarioAuditoriaAtual = $idUsuarioSessao;
            }

            return $this->link;
        } catch (PDOException $e) {
            error_log("Erro ao conectar ao banco de dados ({$this->dbname}): " . $e->getMessage());
            if (!defined('IS_API_CALL') || IS_API_CALL !== true) {
                print "Erro ao conectar ao banco de dados: " . $e->getMessage();
            }
            return false;
        }
    }
}
