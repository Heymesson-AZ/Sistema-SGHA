<?php
// ============================================================================
// HELPER DE AUTENTICAÇÃO JWT PARA AS APIS (api_app)
// Centraliza a verificação do token Bearer para evitar duplicação entre
// apiCliente.php e apiPedido.php.
// ============================================================================

use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;
use \Firebase\JWT\ExpiredException;

/**
 * Função para verificar o Token JWT presente no cabeçalho Authorization.
 *
 * @param array  $headers Cabeçalhos HTTP da requisição
 * @param string $chave   Chave secreta lida do ambiente (.env)
 * @return array|false    Retorna o payload 'data' do usuário se válido, ou false se inválido/ausente
 */
function verificarTokenJWT(array $headers, string $chave)
{
    $headersLower = array_change_key_case($headers, CASE_LOWER);
    if (!isset($headersLower['authorization'])) {
        return false;
    }

    $token = null;
    if (preg_match('/Bearer\s(\S+)/', $headersLower['authorization'], $matches)) {
        $token = $matches[1];
    }

    if (!$token) {
        return false;
    }

    try {
        // Usa a $chave (vinda do .env) para decodificar
        $decoded = JWT::decode($token, new Key($chave, 'HS256'));
        return (array) $decoded->data;
    } catch (ExpiredException $e) {
        http_response_code(401);
        echo json_encode(['sucesso' => false, 'erro' => 'Token expirado. Por favor, faça login novamente.']);
        exit;
    } catch (Exception $e) {
        // Token inválido (assinatura errada, formato corrompido, etc.)
        error_log("Erro de validação JWT: " . $e->getMessage());
        return false;
    }
}
