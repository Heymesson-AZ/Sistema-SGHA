<?php
/**
 * ============================================================================
 * SUÍTE DE TESTES AUTOMATIZADOS — SISTEMA SGHA
 * ============================================================================
 * Valida:
 *  1. Integridade da camada MVC, helpers e renderização padronizada de modais
 *  2. Respostas em tempo real de TODOS os endpoints de busca dinâmica (AJAX)
 *     conectados ao MySQL, medindo tempo de resposta e estrutura adaptativa
 *  3. Padronização visual (ausência de "SG3S" visível nas Views e ausência de
 *     dropdowns de autocomplete aninhados incorretamente dentro de .input-group)
 *
 * Uso: php scripts/testes-sistema.php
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

$passaram = 0;
$falharam = 0;

function afirmar(bool $condicao, string $descricao, string $detalhe = ''): void
{
    global $passaram, $falharam;
    if ($condicao) {
        $passaram++;
        echo "  [OK] {$descricao}" . ($detalhe !== '' ? " ({$detalhe})" : '') . PHP_EOL;
    } else {
        $falharam++;
        echo "  [FALHA] {$descricao}" . ($detalhe !== '' ? " -> {$detalhe}" : '') . PHP_EOL;
    }
}

echo "============================================================" . PHP_EOL;
echo "  TESTES AUTOMATIZADOS — SISTEMA SGHA" . PHP_EOL;
echo "============================================================" . PHP_EOL;

// ----------------------------------------------------------------------------
// 1. TESTES DE COMPONENTES E MODAIS DO CONTROLLER
// ----------------------------------------------------------------------------
echo PHP_EOL . "[1/4] Controller, Menu e Modais Padronizadas" . PHP_EOL;

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$_SESSION['id_usuario'] = 1;
$_SESSION['usuario'] = 'Teste SGHA';
$_SESSION['perfil'] = 'Administrador Master';

$controller = new Controller();

// Menu deve retornar HTML (não imprimir antes do <!DOCTYPE>) e conter "Sistema SGHA"
ob_start();
$menuHtml = $controller->menu();
$saidaInesperada = ob_get_clean();
afirmar($saidaInesperada === '', 'Controller::menu() não gera saída direta (evita HTML antes do DOCTYPE)');
afirmar(is_string($menuHtml) && strpos($menuHtml, 'Sistema SGHA') !== false, 'Navbar exibe o nome oficial "Sistema SGHA"');
afirmar(strpos($menuHtml, 'assets/img/logo.jpg') !== false, 'Navbar exibe a imagem oficial da logo (assets/img/logo.jpg)');
afirmar(strpos($menuHtml, 'index.php?sobre') !== false, 'Navbar possui link para a página Sobre o Sistema');
afirmar(is_file('assets/img/logo.jpg') && @getimagesize('assets/img/logo.jpg') !== false, 'Arquivo assets/img/logo.jpg existe e é uma imagem válida');
afirmar(is_file('assets/img/favicon.png') && @getimagesize('assets/img/favicon.png') !== false, 'Arquivo assets/img/favicon.png existe e é uma imagem válida');

// Modal de calendário padronizada
ob_start();
$controller->modalCalendario();
$calHtml = ob_get_clean();
afirmar(strpos($calHtml, 'sgha-modal') !== false && strpos($calHtml, 'modalCalendario') !== false, 'modalCalendario() renderiza estrutura padronizada .sgha-modal');

// Modal de mensagem (sucesso e erro)
ob_start();
$controller->mostrarMensagemSucesso('Operação concluída com sucesso');
$msgHtml = ob_get_clean();
afirmar(strpos($msgHtml, 'sgha-modal-header--success') !== false && strpos($msgHtml, 'Operação concluída com sucesso') !== false, 'mostrarMensagemSucesso() aplica cabeçalho semântico de sucesso');

ob_start();
$controller->mostrarMensagemErro('Falha simulada para teste');
$errHtml = ob_get_clean();
afirmar(strpos($errHtml, 'sgha-modal-header--danger') !== false && strpos($errHtml, 'Falha simulada para teste') !== false, 'mostrarMensagemErro() aplica cabeçalho semântico de erro');

// ----------------------------------------------------------------------------
// 2. TESTES EM TEMPO REAL DAS BUSCAS DINÂMICAS (AJAX -> MYSQL)
// ----------------------------------------------------------------------------
echo PHP_EOL . "[2/4] Buscas Dinâmicas em Tempo Real (AJAX + MySQL)" . PHP_EOL;

$dbDisponivel = false;
try {
    $pdoTeste = (new Conexao())->conectarBanco();
    $dbDisponivel = ($pdoTeste instanceof PDO);
    afirmar($dbDisponivel, 'Conexão PDO singleton ativa com o banco MySQL');
} catch (Throwable $e) {
    $dbDisponivel = false;
    afirmar(false, 'Conexão com o banco MySQL', $e->getMessage());
}

if ($dbDisponivel) {
    $buscasAjax = [
        'buscarCliente (termo amplo)' => fn() => $controller->buscarCliente('a'),
        'buscarProduto pedido (termo amplo)' => fn() => $controller->buscarProduto('a', 'pedido'),
        'buscarProduto relatorio (termo amplo)' => fn() => $controller->buscarProduto('a', 'relatorio'),
        'buscarProduto consulta (termo amplo)' => fn() => $controller->buscarProduto('a', 'consulta'),
        'buscarFornecedor (termo amplo)' => fn() => $controller->buscarFornecedor('a'),
        'buscarCorProduto (termo amplo)' => fn() => $controller->buscarCorProduto('a'),
        'buscarTipoProduto (termo amplo)' => fn() => $controller->buscarTipoProduto('a'),
        'buscarUsuarioDinamico (termo amplo)' => fn() => $controller->buscarUsuarioDinamico('a'),
        'buscarPerfilDinamico (termo amplo)' => fn() => $controller->buscarPerfilDinamico('a'),
        'buscarFormaPagamentoDinamico (termo amplo)' => fn() => $controller->buscarFormaPagamentoDinamico('a'),
        'buscarNumeroPedidoDinamico (termo amplo)' => fn() => $controller->buscarNumeroPedidoDinamico('1'),
    ];

    foreach ($buscasAjax as $rotulo => $fn) {
        $inicio = microtime(true);
        ob_start();
        $fn();
        $html = ob_get_clean();
        $ms = round((microtime(true) - $inicio) * 1000, 2);

        $temItemValido = strpos($html, 'sgha-ac-item') !== false || strpos($html, 'sgha-ac-empty') !== false;
        $semErroPhp = stripos($html, 'Warning') === false && stripos($html, 'Fatal error') === false && stripos($html, 'Notice') === false;
        afirmar($temItemValido && $semErroPhp, "AJAX {$rotulo} retorna HTML adaptativo válido", "{$ms} ms");
    }

    // Valida estado vazio (termo inexistente) em todas as buscas para garantir que não quebra layout
    $termoInexistente = '__SGHA_TERMO_INEXISTENTE_99999__';
    $buscasVazias = [
        'buscarCliente (vazio)' => fn() => $controller->buscarCliente($termoInexistente),
        'buscarProduto (vazio)' => fn() => $controller->buscarProduto($termoInexistente, 'consulta'),
        'buscarFornecedor (vazio)' => fn() => $controller->buscarFornecedor($termoInexistente),
        'buscarCorProduto (vazio)' => fn() => $controller->buscarCorProduto($termoInexistente),
        'buscarTipoProduto (vazio)' => fn() => $controller->buscarTipoProduto($termoInexistente),
        'buscarUsuarioDinamico (vazio)' => fn() => $controller->buscarUsuarioDinamico($termoInexistente),
        'buscarPerfilDinamico (vazio)' => fn() => $controller->buscarPerfilDinamico($termoInexistente),
        'buscarFormaPagamentoDinamico (vazio)' => fn() => $controller->buscarFormaPagamentoDinamico($termoInexistente),
        'buscarNumeroPedidoDinamico (vazio)' => fn() => $controller->buscarNumeroPedidoDinamico($termoInexistente),
    ];

    foreach ($buscasVazias as $rotulo => $fn) {
        ob_start();
        $fn();
        $html = ob_get_clean();
        afirmar(strpos($html, 'sgha-ac-empty') !== false, "Estado vazio padronizado em {$rotulo}");
    }

    // Valida consulta de pedidos corrigida (schema normalizado/snapshot + paginação por pedido)
    echo PHP_EOL . "[2.5/4] Consultas de Pedidos, Modais de Detalhes e Paginação (Carregar mais)" . PHP_EOL;

    $objPed = new Pedido();
    $totalPed = $objPed->contarPedidos();
    $lote1Ped = $objPed->consultarPedido(null, null, null, null, null, null, 20, 0);
    $lote2Ped = $objPed->consultarPedido(null, null, null, null, null, null, 20, 20);
    afirmar(is_array($lote1Ped) && count($lote1Ped) === min(20, $totalPed), "Pedido::consultarPedido() retorna 1º lote paginado sem erro SQL", count($lote1Ped) . " de {$totalPed}");
    if ($totalPed > 20) {
        afirmar(is_array($lote2Ped) && count($lote2Ped) > 0 && $lote1Ped[0]['id_pedido'] !== $lote2Ped[0]['id_pedido'], "Pedido::consultarPedido() 2º lote (OFFSET 20) traz pedidos distintos", count($lote2Ped) . " pedidos");
    }
    if (!empty($lote1Ped)) {
        $pedExemplo = $lote1Ped[0];
        $pedPorNum = $objPed->consultarPedido($pedExemplo['numero_pedido'], null, null, null, null);
        afirmar(is_array($pedPorNum) && count($pedPorNum) >= 1, "Pedido::consultarPedido() filtra por número do pedido corretamente");
        $pedPorStatus = $objPed->consultarPedido(null, null, $pedExemplo['status_pedido'], null, null);
        afirmar(is_array($pedPorStatus) && count($pedPorStatus) >= 1, "Pedido::consultarPedido() filtra por status corretamente");
        $pedPorCliNome = $objPed->consultarPedido(null, null, null, null, null, substr($pedExemplo['nome_fantasia'], 0, 4));
        afirmar(is_array($pedPorCliNome) && count($pedPorCliNome) >= 1, "Pedido::consultarPedido() filtra por nome parcial do cliente");

        // Modal de detalhes de pedido
        ob_start();
        $controller->modalDetalhesPedido([$pedExemplo]);
        $detPedHtml = ob_get_clean();
        afirmar(strpos($detPedHtml, 'sgha-detail-hero') !== false && strpos($detPedHtml, 'sgha-detail-section') !== false, "modalDetalhesPedido() renderiza novo layout organizado com hero e seções");
    }

    // Valida novas modais de detalhes (Cliente, Produto, Fornecedor)
    $cliAmostra = (new Cliente())->consultarCliente('', '', '', 1, 0);
    if (!empty($cliAmostra)) {
        ob_start();
        $controller->modalDetalhesCliente($cliAmostra);
        $detCliHtml = ob_get_clean();
        afirmar(strpos($detCliHtml, 'sgha-detail-hero') !== false && strpos($detCliHtml, 'sgha-detail-section') !== false, "modalDetalhesCliente() renderiza novo layout organizado");
    }

    $prodAmostra = (new Produto())->consultarProduto('', '', '', '', 1, 0);
    if (!empty($prodAmostra)) {
        ob_start();
        $controller->modalDetalhesProduto($prodAmostra);
        $detProdHtml = ob_get_clean();
        afirmar(strpos($detProdHtml, 'sgha-detail-hero') !== false && strpos($detProdHtml, 'sgha-product-img-frame') !== false, "modalDetalhesProduto() renderiza novo layout organizado");
    }

    $fornAmostra = (new Fornecedor())->consultarFornecedor(null, null, 1, 0);
    if (!empty($fornAmostra)) {
        ob_start();
        $controller->modalDetalhesFornecedor($fornAmostra);
        $detFornHtml = ob_get_clean();
        afirmar(strpos($detFornHtml, 'sgha-detail-hero') !== false && strpos($detFornHtml, 'sgha-detail-section') !== false, "modalDetalhesFornecedor() renderiza novo layout organizado");
    }

    // Valida endpoint AJAX carregarMaisConsulta() em múltiplas entidades
    foreach (['pedido', 'cliente', 'produto', 'fornecedor', 'cor', 'tipo_produto', 'forma_pagamento'] as $entidadePag) {
        $iniPag = microtime(true);
        ob_start();
        @$controller->carregarMaisConsulta($entidadePag, [], 20, 20, 'pedido');
        $jsonStr = ob_get_clean();
        $msPag = round((microtime(true) - $iniPag) * 1000, 2);
        $json = json_decode($jsonStr, true);
        afirmar(
            is_array($json) && !empty($json['ok']) && isset($json['rowsHtml'], $json['modalsHtml'], $json['total']),
            "AJAX carregarMaisConsulta('{$entidadePag}', offset=20) retorna lote JSON válido",
            ($json['carregadosLote'] ?? 0) . " itens / total " . ($json['total'] ?? 0) . " em {$msPag} ms"
        );
    }

    // Valida TODAS as consultas do Dashboard: ano vigente por padrão + filtro por anos anteriores
    echo PHP_EOL . "[2.8/4] Consultas de Gráficos e KPIs do Dashboard (Ano Vigente + Histórico)" . PHP_EOL;
    $anoAtual = (int)date('Y');
    $anosDisp = $objPed->listarAnosDisponiveisDashboard();
    afirmar(is_array($anosDisp) && in_array($anoAtual, $anosDisp, true) && $anosDisp[0] === $anoAtual, "Pedido::listarAnosDisponiveisDashboard() prioriza sempre o ano vigente no topo", implode(', ', $anosDisp));

    // Testa ano vigente sem erro SQL (mesmo se ainda não houver vendas no ano corrente)
    $kpisAtual = $objPed->resumoKpisDashboard($anoAtual);
    $recAtual = $objPed->pedidosRecentesDashboard(7, $anoAtual);
    afirmar(is_array($kpisAtual) && isset($kpisAtual['faturamento'], $kpisAtual['estoque_baixo']), "Dashboard no ano vigente ({$anoAtual}) responde sem erro SQL e sem misturar anos antigos");
    afirmar(is_array($recAtual) && $recAtual['historico'] === false, "pedidosRecentesDashboard() no ano vigente restringe-se aos últimos 7 dias reais");

    // Testa ano histórico com dados (se houver no banco, ex: 2025)
    $anoComDados = count($anosDisp) > 1 ? $anosDisp[1] : $anoAtual;
    $kpisHist = $objPed->resumoKpisDashboard($anoComDados);
    afirmar(is_array($kpisHist) && ($kpisHist['total_pedidos'] ?? 0) > 0, "Filtro por ano anterior ({$anoComDados}) retorna KPIs consolidados", "fat=R$ " . number_format((float)$kpisHist['faturamento'], 2, ',', '.') . " | ped=" . $kpisHist['total_pedidos']);

    $chartChecks = [
        'pedidosPorMes'           => $objPed->pedidosPorMes($anoComDados),
        'faturamentoELucroMensal' => $objPed->faturamentoELucroMensal($anoComDados),
        'distribuicaoStatus'      => $objPed->distribuicaoStatusPedidos($anoComDados),
        'estoquePorTipoProduto'   => $objPed->estoquePorTipoProduto(8),
        'produtosMaisVendidos'    => $objPed->produtosMaisVendidos(6, $anoComDados),
        'formasPagamento'         => $objPed->formasPagamentoMaisUsadas($anoComDados),
        'clientesQueMaisCompram'  => $objPed->clientesQueMaisCompraram($anoComDados, null, 6),
    ];
    foreach ($chartChecks as $nomeGraf => $resGraf) {
        afirmar(is_array($resGraf) && count($resGraf) > 0, "Dashboard query {$nomeGraf}({$anoComDados}) retorna dados válidos", count($resGraf) . " registros");
    }

    $recHist = $objPed->pedidosRecentesDashboard(7, $anoComDados);
    afirmar(is_array($recHist) && !empty($recHist['dados']), "pedidosRecentesDashboard() ao selecionar ano anterior ({$anoComDados}) exibe dias ativos daquele ano", count($recHist['dados']) . " dias");
}

// ----------------------------------------------------------------------------
// 3. VALIDAÇÃO DE IDENTIDADE VISUAL ("Sistema SGHA") NAS VIEWS
// ----------------------------------------------------------------------------
echo PHP_EOL . "[3/4] Identidade Visual (Sistema SGHA) e Ausência de SG3S Visível" . PHP_EOL;

$arquivosVisiveis = array_merge(
    glob('View/*.php') ?: [],
    ['login.php', 'recuperarSenha.php', 'README.md']
);

foreach ($arquivosVisiveis as $arquivo) {
    $conteudo = file_get_contents($arquivo) ?: '';
    $contemSg3s = stripos($conteudo, 'SG3S') !== false;
    afirmar(!$contemSg3s, "Sem referências antigas a SG3S em {$arquivo}");
}

// ----------------------------------------------------------------------------
// 4. VALIDAÇÃO ESTRUTURAL DE AUTOCOMPLETE (FORA DE .input-group)
// ----------------------------------------------------------------------------
echo PHP_EOL . "[4/4] Integridade Estrutural das Listas de Autocomplete nas Modais" . PHP_EOL;

$arquivosModais = array_merge(glob('View/*.php') ?: [], ['Controller/Controller.class.php']);
$padraoInvalido = '/<div\s+class="input-group[^"]*">(?:(?!<\/div>).)*?id="resultado_busca_/s';

foreach ($arquivosModais as $arquivo) {
    $conteudo = file_get_contents($arquivo) ?: '';
    $temAninhamentoQuebrado = preg_match($padraoInvalido, $conteudo) === 1;
    afirmar(!$temAninhamentoQuebrado, "Nenhum dropdown de autocomplete dentro de .input-group em {$arquivo}");
}

// ----------------------------------------------------------------------------
// 5. SEGURANÇA: POLÍTICA DE SENHAS, CONFIRMAÇÃO, MANTER LOGADO E RECUPERAÇÃO
// ----------------------------------------------------------------------------
echo PHP_EOL . "[5/5] Segurança: Política de Senhas (8-12), Confirmação, Manter Logado e Recuperação" . PHP_EOL;

// 5.1 Política de senha (8 a 12 caracteres, maiúscula, número e símbolo, sem espaços)
afirmar(Controller::validarPoliticaSenha('Abc1234@'), "Aceita senha válida de 8 caracteres (Abc1234@)");
afirmar(Controller::validarPoliticaSenha('Norte@4829'), "Aceita senha acessível de 10 caracteres (Norte@4829)");
afirmar(Controller::validarPoliticaSenha('Sgha#2026!99'), "Aceita senha válida de 12 caracteres (Sgha#2026!99)");
afirmar(!Controller::validarPoliticaSenha('Ab1@567'), "Rejeita senha com menos de 8 caracteres");
afirmar(!Controller::validarPoliticaSenha('Abcdefg12345@'), "Rejeita senha com mais de 12 caracteres");
afirmar(!Controller::validarPoliticaSenha('abcdef12@'), "Rejeita senha sem letra maiúscula");
afirmar(!Controller::validarPoliticaSenha('Abcdefgh@'), "Rejeita senha sem números");
afirmar(!Controller::validarPoliticaSenha('Abcdefg12'), "Rejeita senha sem símbolo");
afirmar(!Controller::validarPoliticaSenha('Abcd 123@'), "Rejeita senha contendo espaços");

// 5.2 Senha temporária acessível de recuperação
$todasAcessiveis = true;
$amostraSenha = '';
for ($i = 0; $i < 30; $i++) {
    $s = $controller->gerarNovaSenha();
    if ($i === 0) $amostraSenha = $s;
    if (
        !Controller::validarPoliticaSenha($s) ||
        preg_match('/[{}\[\]()|01]/', $s) ||
        !preg_match('/^[A-Z][a-z]{3,4}[@#!$*][2-9]{4}$/', $s)
    ) {
        $todasAcessiveis = false;
        break;
    }
}
afirmar($todasAcessiveis, "gerarNovaSenha() gera senhas temporárias acessíveis e compatíveis com a política", "ex: {$amostraSenha}");

// 5.3 Template de e-mail de recuperação organizado e explicativo
$emailRec = $controller->montarEmailRecuperacao($amostraSenha, 'Maria Silva');
afirmar(
    strpos($emailRec['html'], 'Maria') !== false &&
    strpos($emailRec['html'], $amostraSenha) !== false &&
    strpos($emailRec['html'], '8 e 12 caracteres') !== false &&
    strpos($emailRec['html'], 'Sua senha atual') !== false &&
    strpos($emailRec['texto'], $amostraSenha) !== false,
    "montarEmailRecuperacao() gera HTML e texto puro organizados, personalizados e explicativos"
);

// 5.4 Modal de alteração exige senha atual do usuário logado (própria ou terceiros)
$_SESSION['id_usuario'] = 1;
ob_start();
$controller->modalAlterarSenha(1, 'Admin Teste');
$htmlModalPropria = ob_get_clean();
afirmar(
    strpos($htmlModalPropria, 'name="senha_atual"') !== false &&
    strpos($htmlModalPropria, 'maxlength="12"') !== false &&
    strpos($htmlModalPropria, 'minlength="8"') !== false,
    "modalAlterarSenha() para o próprio usuário exige senha_atual e limita 8-12 chars"
);

ob_start();
$controller->modalAlterarSenha(999, 'Outro Usuário');
$htmlModalOutro = ob_get_clean();
afirmar(
    strpos($htmlModalOutro, 'name="senha_atual"') !== false &&
    strpos($htmlModalOutro, 'SUA própria senha') !== false,
    "modalAlterarSenha() para outro usuário exige a própria senha do operador logado"
);

// 5.5 Tela de login possui o switch "Manter logado"
$htmlLogin = file_get_contents('login.php') ?: '';
afirmar(
    strpos($htmlLogin, 'name="manter_logado"') !== false &&
    strpos($htmlLogin, 'Manter logado') !== false,
    "login.php exibe o botão/switch Manter logado"
);

// 5.6 Validação backend em Usuario::alterarSenha() e fluxo completo do token Manter logado no MySQL
if ($dbDisponivel) {
    $objUsuarioSec = new Usuario();
    $primeiroUsuario = $pdoTeste->query("SELECT id_usuario FROM usuario ORDER BY id_usuario ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!empty($primeiroUsuario['id_usuario'])) {
        $idTeste = (int)$primeiroUsuario['id_usuario'];
        $_SESSION['id_usuario'] = $idTeste;

        $resSemSenha = $objUsuarioSec->alterarSenha($idTeste, password_hash('Teste@2345', PASSWORD_DEFAULT), '');
        afirmar(is_string($resSemSenha) && stripos($resSemSenha, 'senha atual') !== false, "Usuario::alterarSenha() bloqueia alteração sem informar senha atual");

        $resSenhaErrada = $objUsuarioSec->alterarSenha($idTeste, password_hash('Teste@2345', PASSWORD_DEFAULT), 'SenhaErrada!99');
        afirmar(is_string($resSenhaErrada) && stripos($resSenhaErrada, 'incorreta') !== false, "Usuario::alterarSenha() bloqueia alteração quando senha atual está incorreta");

        // Testa criação, validação + rotação e revogação do token "Manter logado"
        $tok = $objUsuarioSec->criarTokenManterLogado($idTeste, 30);
        afirmar(is_array($tok) && !empty($tok['cookie']), "criarTokenManterLogado() cria token seguro no banco");

        if (!empty($tok['cookie'])) {
            $val1 = $objUsuarioSec->validarERotacionarTokenManterLogado($tok['cookie'], 30);
            afirmar(
                is_array($val1) && !empty($val1['validado']) && $val1['cookie'] !== $tok['cookie'],
                "validarERotacionarTokenManterLogado() autentica e rotaciona o token"
            );

            // Reutilizar o cookie antigo após rotação deve falhar e invalidar o seletor
            $valReuso = $objUsuarioSec->validarERotacionarTokenManterLogado($tok['cookie'], 30);
            afirmar($valReuso === null, "Reutilização de token antigo após rotação é bloqueada automaticamente");

            // Garante limpeza de qualquer token restante do teste
            if (!empty($val1['cookie'])) {
                $objUsuarioSec->revogarTokenManterLogado($val1['cookie']);
            }
        }
    }
}

// 5.7 Persistência de consulta ativa entre ações (mantém tabela após recarregamento)
if ($dbDisponivel) {
    $_SESSION['sgha_ultima_consulta'] = [];

    // Simula uma consulta de pedidos ativa na página 'pedido'
    $_SESSION['sgha_ultima_consulta']['pedido'] = [
        'tipo'    => 'pedido',
        'filtros' => ['numero_pedido' => '', 'id_cliente' => '', 'cliente_nome' => '', 'status_pedido' => '', 'data_pedido' => '', 'id_forma_pagamento' => ''],
        'limite'  => 20,
        'origem'  => 'pedido',
    ];
    $restPedido = $controller->restaurarConsultaAtiva('pedido');
    afirmar(
        !empty($restPedido['pedidos']) && count($restPedido['pedidos']) > 0,
        "restaurarConsultaAtiva('pedido') mantém a tabela de pedidos após ações",
        count($restPedido['pedidos'] ?? []) . " pedidos restaurados"
    );

    // Verifica botão "Fechar consulta" na barra da tabela restaurada
    ob_start();
    $controller->tabelaConsultar_Pedido($restPedido['pedidos']);
    $htmlTabPedido = ob_get_clean();
    afirmar(
        strpos($htmlTabPedido, 'index.php?limpar_consulta=pedido') !== false &&
        strpos($htmlTabPedido, 'Fechar consulta') !== false,
        "Tabela de consulta exibe o botão 'Fechar consulta' para limpar quando desejado"
    );

    // Simula expansão via "Carregar mais" (40 itens) e valida persistência do limite
    $controller->atualizarLimiteConsultaAtiva('pedido', 40, 'pedido');
    $restPedido40 = $controller->restaurarConsultaAtiva('pedido');
    afirmar(
        count($restPedido40['pedidos'] ?? []) === 40,
        "atualizarLimiteConsultaAtiva() preserva os 40 registros carregados após ações"
    );

    // Limpeza explícita da consulta ativa
    $controller->limparConsultaAtiva('pedido');
    $restDepoisLimpar = $controller->restaurarConsultaAtiva('pedido');
    afirmar(
        empty($restDepoisLimpar),
        "limparConsultaAtiva('pedido') limpa a consulta salva e oculta a tabela"
    );

    // Simula mudança de página via redirecionar(): deve limpar consultas persistidas de páginas anteriores
    $_SESSION['sgha_ultima_consulta']['pedido'] = [
        'tipo' => 'pedido', 'filtros' => [], 'limite' => 20, 'origem' => 'pedido',
    ];
    ob_start();
    $controller->redirecionar('sobre');
    ob_end_clean();
    afirmar(
        empty($_SESSION['sgha_ultima_consulta']),
        "redirecionar() limpa automaticamente consultas persistidas ao mudar de página"
    );

    // Valida restauração em cliente, produto e usuário também
    $_SESSION['sgha_ultima_consulta']['cliente'] = [
        'tipo' => 'cliente', 'filtros' => ['nome_fantasia' => '', 'razao_social' => '', 'cnpj_cliente' => ''], 'limite' => 20, 'origem' => '',
    ];
    $restCli = $controller->restaurarConsultaAtiva('cliente');
    afirmar(!empty($restCli['cliente']), "restaurarConsultaAtiva('cliente') restaura consulta de clientes");

    $_SESSION['sgha_ultima_consulta']['produto'] = [
        'tipo' => 'produto', 'filtros' => ['nome_produto' => '', 'id_tipo_produto' => '', 'id_cor' => '', 'id_fornecedor' => ''], 'limite' => 20, 'origem' => '',
    ];
    $restProd = $controller->restaurarConsultaAtiva('produto');
    afirmar(!empty($restProd['produto']), "restaurarConsultaAtiva('produto') restaura consulta de produtos");

    $_SESSION['sgha_ultima_consulta']['usuario'] = [
        'tipo' => 'usuario', 'filtros' => ['nome_usuario' => '', 'id_perfil' => ''], 'limite' => 20, 'origem' => '',
    ];
    $restUsr = $controller->restaurarConsultaAtiva('usuario');
    afirmar(!empty($restUsr['resultado']), "restaurarConsultaAtiva('usuario') restaura consulta de usuários");

    unset($_SESSION['sgha_ultima_consulta']);

    // 5.8 Produtos: bloqueio de duplicidade ao alterar, entrada de quantidade, margens e calculadora
    $objProdTeste = new Produto();
    $doisProds = $pdoTeste->query("SELECT id_produto, nome_produto, id_cor, largura, id_fornecedor, id_tipo_produto FROM produto ORDER BY id_produto ASC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
    if (count($doisProds) >= 2) {
        $p1 = $doisProds[0];
        $p2 = $doisProds[1];

        // Mesmo produto ignorando o próprio ID não deve ser considerado duplicado
        $dupProprio = $objProdTeste->existeProdutoDuplicado($p1['nome_produto'], $p1['id_cor'], $p1['largura'], $p1['id_fornecedor'], $p1['id_tipo_produto'], $p1['id_produto']);
        afirmar(!$dupProprio, "existeProdutoDuplicado() permite alterar o próprio produto mantendo seus dados");

        // Alterar p2 para ter os mesmos dados de p1 (inclusive com variação de caixa/espaços) deve ser bloqueado
        $dupOutro = $objProdTeste->existeProdutoDuplicado('  ' . strtoupper($p1['nome_produto']) . '  ', $p1['id_cor'], $p1['largura'], $p1['id_fornecedor'], $p1['id_tipo_produto'], $p2['id_produto']);
        afirmar($dupOutro, "existeProdutoDuplicado() bloqueia alteração de produto com dados iguais aos de outro");

        // Cadastro direto com dados já existentes também deve ser bloqueado
        $dupCadastro = $objProdTeste->existeProdutoDuplicado($p1['nome_produto'], $p1['id_cor'], $p1['largura'], $p1['id_fornecedor'], $p1['id_tipo_produto']);
        afirmar($dupCadastro, "existeProdutoDuplicado() bloqueia cadastro duplicado");
    }

    // Valida renderização do painel de margens e calculadora na modal de cadastro completo
    $_SESSION['produto_cadastro'] = [
        'nome_produto'    => 'Tecido Teste',
        'id_tipo_produto' => 1,
        'tipo_produto'    => 'Plano',
        'id_cor'          => 1,
        'cor'             => 'Azul',
        'largura'         => '1.50',
        'id_fornecedor'   => 1,
        'fornecedor'      => 'Fornecedor Teste',
    ];
    ob_start();
    $controller->modal_CadastroProduto();
    $htmlModalCadProd = ob_get_clean();
    unset($_SESSION['produto_cadastro']);
    afirmar(
        strpos($htmlModalCadProd, 'data-sgha-margin-panel') !== false &&
        strpos($htmlModalCadProd, 'data-margin-markup') !== false &&
        strpos($htmlModalCadProd, 'data-sgha-calc') !== false &&
        strpos($htmlModalCadProd, 'data-calc-apply="valor_venda"') !== false,
        "modal_CadastroProduto() exibe painel de margens em tempo real e calculadora embutida"
    );

    // Valida campo adicionar_quantidade, margens e calculadora na modal de alteração
    ob_start();
    $controller->modalAlterarProduto(1, 'Tecido Teste', 'Plano', 1, 1, 'Azul', '100% Algodão', 50, 10, 1.50, 20.00, 35.00, '2026-01-10', '54071000', 'Fornecedor Teste', '', 1);
    $htmlModalAltProd = ob_get_clean();
    afirmar(
        strpos($htmlModalAltProd, 'name="adicionar_quantidade"') !== false &&
        strpos($htmlModalAltProd, 'data-preview-estoque') !== false &&
        strpos($htmlModalAltProd, 'data-sgha-margin-panel') !== false &&
        strpos($htmlModalAltProd, 'data-calc-apply="adicionar_quantidade"') !== false,
        "modalAlterarProduto() exibe campo Adicionar Quantidade, prévia de soma, margens e calculadora"
    );
}

// ----------------------------------------------------------------------------
// RESUMO FINAL
// ----------------------------------------------------------------------------
echo PHP_EOL . "============================================================" . PHP_EOL;
echo "  RESULTADO: {$passaram} passaram | {$falharam} falharam" . PHP_EOL;
echo "============================================================" . PHP_EOL;

exit($falharam > 0 ? 1 : 0);
