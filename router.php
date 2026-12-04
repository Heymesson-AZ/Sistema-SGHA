<?php
// Instanciando a classe controller
$objController = new Controller();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// imprimir os pedidos (deve vir antes do redirecionamento de páginas)
if (isset($_GET['acao']) && $_GET['acao'] === 'imprimir_pedido') {
    $numero_pedido = htmlspecialchars(trim($_GET['numero_pedido'] ?? ''));
    $objController->imprimirPedido($numero_pedido);
    exit;
}

// Limpar/ocultar explicitamente a consulta ativa salva na sessão para a página informada
if (isset($_GET['limpar_consulta'])) {
    $paginaLimpar = preg_replace('/[^a-z]/', '', strtolower((string)$_GET['limpar_consulta']));
    if ($paginaLimpar !== '') {
        $objController->limparConsultaAtiva($paginaLimpar);
    }
    $objController->redirecionar($paginaLimpar !== '' ? $paginaLimpar : 'principal');
    exit;
}

// pegar url
$url = explode('?', $_SERVER['REQUEST_URI']);
$pagina = $url[1] ?? null;

// rotas de redirecionamento (apenas para nomes de página simples, não query strings com '=')
if (!empty($pagina) && strpos($pagina, '=') === false) {
    $objController->redirecionar($pagina);
}

// Helper de performance: libera o lock de arquivo de sessão do PHP antes de
// consultas AJAX somente leitura, permitindo que requisições paralelas executem simultaneamente.
function liberarBloqueioSessao()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

//  notificacoes:

// Endpoint combinado (1 requisição HTTP retorna produtos abaixo do mínimo + pedidos pendentes)
if (isset($_POST['buscarNotificacoesCombinadas'])) {
    liberarBloqueioSessao();
    $objController->buscarNotificacoesCombinadas();
    exit;
}

// Requisição para buscar produtos abaixo do estoque mínimo
if (isset($_POST['buscarProdutosAbaixoMinimo'])) {
    liberarBloqueioSessao();
    $objController->buscarProdutosAbaixoMinimo();
    exit;
}

// Requisição para buscar pedidos pendentes ou aguardando pagamento
if (isset($_POST['buscarPedidosPendentes'])) {
    liberarBloqueioSessao();
    $objController->buscarPedidosPendentesOuAguardando();
    exit;
}

// Usuario

// Função utilitária para sanitizar CPF e telefone
function limparCpf($cpf)
{
    return preg_replace('/[^0-9]/', '', (string)$cpf);
}
function limparTelefone($telefone)
{
    return preg_replace('/[^0-9]/', '', (string)$telefone);
}
// Função para comparar e validar senhas
function validarSenhasIguais($senha1, $senha2)
{
    return $senha1 === $senha2;
}
// ================= CONSULTAR CPF =================
if (isset($_POST['verificar_cpf'])) {
    $cpf = limparCpf(filter_input(INPUT_POST, 'cpf_consulta'));
    $objController->consultarUsuario_Cpf($cpf);
}


function validarSenhaForte($senha)
{
    // Política SGHA: entre 8 e 12 caracteres (sem espaços), 1 maiúscula, 1 número e 1 símbolo
    return Controller::validarPoliticaSenha($senha);
}

// ================= CADASTRAR USUÁRIO =================

if (isset($_POST['cadastrar_usuario'])) {
    $nome = htmlspecialchars($_POST['nome_usuario'] ?? '');
    $email = filter_input(INPUT_POST, 'email_usuario', FILTER_SANITIZE_EMAIL);
    $senha = $_POST['senha'] ?? '';
    $confSenha = $_POST['confSenha'] ?? '';
    $perfil = intval($_POST['id_perfil'] ?? 0);
    $telefone = limparTelefone($_POST['telefone'] ?? '');
    $cpf = limparCpf($_POST['cpf'] ?? '');
    if (!validarSenhasIguais($senha, $confSenha)) {
        $menu = $objController->menu();
        include_once 'View/usuario.php';
        $objController->mostrarMensagemErro("As senhas não coincidem");
        return;
    }
    if (!validarSenhaForte($senha)) {
        $menu = $objController->menu();
        include_once 'View/usuario.php';
        $objController->mostrarMensagemErro(Controller::mensagemPoliticaSenha());
        return;
    }
    $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
    $objController->cadastrar_Usuario($nome, $email, $senhaHash, $perfil, $telefone, $cpf);
}
// ================= ALTERAR SENHA =================
if (isset($_POST['alterar_senha'])) {
    $id = intval($_POST['id_usuario'] ?? 0);
    $senhaAtual = $_POST['senha_atual'] ?? '';
    $novaSenha = $_POST['senha'] ?? '';
    $confSenha = $_POST['confSenha'] ?? '';
    if (trim($senhaAtual) === '') {
        $menu = $objController->menu();
        include_once 'View/usuario.php';
        $objController->mostrarMensagemErro("Informe sua senha atual para confirmar a alteração de senha.");
        return;
    }
    if (!validarSenhasIguais($novaSenha, $confSenha)) {
        $menu = $objController->menu();
        include_once 'View/usuario.php';
        $objController->mostrarMensagemErro("As senhas não coincidem");
        return;
    }
    if (!validarSenhaForte($novaSenha)) {
        $menu = $objController->menu();
        include_once 'View/usuario.php';
        $objController->mostrarMensagemErro(Controller::mensagemPoliticaSenha());
        return;
    }
    $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);
    $objController->alterar_Senha($id, $senhaHash, $senhaAtual);
}
// ================= CONSULTAR USUÁRIO =================
if (isset($_POST['consultar_usuario'])) {
    $nome = htmlspecialchars($_POST['nome_usuario_consulta'] ?? '');
    $perfil = intval($_POST['id_perfil'] ?? 0);
    $objController->consultar_Usuario($nome, $perfil);
}
// ================= EXCLUIR USUÁRIO =================
if (isset($_POST['excluir_usuario'])) {
    $id_usuario = intval($_POST['id_usuario'] ?? 0);
    $objController->excluir_Usuario($id_usuario);
}
// ================= ALTERAR USUÁRIO =================
if (isset($_POST['alterar_usuario'])) {
    $id = intval($_POST['id_usuario'] ?? 0);
    $nome = htmlspecialchars($_POST['nome_usuario'] ?? '');
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $perfil = intval($_POST['id_perfil'] ?? 0);
    $telefone = limparTelefone($_POST['telefone'] ?? '');
    $cpf = limparCpf($_POST['cpf'] ?? '');
    $objController->alterar_Usuario($id, $nome, $email, $perfil, $cpf, $telefone);
}

// PERFIL


// ================= VERIFICAR PERFIL =================
if (isset($_POST['verificar_perfil'])) {
    $nome_perfil = limparTexto($_POST['nome_perfil'] ?? '');
    $objController->consultar_Perfil($nome_perfil);
}
// ================= CADASTRAR PERFIL =================
if (isset($_POST['cadastrar_perfil'])) {
    $nome_perfil = limparTexto($_POST['nome_perfil'] ?? '');
    $objController->cadastrar_Perfil($nome_perfil);
}
// ================= CONSULTAR PERFIL =================
if (isset($_POST['consultar_perfil'])) {
    $nome_perfil = limparTexto($_POST['nome_perfil'] ?? '');
    $objController->consultar_Perfil($nome_perfil);
}
// ================= ALTERAR PERFIL =================
if (isset($_POST['alterar_perfil'])) {
    $id_perfil = intval($_POST['id_perfil'] ?? 0);
    $nome_perfil = limparTexto($_POST['perfil_usuario'] ?? '');
    $objController->alterar_Perfil($id_perfil, $nome_perfil);
}
// ================= EXCLUIR PERFIL =================
if (isset($_POST['excluir_perfil'])) {
    $id_perfil = intval($_POST['id_perfil'] ?? 0);
    $objController->excluir_Perfil($id_perfil);
}

// FORNECEDOR

// Funções auxiliares para sanitização
function limparCNPJ($cnpj)
{
    return preg_replace('/[^0-9]/', '', (string)$cnpj);
}

function limparTexto($texto)
{
    return htmlspecialchars(trim((string)$texto));
}

// ================= VERIFICAR CNPJ =================
if (isset($_POST['verificar_cnpj'])) {
    $cnpj = limparCNPJ($_POST['cnpj_consulta'] ?? '');
    $objController->consultarFornecedor_Cnpj($cnpj);
}
// ================= CONSULTAR FORNECEDOR =================
if (isset($_POST['consultar_fornecedor'])) {
    $razao_social = limparTexto($_POST['razao_social'] ?? '');
    $objController->consultar_Fornecedor($razao_social);
}
// ================= CADASTRAR FORNECEDOR =================
if (isset($_POST['cadastrar_fornecedor'])) {
    $razao_social = limparTexto($_POST['razao_social'] ?? '');
    $cnpj = limparCNPJ($_POST['cnpj'] ?? '');
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    // Array de telefones será tratado depois
    $telefones = $_POST['telefones'] ?? [];

    $objController->cadastrar_Fornecedor($razao_social, $cnpj, $email, $telefones);
}
// ================= ALTERAR FORNECEDOR =================
if (isset($_POST['alterar_fornecedor'])) {
    $id_fornecedor = intval($_POST['id_fornecedor'] ?? 0);
    $razao_social = limparTexto($_POST['razao_social'] ?? '');
    $cnpj = limparCNPJ($_POST['cnpj'] ?? '');
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    // Array de telefones será tratado depois
    $telefones = $_POST['telefones'] ?? [];

    $objController->alterar_Fornecedor($id_fornecedor, $razao_social, $cnpj, $email, $telefones);
}
// ================= EXCLUIR FORNECEDOR =================
if (isset($_POST['excluir_fornecedor'])) {
    $id_fornecedor = intval($_POST['id_fornecedor'] ?? 0);
    $objController->excluir_Fornecedor($id_fornecedor);
}
// ================= BUSCA DINÂMICA DE FORNECEDOR =================
if (isset($_POST['buscar_fornecedor'])) {
    liberarBloqueioSessao();
    $busca = strtolower(trim($_POST['buscar_fornecedor']));
    $objController->buscarFornecedor($busca);
    exit;
}

// PRODUTO


function limparNumero($valor)
{
    $limpo = preg_replace('/[^\d,.-]/', '', (string)$valor);
    // Se tiver vírgula (formato brasileiro, ex: "1.234,56" ou "50,00"), remove pontos de milhar e troca vírgula por ponto
    if (strpos($limpo, ',') !== false) {
        $limpo = str_replace('.', '', $limpo);
        $limpo = str_replace(',', '.', $limpo);
    }
    return (float) $limpo;
}

function processarUploadImagemProduto(array $imagem): string
{
    $mimeParaExtensao = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
    ];
    $maxTamanho = 500 * 1024;
    $maxLargura = 1200;
    $maxAltura  = 1200;

    $tamanho = $imagem['size'] ?? 0;
    $tmp     = $imagem['tmp_name'] ?? '';

    if ($tamanho > $maxTamanho) {
        print "Erro: A imagem excede o tamanho máximo permitido (500KB).";
        exit;
    }

    // Validação real do conteúdo da imagem (não confia no MIME enviado pelo cliente)
    $infoImagem = @getimagesize($tmp);
    if ($infoImagem === false || !isset($mimeParaExtensao[$infoImagem['mime']])) {
        print "Erro: Apenas imagens válidas JPEG, PNG ou GIF são permitidas.";
        exit;
    }

    [$larguraImg, $alturaImg] = $infoImagem;
    if ($larguraImg > $maxLargura || $alturaImg > $maxAltura) {
        print "Erro: A imagem deve ter no máximo {$maxLargura}x{$maxAltura} pixels.";
        exit;
    }

    $pastaDestino = 'assets/img/';
    if (!is_dir($pastaDestino)) {
        mkdir($pastaDestino, 0755, true);
    }

    $extensaoSegura = $mimeParaExtensao[$infoImagem['mime']];
    $nomeBase = pathinfo(basename($imagem['name'] ?? 'produto'), PATHINFO_FILENAME);
    $nomeBaseSeguro = preg_replace('/[^a-zA-Z0-9_-]/', '_', $nomeBase) ?: 'produto';
    $nomeUnico = uniqid() . '_' . $nomeBaseSeguro . '.' . $extensaoSegura;
    $caminhoDestino = $pastaDestino . $nomeUnico;

    if (!move_uploaded_file($tmp, $caminhoDestino)) {
        print "Erro ao salvar a imagem!";
        exit;
    }

    return $caminhoDestino;
}

function caminhoImagemSeguroParaExcluir(string $caminho): bool
{
    if (empty($caminho)) {
        return false;
    }
    $pastaPermitida = realpath(__DIR__ . '/assets/img');
    $caminhoReal = realpath($caminho);
    if ($pastaPermitida === false || $caminhoReal === false) {
        return false;
    }
    // Impede exclusão da logo/favicon oficiais ou arquivos fora de assets/img
    if (in_array(strtolower(basename($caminhoReal)), ['logo.jpg', 'logo.png', 'favicon.png'], true)) {
        return false;
    }
    return strpos($caminhoReal, $pastaPermitida . DIRECTORY_SEPARATOR) === 0 && is_file($caminhoReal);
}

// ================= BUSCA DINÂMICA Da Cor do Produto=================
if (isset($_POST['cor_produto'])) {
    liberarBloqueioSessao();
    // strlower para minusculo e trim para tirar espaco
    $cor_produto = strtolower(trim($_POST['cor_produto']));
    $objController->buscarCorProduto($cor_produto);
    exit;
}
//================= BUSCA DINÂMICA DO Tipo do Produto =================
if (isset($_POST['tipo_produto'])) {
    liberarBloqueioSessao();
    // strlower para minusculo e trim para tirar espaco
    $tipo_produto = strtolower(trim($_POST['tipo_produto']));
    $objController->buscarTipoProduto($tipo_produto);
    exit;
}
// ================= CONSULTAR PRODUTO =================
if (isset($_POST['consultar_produto'])) {
    $nome_produto  = limparTexto($_POST['nome_produto'] ?? '');
    $id_tipo_produto  = limparTexto($_POST['id_tipo_produto'] ?? '');
    $id_cor           = limparTexto($_POST['id_cor'] ?? '');
    $id_fornecedor = htmlspecialchars($_POST['id_fornecedor'] ?? '');
    $objController->consultar_Produto($nome_produto, $id_tipo_produto, $id_cor, $id_fornecedor);
}
// ================= CADASTRAR PRODUTO =================
if (isset($_POST['cadastrar_produto'])) {
    $nome_produto      = limparTexto($_POST['nome_produto'] ?? '');
    $id_tipo_produto   = limparTexto($_POST['id_tipo_produto'] ?? '');
    $id_cor            = limparTexto($_POST['id_cor'] ?? '');
    $composicao        = limparTexto($_POST['composicao'] ?? '');
    $quantidade        = limparNumero($_POST['quantidade'] ?? 0);
    $quantidade_minima = limparNumero($_POST['quantidade_minima'] ?? 0);
    $largura           = limparNumero($_POST['largura'] ?? 0);
    $custo_compra      = limparNumero($_POST['custo_compra'] ?? 0);
    $valor_venda       = limparNumero($_POST['valor_venda'] ?? 0);
    $data_compra       = limparTexto($_POST['data_compra'] ?? '');
    $ncm_produto       = limparTexto($_POST['ncm_produto'] ?? '');
    $id_fornecedor     = $_POST['id_fornecedor'] ?? '';
    $img_produto = '';

    // Upload de imagem
    if (isset($_FILES['img_produto']) && $_FILES['img_produto']['error'] === 0) {
        $img_produto = processarUploadImagemProduto($_FILES['img_produto']);
    }

    $objController->cadastrar_Produto(
        $nome_produto,
        $id_tipo_produto,
        $id_cor,
        $composicao,
        $quantidade,
        $quantidade_minima,
        $largura,
        $custo_compra,
        $valor_venda,
        $data_compra,
        $ncm_produto,
        $id_fornecedor,
        $img_produto
    );
}
// ================= ALTERAR PRODUTO =================
if (isset($_POST['alterar_produto'])) {
    $id_produto           = (int)($_POST['id_produto'] ?? 0);
    $nome_produto         = limparTexto($_POST['nome_produto'] ?? '');
    $id_tipo_produto      = limparTexto($_POST['id_tipo_produto'] ?? '');
    $id_cor               = limparTexto($_POST['id_cor'] ?? '');
    $composicao           = limparTexto($_POST['composicao'] ?? '');
    $quantidade_base      = limparNumero($_POST['quantidade'] ?? 0);
    $adicionar_quantidade = max(0, limparNumero($_POST['adicionar_quantidade'] ?? 0));
    $quantidade           = round($quantidade_base + $adicionar_quantidade, 2);
    $quantidade_minima    = limparNumero($_POST['quantidade_minima'] ?? 0);
    $largura              = limparNumero($_POST['largura'] ?? 0);
    $custo_compra         = limparNumero($_POST['custo_compra'] ?? 0);
    $valor_venda          = limparNumero($_POST['valor_venda'] ?? 0);
    $data_compra          = limparTexto($_POST['data_compra'] ?? '');
    $ncm_produto          = limparTexto($_POST['ncm_produto'] ?? '');
    $id_fornecedor        = $_POST['id_fornecedor'] ?? '';

    $imagem_antiga = $_POST['imagem_antiga'] ?? '';
    $img_produto = $imagem_antiga;

    // Verifica duplicidade antes de substituir a imagem antiga em disco
    $objProdCheck = new Produto();
    $ehDuplicado = $objProdCheck->existeProdutoDuplicado(
        $nome_produto,
        $id_cor,
        $largura,
        $id_fornecedor,
        $id_tipo_produto,
        $id_produto
    );

    if (!$ehDuplicado && isset($_FILES['img_produto']) && $_FILES['img_produto']['error'] === 0) {
        $novaImagem = processarUploadImagemProduto($_FILES['img_produto']);
        if (caminhoImagemSeguroParaExcluir($imagem_antiga)) {
            unlink($imagem_antiga);
        }
        $img_produto = $novaImagem;
    }

    $objController->alterar_Produto(
        $nome_produto,
        $id_tipo_produto,
        $id_cor,
        $composicao,
        $quantidade,
        $quantidade_minima,
        $largura,
        $custo_compra,
        $valor_venda,
        $data_compra,
        $ncm_produto,
        $id_fornecedor,
        $id_produto,
        $img_produto,
        $adicionar_quantidade
    );
}
// ================= VERIFICAR PRODUTO =================
if (isset($_POST['verificar_produto'])) {
    $nome_produto = limparTexto($_POST['nome_produto'] ?? '');
    $id_cor           = limparTexto($_POST['id_cor'] ?? '');
    $largura      = limparNumero($_POST['largura'] ?? 0);
    $id_fornecedor = $_POST['id_fornecedor'] ?? '';
    $id_tipo_produto = $_POST['id_tipo_produto'] ?? '';
    $objController->verificar_Produto($nome_produto, $id_cor, $largura, $id_fornecedor, $id_tipo_produto);
}
// ================= EXCLUIR PRODUTO =================
if (isset($_POST['excluir_produto'])) {
    $id_produto   = (int) ($_POST['id_produto'] ?? 0);
    $objController->excluir_Produto($id_produto);
}



// cadastrar tipo do produto
// ================= CADASTRAR TIPO DO PRODUTO =================
if (isset($_POST['cadastrar_tipo_produto'])) {
    $nome_tipo = limparTexto($_POST['nome_tipo'] ?? '');
    $origem = $_POST['origem'] ?? '';
    $objController->cadastrar_TipoProduto($nome_tipo, $origem);
}
// ================= CONSULTAR  TIPO DO PRODUTO =================
if (isset($_POST['consultar_tipo_produto'])) {
    $nome_tipo = limparTexto($_POST['nome_tipo_produto'] ?? $_POST['nome_tipo'] ?? '');
    $objController->consultar_TipoProduto($nome_tipo);
}
// ================= ALTERAR TIPO DO PRODUTO =================
if (isset($_POST['alterar_tipo_produto'])) {
    $id_tipo_produto = intval($_POST['id_tipo_produto'] ?? 0);
    $nome_tipo = limparTexto($_POST['nome_tipo'] ?? '');
    $objController->alterar_TipoProduto($id_tipo_produto, $nome_tipo);
}
// ================= EXCLUIR TIPO DO PRODUTO =================
if (isset($_POST['excluir_tipo_produto'])) {
    $id_tipo_produto = intval($_POST['id_tipo_produto'] ?? 0);
    $objController->excluir_TipoProduto($id_tipo_produto);
}




// cadastrar cor do produto
// ================= CADASTRAR COR DO PRODUTO =================
if (isset($_POST['cadastrar_cor_produto'])) {
    $nome_cor = limparTexto($_POST['nome_cor'] ?? '');
    $origem = $_POST['origem'] ?? '';
    $objController->cadastrar_CorProduto($nome_cor, $origem);
}
// ================= CONSULTAR COR DO PRODUTO =================
if (isset($_POST['consultar_cor_produto'])) {
    $nome_cor = limparTexto($_POST['nome_cor'] ?? '');
    $objController->consultar_CorProduto($nome_cor);
}
// ================= ALTERAR COR DO PRODUTO =================
if (isset($_POST['alterar_cor_produto'])) {
    $id_cor = intval($_POST['id_cor'] ?? 0);
    $nome_cor = limparTexto($_POST['nome_cor'] ?? '');
    $objController->alterar_CorProduto($id_cor, $nome_cor);
}
// ================= EXCLUIR COR DO PRODUTO =================
if (isset($_POST['excluir_cor_produto'])) {
    $id_cor = intval($_POST['id_cor'] ?? 0);
    $objController->excluir_CorProduto($id_cor);
}


// CLIENTE

// Função utilitária para remover máscaras
function removerMascara($valor, $mascaras = ['.', '-', '/', '(', ')', ' ', 'R$'])
{
    return str_replace($mascaras, '', $valor);
}
// Função utilitária para sanitizar string
function sanitizar($valor)
{
    return htmlspecialchars(trim($valor));
}

// ================= VerificaR CNPJ do CLIENTE =================
if (isset($_POST['verificar_cliente'])) {
    $cnpj_cliente = limparCNPJ($_POST['cnpj_cliente']);
    $objController->consultarCliente_Cnpj($cnpj_cliente);
}
// ================= CONSULTAR CLIENTE =================
if (isset($_POST['consultar_cliente'])) {
    $nome_fantasia = sanitizar($_POST['nome_fantasia']);
    $razao_social  = sanitizar($_POST['razao_social']);
    $cnpj_cliente  = removerMascara($_POST['cnpj_cliente'], ['.', '-', '/']);
    $objController->consultar_Cliente($nome_fantasia, $razao_social, $cnpj_cliente);
}
// Função auxiliar para limpar limite de crédito (ex. "R$ 1.234,56" → 1234.56)
function limparLimiteCredito($valor)
{
    // Remove R$ e espaços extras
    $valor = str_replace('R$', ' ', $valor);

    // Remove pontos de milhar
    $valor = str_replace('.', '', $valor);

    // Troca vírgula decimal por ponto
    $valor = str_replace(',', '.', $valor);

    // Retorna em formato float
    return trim($valor);
}
// ================= CADASTRAR CLIENTE =================
if (isset($_POST['cadastrar_cliente'])) {
    $nome_representante = sanitizar($_POST['nome_representante']);
    $razao_social       = sanitizar($_POST['razao_social']);
    $nome_fantasia      = sanitizar($_POST['nome_fantasia']);
    $cnpj_cliente       = removerMascara($_POST['cnpj_cliente'], ['.', '-', '/']);
    $inscricao_estadual = sanitizar($_POST['inscricao_estadual']);
    $email              = sanitizar($_POST['email']);
    $limite_credito     = limparLimiteCredito($_POST['limite_credito']);
    $cep                = removerMascara($_POST['cep'], ['-']);
    $complemento        = sanitizar($_POST['complemento']);
    $bairro             = sanitizar($_POST['bairro']);
    $cidade             = sanitizar($_POST['cidade']);
    $estado             = sanitizar($_POST['estado']);

    // Array de telefones será tratado depois
    $telefones = $_POST['telefones'];

    $objController->cadastrar_Cliente(
        $nome_representante,
        $razao_social,
        $nome_fantasia,
        $cnpj_cliente,
        $email,
        $limite_credito,
        $telefones,
        $inscricao_estadual,
        $cidade,
        $estado,
        $bairro,
        $cep,
        $complemento
    );
}
// ================= ALTERAR CLIENTE =================
if (isset($_POST['alterar_cliente'])) {
    $id_cliente         = $_POST['id_cliente'];
    $nome_representante = sanitizar($_POST['nome_representante']);
    $razao_social       = sanitizar($_POST['razao_social']);
    $nome_fantasia      = sanitizar($_POST['nome_fantasia']);
    $cnpj_cliente       = removerMascara($_POST['cnpj_cliente'], ['.', '-', '/']);
    $inscricao_estadual = sanitizar($_POST['inscricao_estadual']);
    $email              = sanitizar($_POST['email']);
    $limite_credito     = limparLimiteCredito($_POST['limite_credito']);
    $cep                = removerMascara($_POST['cep'], ['-']);
    $complemento        = sanitizar($_POST['complemento']);
    $bairro             = sanitizar($_POST['bairro']);
    $cidade             = sanitizar($_POST['cidade']);
    $estado             = sanitizar($_POST['estado']);

    // Array de telefones (tipo e numero)
    $telefones = $_POST['telefones'];

    $objController->alterar_Cliente(
        $id_cliente,
        $nome_representante,
        $razao_social,
        $nome_fantasia,
        $cnpj_cliente,
        $email,
        $limite_credito,
        $telefones,
        $inscricao_estadual,
        $cidade,
        $estado,
        $bairro,
        $cep,
        $complemento
    );
}
// ================= EXCLUIR CLIENTE =================
if (isset($_POST['excluir_cliente'])) {
    $id_cliente = intval($_POST['id_cliente'] ?? 0);
    $objController->excluir_Cliente($id_cliente);
}




//  FORMA DE PAGAMENTO

// sanitizar descrição
function limparDescricao($valor)
{
    return htmlspecialchars(trim((string)$valor));
}
// === CONSULTAR FORMA DE PAGAMENTO ===
if (isset($_POST['consultar_forma_pagamento'])) {
    $descricao = limparDescricao($_POST['descricao_consulta'] ?? $_POST['descricao'] ?? '');
    $objController->consultarForma_Pagamento($descricao);
}

// === CADASTRAR FORMA DE PAGAMENTO ===
if (isset($_POST['cadastrar_forma_pagamento'])) {
    $descricao = limparDescricao($_POST['descricao_cadastro'] ?? '');
    $objController->cadastrarForma_Pagamento($descricao);
}

// === ALTERAR FORMA DE PAGAMENTO ===
if (isset($_POST['alterar_forma_pagamento'])) {
    $id_forma_pagamento = intval($_POST['id_forma_pagamento'] ?? 0);
    $descricao = limparDescricao($_POST['descricao'] ?? '');
    $objController->alterarForma_Pagamento($id_forma_pagamento, $descricao);
}

// === EXCLUIR FORMA DE PAGAMENTO ===
if (isset($_POST['excluir_forma_pagamento'])) {
    $id_forma_pagamento = intval($_POST['id_forma_pagamento'] ?? 0);
    $objController->excluirForma_Pagamento($id_forma_pagamento);
}

// PEDIDO


// =====================
// BUSCA DINÂMICA DE CLIENTES
// =====================
if (isset($_POST['cliente_pedido'])) {
    liberarBloqueioSessao();
    $cliente = strtolower(trim($_POST['cliente_pedido']));
    $objController->buscarCliente($cliente);
    exit;
}

// =====================
// BUSCAS DINÂMICAS ADICIONAIS (AUTOCOMPLETE EM MODAIS DE CONSULTA)
// Todas liberam o lock de sessão para permitir concorrência real no navegador.
// =====================
if (isset($_POST['produto_consulta'])) {
    liberarBloqueioSessao();
    $termo = strtolower(trim($_POST['produto_consulta']));
    $objController->buscarProduto($termo, 'consulta');
    exit;
}
if (isset($_POST['buscar_usuario_dinamico'])) {
    liberarBloqueioSessao();
    $termo = trim($_POST['buscar_usuario_dinamico']);
    $objController->buscarUsuarioDinamico($termo);
    exit;
}
if (isset($_POST['buscar_perfil_dinamico'])) {
    liberarBloqueioSessao();
    $termo = trim($_POST['buscar_perfil_dinamico']);
    $objController->buscarPerfilDinamico($termo);
    exit;
}
if (isset($_POST['buscar_forma_pagamento_dinamico'])) {
    liberarBloqueioSessao();
    $termo = trim($_POST['buscar_forma_pagamento_dinamico']);
    $objController->buscarFormaPagamentoDinamico($termo);
    exit;
}
if (isset($_POST['buscar_numero_pedido_dinamico'])) {
    liberarBloqueioSessao();
    $termo = trim($_POST['buscar_numero_pedido_dinamico']);
    $objController->buscarNumeroPedidoDinamico($termo);
    exit;
}
// =====================
// PAGINAÇÃO PROGRESSIVA ("CARREGAR MAIS") DAS CONSULTAS GERAIS
// =====================
if (isset($_POST['carregar_mais_consulta'])) {
    $tipo = trim((string)($_POST['tipo'] ?? ''));
    $offset = max(0, (int)($_POST['offset'] ?? 0));
    $limite = (int)($_POST['limite'] ?? 20);
    $origem = trim((string)($_POST['origem'] ?? ''));
    $filtros = json_decode((string)($_POST['filtros'] ?? '{}'), true);
    if (!is_array($filtros)) {
        $filtros = [];
    }
    // Atualiza o limite salvo na sessão antes de liberar o lock para manter as linhas extras após ações
    $objController->atualizarLimiteConsultaAtiva($tipo, $offset + $limite, $origem);
    liberarBloqueioSessao();
    $objController->carregarMaisConsulta($tipo, $filtros, $offset, $limite, $origem);
    exit;
}

if (isset($_POST['cliente_pedido_consulta'])) {
    liberarBloqueioSessao();
    $cliente = strtolower(trim($_POST['cliente_pedido_consulta']));
    $objController->buscarCliente($cliente);
    exit;
}
// =====================
// BUSCA DINÂMICA DO LIMITE DE CREDITO DO CLIENTE
// =====================
if (isset($_POST['verificar_limite'], $_POST['id_cliente'], $_POST['valor_total'])) {
    liberarBloqueioSessao();
    $id_cliente = (int) $_POST['id_cliente'];
    $valor_totalPedido = (float) $_POST['valor_total'];
    $objController->verificarLimiteCredito($id_cliente, $valor_totalPedido);
    exit;
}
// =====================
// BUSCA DINÂMICA DE PRODUTO PARA PEDIDO
// =====================
if (isset($_POST['produto_pedido'])) {
    liberarBloqueioSessao();
    $produto = strtolower(trim($_POST['produto_pedido']));
    $tipo = 'pedido';
    $objController->buscarProduto($produto, $tipo);
    exit;
}
// =====================
// BUSCA DINÂMICA DE PRODUTO PARA RELATÓRIO DE CUSTO
// =====================
if (isset($_POST['produto_custo'])) {
    liberarBloqueioSessao();
    $produto = strtolower(trim($_POST['produto_custo']));
    $tipo = 'relatorio';
    $objController->buscarProduto($produto, $tipo);
    exit;
}
// =====================
// BUSCA DINÂMICA DE PRODUTO PARA RELATÓRIO DE MARGEM
// =====================
if (isset($_POST['produto_margem'])) {
    liberarBloqueioSessao();
    $produto = strtolower(trim($_POST['produto_margem']));
    $tipo = 'relatorio';
    $objController->buscarProduto($produto, $tipo);
    exit;
}
// =====================
// BUSCA DINÂMICA DE PRODUTO PARA RELATÓRIO DE VENDA MES A MÊS
// =====================
if (isset($_POST['produto_venda'])) {
    liberarBloqueioSessao();
    $produto = strtolower(trim($_POST['produto_venda']));
    $tipo = 'relatorio';
    $objController->buscarProduto($produto, $tipo);
    exit;
}

// =====================
// VERIFICAR QUANTIDADE DO PRODUTO
// =====================
if (isset($_POST['verificar_quantidade'])) {
    liberarBloqueioSessao();
    $id_produto = $_POST['id_produto'] ?? 0;
    $quantidade = $_POST['quantidade'] ?? $_POST['novaQuantidade'] ?? 0;
    $objController->verificarQuantidade($id_produto, $quantidade);
    exit;
}
// =====================
// CADASTRAR PEDIDO
// =====================
if (isset($_POST['salvar_pedido'])) {
    $id_cliente = $_POST['id_cliente'] ?? 0;
    $status_pedido = htmlspecialchars(trim($_POST['status_pedido'] ?? 'Pendente'));
    $valor_total = limparNumero($_POST['valor_total'] ?? 0);
    $id_forma_pagamento = $_POST['id_forma_pagamento'] ?? 0;
    $valor_frete = limparNumero($_POST['valor_frete'] ?? 0);
    $origem = $_POST['origem'] ?? '';
    $itensForm = $_POST['itens'] ?? [];

    $itens = [];
    foreach ($itensForm as $item) {
        $id_produto = filter_var($item['id_produto'] ?? 0, FILTER_SANITIZE_NUMBER_INT);
        $quantidade = filter_var($item['quantidade'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $valor_unitario = filter_var($item['valor_unitario'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $totalValor_produto = filter_var($item['totalValor_produto'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

        if ($id_produto && $quantidade > 0) {
            $itens[] = compact('id_produto', 'quantidade', 'valor_unitario', 'totalValor_produto');
        }
    }
    if (empty($itens)) {
        $objController->mostrarMensagemErro("Itens vazios");
        exit;
    }

    $objController->cadastrar_Pedido(
        $id_cliente,
        $status_pedido,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens,
        $origem
    );
    exit;
}
// =====================
// CONSULTAR PEDIDOS
// =====================
if (isset($_POST['buscar_pedidos'])) {
    $numero_pedido = htmlspecialchars(trim($_POST['numero_pedido'] ?? ''));
    $id_cliente = $_POST['id_cliente'] ?? '';
    $cliente_nome = htmlspecialchars(trim($_POST['cliente_nome_consulta'] ?? ''));
    $data_pedido = htmlspecialchars(trim($_POST['data_pedido'] ?? ''));
    $status_pedido = htmlspecialchars(trim($_POST['status_pedido'] ?? ''));
    $id_forma_pagamento = $_POST['id_forma_pagamento'] ?? '';
    $origem = $_POST['origem'] ?? '';

    $objController->consultar_Pedido(
        $numero_pedido,
        $id_cliente,
        $status_pedido,
        $data_pedido,
        $id_forma_pagamento,
        $origem,
        $cliente_nome
    );
}
// =====================
// ALTERAR PEDIDO
// =====================

if (isset($_POST['alterar_pedido'])) {
    $id_pedido = intval($_POST['id_pedido'] ?? 0);
    $id_cliente = intval($_POST['id_cliente'] ?? 0);
    $valor_total = limparNumero($_POST['valor_total'] ?? 0);
    $valor_frete = limparNumero($_POST['valor_frete'] ?? 0);
    $id_forma_pagamento = intval($_POST['id_forma_pagamento'] ?? 0);
    $origem = $_POST['origem'] ?? '';
    $itensForm = $_POST['itens'] ?? [];

    $itens = [];
    foreach ($itensForm as $item) {
        $id_produto = filter_var($item['id_produto'] ?? 0, FILTER_SANITIZE_NUMBER_INT);
        $quantidade = filter_var($item['quantidade'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $valor_unitario = filter_var($item['valor_unitario'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $totalValor_produto = filter_var($item['totalValor_produto'] ?? $item['valor_total'] ?? 0, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        if ($id_produto && $quantidade > 0) {
            $itens[] = compact('id_produto', 'quantidade', 'valor_unitario', 'totalValor_produto');
        }
    }
    if (empty($itens)) {
        $objController->mostrarMensagemErro("Itens vazios");
        exit;
    }
    $objController->alterar_Pedido(
        $id_pedido,
        $id_cliente,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens,
        $origem
    );
}
// =====================
// EXCLUIR PEDIDO
// =====================
if (isset($_POST['excluir_pedido'])) {
    $id_pedido = $_POST['id_pedido'];
    $origem = $_POST['origem'] ?? '';
    $objController->excluir_Pedido($id_pedido, $origem);
}
// =====================
// APROVAR PEDIDO
// =====================
if (isset($_POST['aprovar_pedido'])) {
    $id_pedido = $_POST['id_pedido'];
    $origem = $_POST['origem'];
    $objController->aprovar_Pedido($id_pedido, $origem);
}
// =====================
// CANCELAR PEDIDO
// =====================
if (isset($_POST['cancelar_pedido'])) {
    $id_pedido = $_POST['id_pedido'];
    $status_pedido = $_POST['status_pedido'];
    $origem = $_POST['origem'];
    $objController->cancelar_Pedido($id_pedido, $status_pedido, $origem);
}
// =====================
// FINALIZAR PEDIDO
// =====================
if (isset($_POST['finalizar_pedido'])) {
    $id_pedido = $_POST['id_pedido'];
    $status_pedido = $_POST['status_pedido'];
    $origem = $_POST['origem'];
    $objController->finalizar_Pedido($id_pedido, $status_pedido, $origem);
}


// RELATÓRIOS

//faturamento por mes
if (isset($_POST['consulta_Ano_Faturamento'])) {
    $ano_faturamento = $_POST['ano_faturamento'];
    $mes_faturamento = $_POST['mes_faturamento'];
    $objController->faturamento_Mensal($ano_faturamento, $mes_faturamento);
};
// produtos mais vendidos
if (isset($_POST['produtos_mais_vendidos'])) {
    $limite = $_POST['limite'];
    $objController->produtos_MaisVendidos($limite);
};
// quantidade de pedidos por mes
if (isset($_POST['consulta_qtd_mes'])) {
    $ano_referencia = $_POST['ano_referencia'];
    $mes_referencia = $_POST['mes_referencia'];
    $objController->pedidos_Mes($ano_referencia, $mes_referencia);
};
// quantidade de pedidos por forma de pagamento
if (isset($_POST['qtd_pedido_formaPagamento'])) {
    $objController->qtd_PedidoFormaPagamento();
};
// pedidos por cliente
if (isset($_POST['pedidos_por_cliente'])) {
    $id_cliente = $_POST['id_cliente'] ?? null;
    $objController->pedidos_Cliente($id_cliente);
};

// Pedidos por Status
if (isset($_POST['pedidos_por_status'])) {
    $status = $_POST['status'] ?? '';
    $data_inicio = $_POST['data_inicio'] ?? '';
    $data_fim = $_POST['data_fim'] ?? '';
    $objController->pedidos_Status($status, $data_inicio, $data_fim);
};
// pedidos com maior valor
if (isset($_POST['pedidos_maior_valor'])) {
    $limite = $_POST['limite_valor'] ?? $_POST['limite'] ?? 10;
    $objController->pedidos_MaiorValor($limite);
}
// produtos que nunca foram vendidos
if (isset($_POST['produtos_nunca_vendidos'])) {
    $objController->produtos_NuncaVendidos();
};
// pedidos recentes
if (isset($_POST['pedidos_recentes'])) {
    $dias = $_POST['dias_recentes'];
    $objController->pedidos_Recentes($dias);
};
//variacao de vendas de produtos
if (isset($_POST['relatorio_variacao'])) {
    $id_produto = $_POST['id_produto'];
    $ano_faturamento = $_POST['ano_faturamento'];
    $objController->variacaoVenda_Produto($id_produto, $ano_faturamento);
};
// Lucro bruto Mensal
if (isset($_POST['relatorio_lucro'])) {
    $ano = $_POST['ano_faturamento'];
    $mes = $_POST['mes_lucro'];
    $objController->lucro_Mensal($ano, $mes);
};

//relatorios de Produtos

// baixo estoque de produtos
if (isset($_POST['buscar_baixo_estoque'])) {
    $limite = $_POST['estoque_limite'];
    $objController->produtosBaixo_estoque($limite);
};
// custos totais por produtos
if (isset($_POST['buscar_custo_produto'])) {
    $id_produto = $_POST['id_produto'];
    $objController->custoTotal_PorProduto($id_produto);
};
// Mostra os produtos por fornecedor
if (isset($_POST['produtos_fornecedor_buscar'])) {
    $id_fornecedor = $_POST['id_fornecedor'];
    $objController->produto_Fornecedor($id_fornecedor);
};
// Margem de lucro dos produtos
if (isset($_POST['buscar_margem_produto'])) {
    // Converte vírgula para ponto no campo de margem
    $valor = str_replace(',', '.', $_POST['limite_margem']);
    // Se o valor for numérico, converte para float; senão, define como null
    $limitePercentual = is_numeric($valor) ? (float)$valor : null;
    $id_produto = $_POST['id_produto'];
    // Se o valor estiver vazio (string vazia), também converte para null
    if ($id_produto === '') $id_produto = null;
    // Regras de negócio: se ambos forem enviados (o que não faz sentido nesse caso), prioriza o produto
    // e ignora o filtro de margem
    if ($id_produto !== null && $limitePercentual !== null) {
        $limitePercentual = null;
    }
    $objController->produto_Margem($limitePercentual, $id_produto);
}
// clientes que mais compraram
if (isset($_POST['cliente_mais_compraram'])) {
    $limite = $_POST['limite_mais_compraram'];
    $ano_referencia = $_POST['ano_referencia'];
    $mes_referencia = $_POST['mes_referencia'];
    $objController->clientes_MaisCompraram($ano_referencia, $mes_referencia, $limite);
}

// Auditoria

// Card 1: Auditorias Gerais (últimos 7 dias)
if (isset($_POST['auditorias_gerais'])) {
    $objController->listar_Auditorias();
}
// Card 2: Auditorias por Usuário
if (isset($_POST['auditorias_por_usuario']) && !empty($_POST['id_usuario'])) {
    $id_usuario = $_POST['id_usuario'];
    $objController->listar_AuditoriasPorUsuario($id_usuario);
}
// Card 3: Auditorias por Ação
if (isset($_POST['auditorias_por_acao']) && !empty($_POST['acao_auditoria'])) {
    $acao = $_POST['acao_auditoria'];
    $objController->listar_AuditoriasPorAcao($acao);
}
// Card 4: Auditorias por Período
if (isset($_POST['auditorias_por_periodo']) && !empty($_POST['data_inicio_auditoria']) && !empty($_POST['data_fim_auditoria'])) {
    $data_inicio = $_POST['data_inicio_auditoria'];
    $data_fim = $_POST['data_fim_auditoria'];
    $objController->listar_AuditoriasPorPeriodo($data_inicio, $data_fim);
}
// Card 6: Auditorias por Tabela e Período
if (isset($_POST['auditorias_tabela_periodo']) && !empty($_POST['tabela_periodo']) && !empty($_POST['data_inicio_periodo']) && !empty($_POST['data_fim_periodo'])) {
    $tabela = $_POST['tabela_periodo'];
    $data_inicio = $_POST['data_inicio_periodo'];
    $data_fim = $_POST['data_fim_periodo'];
    $objController->listar_AuditoriasTabelaPeriodo($tabela, $data_inicio, $data_fim);
}
// Card 7: Auditorias por Usuário e Período
if (isset($_POST['auditorias_usuario_periodo']) && !empty($_POST['id_usuario']) && !empty($_POST['data_inicio_usuario']) && !empty($_POST['data_fim_usuario'])) {
    $id_usuario = $_POST['id_usuario'];
    $data_inicio = $_POST['data_inicio_usuario'];
    $data_fim = $_POST['data_fim_usuario'];
    $objController->listar_AuditoriasUsuarioPeriodo($id_usuario, $data_inicio, $data_fim);
}


// Card 5: Auditorias por Usuário e Ação
if (isset($_POST['auditorias_usuario_acao']) && !empty($_POST['id_usuario']) && !empty($_POST['acao_usuario'])) {
    $id_usuario = $_POST['id_usuario'];
    $acao = $_POST['acao_usuario'];
    $objController->listar_AuditoriasUsuarioAcao($id_usuario, $acao);
}
// Card 8: Auditorias por Usuário, Ação e Período
if (isset($_POST['auditorias_usuario_acao_periodo']) && !empty($_POST['id_usuario']) && !empty($_POST['acao_usuario_periodo']) && !empty($_POST['data_inicio_total']) && !empty($_POST['data_fim_total'])) {
    $id_usuario = $_POST['id_usuario'];
    $acao = $_POST['acao_usuario_periodo'];
    $data_inicio = $_POST['data_inicio_total'];
    $data_fim = $_POST['data_fim_total'];
    $objController->listar_AuditoriasUsuarioAcaoPeriodo($id_usuario, $acao, $data_inicio, $data_fim);
}

// DASHBOARD
if (isset($_POST['action']) && $_POST['action'] === "dashboardDados") {
    liberarBloqueioSessao();
    $objController->dashboardDados();
}
