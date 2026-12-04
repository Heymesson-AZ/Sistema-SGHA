<?php
/**
 * ============================================================================
 * BENCHMARK DE CONSULTAS MYSQL — SISTEMA SGHA
 * ============================================================================
 * Mede o tempo médio (ms) das principais consultas de listagem, dashboard e
 * buscas dinâmicas (autocomplete) diretamente no banco configurado no .env.
 *
 * Uso: php scripts/benchmark-db.php
 * ============================================================================
 */

declare(strict_types=1);

chdir(dirname(__DIR__));
if (file_exists('vendor/autoload.php')) {
    require_once 'vendor/autoload.php';
    if (class_exists('Dotenv\\Dotenv') && file_exists('.env')) {
        Dotenv\Dotenv::createImmutable(getcwd())->safeLoad();
    }
}
require_once 'autoload.php';

$rodadas = 5;

echo "============================================================" . PHP_EOL;
echo "  BENCHMARK DE CONSULTAS MYSQL — SISTEMA SGHA ({$rodadas} rodadas)" . PHP_EOL;
echo "============================================================" . PHP_EOL;

$cliente = new Cliente();
$produto = new Produto();
$fornecedor = new Fornecedor();
$usuario = new Usuario();
$perfil = new Perfil();
$forma = new FormaPagamento();
$pedido = new Pedido();
$anoAtual = (int)date('Y');

$consultas = [
    'Cliente::consultarClientePedido (autocomplete)' => fn() => $cliente->consultarClientePedido('a'),
    'Produto::consultarProdutoDinamico (autocomplete)' => fn() => $produto->consultarProdutoDinamico('a'),
    'Fornecedor::consultarFornecedorDinamico (autocomplete)' => fn() => $fornecedor->consultarFornecedorDinamico('a'),
    'Usuario::consultarUsuarioDinamico (autocomplete)' => fn() => $usuario->consultarUsuarioDinamico('a'),
    'Perfil::consultarPerfilDinamico (autocomplete)' => fn() => $perfil->consultarPerfilDinamico('a'),
    'FormaPagamento::consultarFormaPagamentoDinamico' => fn() => $forma->consultarFormaPagamentoDinamico('a'),
    'Pedido::consultarNumeroPedidoDinamico' => fn() => $pedido->consultarNumeroPedidoDinamico('1'),
    'Pedido::consultarPedido (1º lote LIMIT 20)' => fn() => $pedido->consultarPedido(null, null, null, null, null, null, 20, 0),
    'Cliente::consultarCliente (1º lote LIMIT 20)' => fn() => $cliente->consultarCliente('', '', '', 20, 0),
    'Produto::consultarProduto (1º lote LIMIT 20)' => fn() => $produto->consultarProduto('', '', '', '', 20, 0),
    'Pedido::pedidosPorStatus (relatório)' => fn() => $pedido->pedidosPorStatus(null, null, null),
    'Pedido::pedidosPendentesOuAguardando (notif.)' => fn() => $pedido->pedidosPendentesOuAguardando(),
    'Produto::produtosAbaixoDoMinimo (notif.)' => fn() => $produto->produtosAbaixoDoMinimo(),
    'Pedido::faturamentoMensal (dashboard)' => fn() => $pedido->faturamentoMensal($anoAtual),
    'Pedido::produtosMaisVendidos (dashboard)' => fn() => $pedido->produtosMaisVendidos(10),
];

$totalGeralMs = 0.0;

foreach ($consultas as $nome => $fn) {
    // Aquecimento (warm-up) da conexão e cache de query
    $fn();

    $tempos = [];
    for ($i = 0; $i < $rodadas; $i++) {
        $ini = microtime(true);
        $fn();
        $tempos[] = (microtime(true) - $ini) * 1000;
    }

    $media = array_sum($tempos) / count($tempos);
    $min = min($tempos);
    $max = max($tempos);
    $totalGeralMs += $media;

    printf(
        "  %-56s | média: %6.2f ms (min %.2f / max %.2f)\n",
        $nome,
        $media,
        $min,
        $max
    );
}

echo "------------------------------------------------------------" . PHP_EOL;
printf("  Soma das médias (%d consultas): %.2f ms\n", count($consultas), $totalGeralMs);
echo "============================================================" . PHP_EOL;
