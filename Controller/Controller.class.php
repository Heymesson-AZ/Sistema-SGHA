<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Dompdf\Dompdf;

// classe de controle
class Controller
{
    // Cache em memória por requisição para evitar consultas repetidas ao montar múltiplos selects na mesma View
    private $cacheUsuarios = null;
    private $cacheFormasPagamento = null;

    // Limite padrão por lote nas consultas gerais com botão "Carregar mais"
    private const LIMITE_PAGINA_CONSULTA = 20;
    private $paginacaoConsulta = [];

    // Configurações do cookie seguro de sessão persistente ("Manter logado")
    private const COOKIE_MANTER_LOGADO = 'sgha_manter_logado';
    private const DIAS_MANTER_LOGADO = 30;

    /**
     * Valida a política de senha do Sistema SGHA:
     * - Entre 8 e 12 caracteres (sem espaços)
     * - Pelo menos 1 letra maiúscula
     * - Pelo menos 1 número
     * - Pelo menos 1 símbolo
     *
     * @param string $senha
     * @return bool
     */
    public static function validarPoliticaSenha($senha): bool
    {
        if (!is_string($senha)) {
            return false;
        }
        $tamanho = mb_strlen($senha, 'UTF-8');
        if ($tamanho < 8 || $tamanho > 12) {
            return false;
        }
        if (preg_match('/\s/u', $senha)) {
            return false;
        }
        return (bool)(
            preg_match('/[A-Z]/', $senha) &&
            preg_match('/[0-9]/', $senha) &&
            preg_match('/[^A-Za-z0-9\s]/u', $senha)
        );
    }

    /**
     * Mensagem padronizada de orientação da política de senha.
     */
    public static function mensagemPoliticaSenha(): string
    {
        return "A senha deve ter entre 8 e 12 caracteres (sem espaços), contendo pelo menos uma letra maiúscula, um número e um símbolo.";
    }

    /**
     * Define o cookie HttpOnly da opção "Manter logado".
     */
    private function definirCookieManterLogado(string $valor, int $expiraTs): void
    {
        if (headers_sent()) {
            return;
        }
        $ehHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443);

        setcookie(self::COOKIE_MANTER_LOGADO, $valor, [
            'expires'  => $expiraTs,
            'path'     => '/',
            'secure'   => $ehHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE_MANTER_LOGADO] = $valor;
    }

    /**
     * Revoga o token no banco (se existir) e remove o cookie "Manter logado" do navegador.
     */
    public function limparCookieManterLogado(): void
    {
        if (!empty($_COOKIE[self::COOKIE_MANTER_LOGADO])) {
            $objUsuario = new Usuario();
            $objUsuario->revogarTokenManterLogado($_COOKIE[self::COOKIE_MANTER_LOGADO]);
        }
        if (!headers_sent()) {
            $ehHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443);

            setcookie(self::COOKIE_MANTER_LOGADO, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $ehHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::COOKIE_MANTER_LOGADO]);
    }

    /**
     * Tenta restaurar automaticamente a sessão a partir do cookie "Manter logado".
     * Realiza rotação do token a cada uso para proteger contra reutilização indevida.
     */
    public function tentarLoginPorCookie(): bool
    {
        if (empty($_COOKIE[self::COOKIE_MANTER_LOGADO])) {
            return false;
        }

        $objUsuario = new Usuario();
        $resultado = $objUsuario->validarERotacionarTokenManterLogado(
            $_COOKIE[self::COOKIE_MANTER_LOGADO],
            self::DIAS_MANTER_LOGADO
        );

        if (!$resultado || empty($resultado['validado'])) {
            $this->limparCookieManterLogado();
            return false;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION['usuario']    = $resultado['nome'];
        $_SESSION['perfil']     = $resultado['perfil'];
        $_SESSION['id_usuario'] = $resultado['id_usuario'];

        if (!empty($resultado['cookie']) && !empty($resultado['expira_ts'])) {
            $this->definirCookieManterLogado($resultado['cookie'], (int)$resultado['expira_ts']);
        }

        return true;
    }

    /**
     * Mapeia o tipo de consulta para a chave de página usada na persistência de sessão.
     */
    private function obterPaginaConsulta(string $tipo, string $origem = ''): string
    {
        switch ($tipo) {
            case 'usuario':
            case 'perfil':
                return 'usuario';
            case 'fornecedor':
            case 'produto':
            case 'cor':
            case 'tipo_produto':
                return 'produto';
            case 'cliente':
                return 'cliente';
            case 'forma_pagamento':
                return 'pedido';
            case 'pedido':
                return $origem === 'principal' ? 'principal' : 'pedido';
            default:
                return 'principal';
        }
    }

    /**
     * Remove a consulta ativa salva em sessão para uma página específica.
     */
    public function limparConsultaAtiva(string $pagina): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        if (isset($_SESSION['sgha_ultima_consulta'][$pagina])) {
            unset($_SESSION['sgha_ultima_consulta'][$pagina]);
        }
    }

    /**
     * Limpa todas as consultas ativas salvas na sessão (usado ao mudar de página pelo menu/navegação).
     */
    public function limparTodasConsultasAtivas(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        unset($_SESSION['sgha_ultima_consulta']);
    }

    /**
     * Atualiza na sessão a quantidade de registros já exibidos após clicar em "Carregar mais",
     * preservando a paginação expandida caso o usuário execute ações na tabela.
     */
    public function atualizarLimiteConsultaAtiva(string $tipo, int $novoLimite, string $origem = ''): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        $pagina = $this->obterPaginaConsulta($tipo, $origem);
        if (
            isset($_SESSION['sgha_ultima_consulta'][$pagina]) &&
            ($_SESSION['sgha_ultima_consulta'][$pagina]['tipo'] ?? '') === $tipo
        ) {
            $_SESSION['sgha_ultima_consulta'][$pagina]['limite'] = max(
                self::LIMITE_PAGINA_CONSULTA,
                min(200, $novoLimite)
            );
        }
    }

    /**
     * Registra metadados de paginação para exibir a barra "Carregar mais" abaixo da tabela
     * e persiste automaticamente os filtros da consulta ativa na sessão para sobreviver a ações.
     */
    private function registrarPaginacao(string $tipo, array $filtros, int $carregados, int $total, string $origem = '', bool $salvarSessao = true): void
    {
        $this->paginacaoConsulta[$tipo] = [
            'tipo'       => $tipo,
            'filtros'    => $filtros,
            'carregados' => $carregados,
            'total'      => $total,
            'limite'     => self::LIMITE_PAGINA_CONSULTA,
            'origem'     => $origem,
        ];

        if ($salvarSessao) {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                @session_start();
            }
            $pagina = $this->obterPaginaConsulta($tipo, $origem);
            // Mantém apenas a consulta da página atual ativa na sessão
            $_SESSION['sgha_ultima_consulta'] = [
                $pagina => [
                    'tipo'    => $tipo,
                    'filtros' => $filtros,
                    'limite'  => max(self::LIMITE_PAGINA_CONSULTA, min(200, $carregados)),
                    'origem'  => $origem,
                ],
            ];
        }
    }

    /**
     * Restaura automaticamente a última consulta ativa da página com dados atualizados do banco,
     * permitindo realizar múltiplas ações (alterar, aprovar, excluir, trocar senha etc.) sem perder a tabela.
     *
     * @param string $pagina Chave da página ('cliente', 'pedido', 'principal', 'produto', 'usuario').
     * @return array<string, mixed> Mapa com a variável esperada pela View (ex.: ['pedidos' => [...]]).
     */
    public function restaurarConsultaAtiva(string $pagina): array
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        if (empty($_SESSION['sgha_ultima_consulta'][$pagina]) || !is_array($_SESSION['sgha_ultima_consulta'][$pagina])) {
            return [];
        }

        $salva   = $_SESSION['sgha_ultima_consulta'][$pagina];
        $tipo    = (string)($salva['tipo'] ?? '');
        $filtros = is_array($salva['filtros'] ?? null) ? $salva['filtros'] : [];
        $limite  = max(self::LIMITE_PAGINA_CONSULTA, min(200, (int)($salva['limite'] ?? self::LIMITE_PAGINA_CONSULTA)));
        $origem  = (string)($salva['origem'] ?? ($pagina === 'principal' ? 'principal' : ''));

        $itens = [];
        $total = 0;
        $chaveView = '';

        switch ($tipo) {
            case 'cliente':
                $obj = new Cliente();
                $nf = $filtros['nome_fantasia'] ?? '';
                $rs = $filtros['razao_social'] ?? '';
                $cn = $filtros['cnpj_cliente'] ?? '';
                $total = $obj->contarClientes($nf, $rs, $cn);
                $itens = $obj->consultarCliente($nf, $rs, $cn, $limite, 0) ?: [];
                $chaveView = 'cliente';
                break;

            case 'produto':
                $obj = new Produto();
                $np = $filtros['nome_produto'] ?? '';
                $tp = $filtros['id_tipo_produto'] ?? '';
                $cr = $filtros['id_cor'] ?? '';
                $fn = $filtros['id_fornecedor'] ?? '';
                $total = $obj->contarProdutos($np, $tp, $cr, $fn);
                $itens = $obj->consultarProduto($np, $tp, $cr, $fn, $limite, 0) ?: [];
                $chaveView = 'produto';
                break;

            case 'fornecedor':
                $obj = new Fornecedor();
                $rs = $filtros['razao_social'] ?? null;
                $total = $obj->contarFornecedores($rs);
                $itens = $obj->consultarFornecedor($rs, null, $limite, 0) ?: [];
                $chaveView = 'fornecedor';
                break;

            case 'cor':
                $obj = new Cor();
                $nc = $filtros['nome_cor'] ?? null;
                $total = $obj->contarCores($nc);
                $itens = $obj->consultarCor($nc, $limite, 0) ?: [];
                $chaveView = 'cores';
                break;

            case 'tipo_produto':
                $obj = new TipoProduto();
                $nt = $filtros['nome_tipo'] ?? null;
                $total = $obj->contarTipos($nt);
                $itens = $obj->consultarTipo($nt, $limite, 0) ?: [];
                $chaveView = 'tiposProduto';
                break;

            case 'usuario':
                $obj = new Usuario();
                $nu = $filtros['nome_usuario'] ?? '';
                $ip = $filtros['id_perfil'] ?? '';
                $total = $obj->contarUsuarios($nu, $ip);
                $itens = $obj->ConsultarUsuario($nu, $ip, $limite, 0) ?: [];
                $chaveView = 'resultado';
                break;

            case 'perfil':
                $obj = new Perfil();
                $pu = $filtros['perfil_usuario'] ?? null;
                $total = $obj->contarPerfis($pu);
                $itens = $obj->consultarPerfil($pu, $limite, 0) ?: [];
                $chaveView = 'perfil';
                break;

            case 'forma_pagamento':
                $obj = new FormaPagamento();
                $desc = $filtros['descricao'] ?? null;
                $total = $obj->contarFormasPagamento($desc);
                $itens = $obj->consultarFormaPagamento($desc, $limite, 0) ?: [];
                $chaveView = 'formas_pagamento';
                break;

            case 'pedido':
                $obj = new Pedido();
                $np = $filtros['numero_pedido'] ?? '';
                $ic = $filtros['id_cliente'] ?? '';
                $cn = $filtros['cliente_nome'] ?? '';
                $st = $filtros['status_pedido'] ?? '';
                $dp = $filtros['data_pedido'] ?? '';
                $fp = $filtros['id_forma_pagamento'] ?? '';
                $total = $obj->contarPedidos($np, $ic, $st, $dp, $fp, $cn);
                $itens = $obj->consultarPedido($np, $ic, $st, $dp, $fp, $cn, $limite, 0) ?: [];
                $chaveView = 'pedidos';
                break;

            default:
                $this->limparConsultaAtiva($pagina);
                return [];
        }

        if (empty($itens)) {
            // Caso o último registro visível tenha sido excluído ou não corresponda mais ao filtro
            $this->limparConsultaAtiva($pagina);
            return [];
        }

        $this->registrarPaginacao($tipo, $filtros, count($itens), $total, $origem, false);
        return [$chaveView => $itens];
    }

    /**
     * Renderiza o indicador "Exibindo X de Y registros", o botão "Carregar mais"
     * e a ação rápida "Fechar consulta" para ocultar a tabela quando o usuário desejar.
     */
    private function renderizarBarraCarregarMais(string $tipo, string $tbodyId): void
    {
        if (empty($this->paginacaoConsulta[$tipo])) {
            return;
        }
        $meta       = $this->paginacaoConsulta[$tipo];
        $carregados = (int)$meta['carregados'];
        $total      = (int)$meta['total'];
        $limite     = (int)$meta['limite'];
        $restantes  = max(0, $total - $carregados);
        $proximo    = min($limite, $restantes);
        $filtrosEsc = htmlspecialchars(json_encode($meta['filtros'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        $origemEsc  = htmlspecialchars((string)$meta['origem'], ENT_QUOTES, 'UTF-8');
        $paginaLimpar = htmlspecialchars($this->obterPaginaConsulta($tipo, (string)$meta['origem']), ENT_QUOTES, 'UTF-8');

        print '<div class="sgha-load-more-bar" data-sgha-paginacao="' . htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') . '">';
        print '  <div class="sgha-load-more-info">Exibindo <strong class="sgha-load-more-count">' . $carregados . '</strong> de <strong>' . $total . '</strong> registro' . ($total === 1 ? '' : 's') . '</div>';
        print '  <div class="d-flex flex-wrap justify-content-center align-items-center gap-2">';
        if ($restantes > 0) {
            print '  <button type="button" class="btn btn-outline-primary btn-sm px-4 sgha-btn-carregar-mais"'
                . ' data-tipo="' . htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-tbody="' . htmlspecialchars($tbodyId, ENT_QUOTES, 'UTF-8') . '"'
                . ' data-offset="' . $carregados . '"'
                . ' data-limite="' . $limite . '"'
                . ' data-total="' . $total . '"'
                . ' data-origem="' . $origemEsc . '"'
                . ' data-filtros="' . $filtrosEsc . '">';
            print '    <i class="bi bi-arrow-down-circle me-1"></i>Carregar mais (+' . $proximo . ')';
            print '  </button>';
        }
        print '  <a href="index.php?limpar_consulta=' . $paginaLimpar . '" class="btn btn-outline-secondary btn-sm px-3" title="Limpar e ocultar os resultados desta consulta">';
        print '    <i class="bi bi-x-circle me-1"></i>Fechar consulta';
        print '  </a>';
        print '  </div>';
        print '</div>';
    }

    /**
     * Endpoint AJAX unificado para carregar o próximo lote (LIMIT/OFFSET) de qualquer
     * consulta geral, retornando somente as novas linhas HTML da tabela e as modais
     * correspondentes àquele lote.
     */
    public function carregarMaisConsulta(string $tipo, array $filtros, int $offset, int $limite, string $origem = ''): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $limite = max(1, min(50, $limite));
        $offset = max(0, $offset);

        $rowsHtml   = '';
        $modalsHtml = '';
        $total      = 0;
        $loteQtd    = 0;

        // Evita reimprimir a barra de paginação dentro do trecho de linhas AJAX
        $paginacaoBackup = $this->paginacaoConsulta;
        $this->paginacaoConsulta = [];

        try {
            switch ($tipo) {
                case 'cliente':
                    $obj = new Cliente();
                    $nf = $filtros['nome_fantasia'] ?? '';
                    $rs = $filtros['razao_social'] ?? '';
                    $cn = $filtros['cnpj_cliente'] ?? '';
                    $total = $obj->contarClientes($nf, $rs, $cn);
                    $itens = $obj->consultarCliente($nf, $rs, $cn, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultarCliente($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modal_AlterarCliente(
                                $valor->id_cliente,
                                $valor->nome_representante,
                                $valor->razao_social,
                                $valor->nome_fantasia,
                                $valor->cnpj_cliente,
                                $valor->email,
                                $valor->limite_credito,
                                $valor->inscricao_estadual,
                                $valor->telefones,
                                $valor->cidade,
                                $valor->estado,
                                $valor->bairro,
                                $valor->cep,
                                $valor->complemento
                            );
                            $this->modal_ExcluirCliente($valor->id_cliente, $valor->nome_fantasia);
                        }
                        $this->modalDetalhesCliente($itens);
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'produto':
                    $obj = new Produto();
                    $np = $filtros['nome_produto'] ?? '';
                    $tp = $filtros['id_tipo_produto'] ?? '';
                    $cr = $filtros['id_cor'] ?? '';
                    $fn = $filtros['id_fornecedor'] ?? '';
                    $total = $obj->contarProdutos($np, $tp, $cr, $fn);
                    $itens = $obj->consultarProduto($np, $tp, $cr, $fn, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultarProduto($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modalAlterarProduto(
                                $valor->id_produto,
                                $valor->nome_produto,
                                $valor->tipo_produto,
                                $valor->id_tipo_produto,
                                $valor->id_cor,
                                $valor->cor,
                                $valor->composicao,
                                $valor->quantidade,
                                $valor->quantidade_minima,
                                $valor->largura,
                                $valor->custo_compra,
                                $valor->valor_venda,
                                $valor->data_compra,
                                $valor->ncm_produto,
                                $valor->fornecedor,
                                $valor->img_produto,
                                $valor->id_fornecedor
                            );
                            $this->modalExcluirProduto($valor->id_produto, $valor->nome_produto);
                        }
                        $this->modalDetalhesProduto($itens);
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'fornecedor':
                    $obj = new Fornecedor();
                    $rs = $filtros['razao_social'] ?? null;
                    $total = $obj->contarFornecedores($rs);
                    $itens = $obj->consultarFornecedor($rs, null, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultarFornecedor($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modal_AlterarFornecedor($valor->id_fornecedor, $valor->razao_social, $valor->cnpj_fornecedor, $valor->email, $valor->telefones);
                            $this->modalExcluirFornecedor($valor->id_fornecedor, $valor->razao_social);
                        }
                        $this->modalDetalhesFornecedor($itens);
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'cor':
                    $obj = new Cor();
                    $nc = $filtros['nome_cor'] ?? null;
                    $total = $obj->contarCores($nc);
                    $itens = $obj->consultarCor($nc, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultaCor($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modalAlterarCor($valor->id_cor, $valor->nome_cor);
                            $this->modalExcluirCor($valor->id_cor, $valor->nome_cor);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'tipo_produto':
                    $obj = new TipoProduto();
                    $nt = $filtros['nome_tipo'] ?? null;
                    $total = $obj->contarTipos($nt);
                    $itens = $obj->consultarTipo($nt, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultaTipoProduto($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modalAlterarTipoProduto($valor->id_tipo_produto, $valor->nome_tipo);
                            $this->modalExcluirTipoProduto($valor->id_tipo_produto, $valor->nome_tipo);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'usuario':
                    $obj = new Usuario();
                    $nu = $filtros['nome_usuario'] ?? '';
                    $ip = $filtros['id_perfil'] ?? '';
                    $total = $obj->contarUsuarios($nu, $ip);
                    $itens = $obj->ConsultarUsuario($nu, $ip, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultaUsuario($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modal_AlterarUsuario($valor->id_usuario, $valor->nome_usuario, $valor->email, $valor->id_perfil, $valor->cpf, $valor->telefone);
                            $this->modalExcluirUsuario($valor->id_usuario, $valor->nome_usuario);
                            $this->modalAlterarSenha($valor->id_usuario, $valor->nome_usuario);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'perfil':
                    $obj = new Perfil();
                    $pu = $filtros['perfil_usuario'] ?? null;
                    $total = $obj->contarPerfis($pu);
                    $itens = $obj->consultarPerfil($pu, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultaPerfil($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modalAlterarPerfil($valor->id_perfil, $valor->perfil_usuario);
                            $this->modalExcluirPerfil($valor->id_perfil, $valor->perfil_usuario);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'forma_pagamento':
                    $obj = new FormaPagamento();
                    $desc = $filtros['descricao'] ?? null;
                    $total = $obj->contarFormasPagamento($desc);
                    $itens = $obj->consultarFormaPagamento($desc, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultarForma_Pagamento($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        foreach ($itens as $valor) {
                            $this->modalAlterarForma_Pagamento($valor->id_forma_pagamento, $valor->descricao);
                            $this->modalExcluirForma_Pagamento($valor->id_forma_pagamento, $valor->descricao);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                case 'pedido':
                    $obj = new Pedido();
                    $np = $filtros['numero_pedido'] ?? '';
                    $ic = $filtros['id_cliente'] ?? '';
                    $cn = $filtros['cliente_nome'] ?? '';
                    $st = $filtros['status_pedido'] ?? '';
                    $dp = $filtros['data_pedido'] ?? '';
                    $fp = $filtros['id_forma_pagamento'] ?? '';
                    $orig = $origem !== '' ? $origem : 'pedido';
                    $total = $obj->contarPedidos($np, $ic, $st, $dp, $fp, $cn);
                    $itens = $obj->consultarPedido($np, $ic, $st, $dp, $fp, $cn, $limite, $offset) ?: [];
                    $loteQtd = count($itens);
                    if ($loteQtd > 0) {
                        ob_start();
                        $this->tabelaConsultar_Pedido($itens);
                        $tabelaHtml = ob_get_clean();
                        if (preg_match('/<tbody[^>]*>(.*?)<\/tbody>/s', $tabelaHtml, $m)) {
                            $rowsHtml = $m[1];
                        }
                        ob_start();
                        $this->modalDetalhesPedido($itens);
                        $this->modalAlterarPedido($itens, $orig);
                        foreach ($itens as $valor) {
                            $this->modalExcluirPedido($orig, $valor['id_pedido'], $valor['numero_pedido'], $valor['nome_fantasia']);
                            $this->modalAprovarPedido($orig, $valor['id_pedido'], $valor['numero_pedido'], $valor['nome_fantasia']);
                            $this->modalFinalizarPedido($orig, $valor['id_pedido'], $valor['numero_pedido'], $valor['nome_fantasia']);
                            $this->modalCancelarPedido($orig, $valor['id_pedido'], $valor['numero_pedido'], $valor['nome_fantasia']);
                        }
                        $modalsHtml = ob_get_clean();
                    }
                    break;

                default:
                    $this->paginacaoConsulta = $paginacaoBackup;
                    http_response_code(400);
                    header('Content-Type: application/json; charset=utf-8');
                    print json_encode(['ok' => false, 'mensagem' => 'Tipo de consulta inválido.']);
                    return;
            }
        } finally {
            $this->paginacaoConsulta = $paginacaoBackup;
        }

        $novoOffset = $offset + $loteQtd;
        header('Content-Type: application/json; charset=utf-8');
        print json_encode([
            'ok'             => true,
            'rowsHtml'       => $rowsHtml,
            'modalsHtml'     => $modalsHtml,
            'carregadosLote' => $loteQtd,
            'novoOffset'     => $novoOffset,
            'total'          => $total,
            'temMais'        => $novoOffset < $total,
        ]);
    }

    // metodo de redirecionar paginas no sistema
    public function redirecionar($pagina)
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $paginasPermitidas = [
            'principal',
            'cliente',
            'produto',
            'usuario',
            'pedido',
            'relatorios',
            'auditoria',
            'sobre',
            'sair'
        ];

        if (!in_array($pagina, $paginasPermitidas, true)) {
            $pagina = 'principal';
        }

        // Ao navegar para outra página (ou recarregar pelo menu), limpa consultas persistidas de páginas anteriores
        $this->limparTodasConsultasAtivas();

        // Controle de acesso por perfil (além da ocultação no menu)
        $paginasAdmin = ['usuario', 'pedido', 'relatorios'];
        if (in_array($pagina, $paginasAdmin, true) && !$this->temPermissao(['Administrador', 'Administrador Master'])) {
            $menu = $this->menu();
            include_once 'View/principal.php';
            $this->mostrarMensagemErro("Acesso negado: você não tem permissão para acessar esta página.");
            return;
        }
        if ($pagina === 'auditoria' && !$this->temPermissao(['Administrador Master'])) {
            $menu = $this->menu();
            include_once 'View/principal.php';
            $this->mostrarMensagemErro("Acesso negado: apenas Administrador Master pode acessar Auditoria.");
            return;
        }

        $menu = $this->menu();
        include_once 'View/' . $pagina . '.php';
    }
    // calendario
    public function calendario()
    {
        date_default_timezone_set('America/Sao_Paulo');

        $diaAtual = date('j');
        $mesAtual = date('n');
        $anoAtual = date('Y');
        $dataHoraAtual = date('d/m/Y H:i');

        $meses = [
            1 => 'Janeiro',
            'Fevereiro',
            'Março',
            'Abril',
            'Maio',
            'Junho',
            'Julho',
            'Agosto',
            'Setembro',
            'Outubro',
            'Novembro',
            'Dezembro'
        ];
        $diasSemana = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

        $primeiroDia = mktime(0, 0, 0, $mesAtual, 1, $anoAtual);
        $diasNoMes = date('t', $primeiroDia);
        $diaSemana = date('w', $primeiroDia);

        $html = "<div class='container-fluid'>";
        $html .= "<div class='text-center mb-3'>";
        $html .= "<h4 class='text-primary'>{$meses[$mesAtual]} de $anoAtual</h4>";
        $html .= "<p class='text-muted'><i class='far fa-clock me-1'></i>$dataHoraAtual</p>";
        $html .= "</div>";

        $html .= "<div class='d-flex justify-content-center'>";
        $html .= "<table class='table table-bordered text-center shadow-sm' style='width: 100%; max-width: 700px; font-size: 1rem;'>";
        $html .= "<thead class='table-light'><tr>";
        foreach ($diasSemana as $i => $dia) {
            $classe = ($i == 0 || $i == 6) ? 'text-danger fw-semibold' : 'fw-semibold';
            $html .= "<th class='$classe py-2'>$dia</th>";
        }
        $html .= "</tr></thead><tbody><tr>";

        for ($i = 0; $i < $diaSemana; $i++) {
            $html .= "<td class='py-3'></td>";
        }

        for ($dia = 1; $dia <= $diasNoMes; $dia++) {
            $classe = ($dia == $diaAtual) ? 'bg-warning text-dark fw-bold rounded-2' : '';
            $html .= "<td class='$classe py-3'>$dia</td>";

            $diaSemana++;
            if ($diaSemana == 7) {
                $diaSemana = 0;
                $html .= "</tr><tr>";
            }
        }

        while ($diaSemana > 0 && $diaSemana < 7) {
            $html .= "<td class='py-3'></td>";
            $diaSemana++;
        }

        $html .= "</tr></tbody></table></div></div>";

        return $html;
    }

    /**
     * Gera a modal padronizada de Calendário reutilizada por todas as Views do sistema.
     * Evita duplicação da estrutura HTML da modal nas páginas.
     */
    public function modalCalendario()
    {
        print '<div class="modal fade sgha-modal" id="modalCalendario" tabindex="-1" aria-labelledby="modalCalendarioLabel" aria-hidden="true">';
        print '  <div class="modal-dialog modal-lg modal-dialog-centered">';
        print '    <div class="modal-content">';
        print '      <div class="modal-header sgha-modal-header--primary">';
        print '        <h5 class="modal-title" id="modalCalendarioLabel"><i class="bi bi-calendar3"></i> Calendário do Mês</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';
        print '      <div class="modal-body">';
        print          $this->calendario();
        print '      </div>';
        print '      <div class="modal-footer">';
        print '        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>';
        print '      </div>';
        print '    </div>';
        print '  </div>';
        print '</div>';
    }
    // metodo do layout do pdf de pedidos
    public function gerarPdfPedidos(array $pedidos): void
    {
        if (empty($pedidos)) {
            echo "Nenhum pedido para gerar PDF.";
            return;
        }
        mb_internal_encoding('UTF-8');
        mb_http_output('UTF-8');

        // Agrupar itens por pedido
        $pedidosAgrupados = [];
        foreach ($pedidos as $pedido) {
            $id = $pedido->numero_pedido; // agrupar pelo número do pedido
            if (!isset($pedidosAgrupados[$id])) {
                $pedidosAgrupados[$id] = [
                    'dados' => $pedido,
                    'itens' => [],
                ];
            }
            if (!empty($pedido->id_item_pedido)) {
                $pedidosAgrupados[$id]['itens'][] = [
                    'nome_produto'   => $pedido->nome_produto ?? '',
                    'quantidade'     => $pedido->quantidade ?? 0,
                    'valor_unitario' => $pedido->valor_unitario ?? 0,
                    'totalValor_produto'  => $pedido->totalValor_produto ?? 0,
                    'largura'        => $pedido->largura ?? '',
                    'cor'            => $pedido->cor ?? '',
                ];
            }
        }

        // HTML estilizado
        $html = '<!DOCTYPE html>
        <html lang="pt-BR">
        <head>
            <meta charset="UTF-8">
            <style>
                body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #333; margin: 20px; }
                .topo { display: flex; justify-content: space-between; margin-bottom: 10px; }
                .topo .legenda { font-size: 16px; font-weight: bold; color: #2E86C1; }
                .topo .data-hora { font-size: 11px; color: #666; }
                .pedido-info { margin-bottom: 12px; }
                .pedido-info div { margin-bottom: 4px; }
                table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                th, td { border: 1px solid #bbb; padding: 6px; text-align: left; vertical-align: top; }
                th { background-color: #f2f2f2; font-weight: bold; text-transform: uppercase; font-size: 11px; }
                tr:nth-child(even) { background-color: #f9f9f9; }
                .valor-total { text-align: right; font-weight: bold; font-size: 13px; margin-top: 12px; color: #1E8449; }
                hr { margin: 30px 0; border: none; border-top: 1px solid #ccc; }
            </style>
            </head>
            <body>';

        $html .= '<div class="topo">
            <div class="legenda">Pedido de Venda</div>
            </div>';

        foreach ($pedidosAgrupados as $pedidoAgrupado) {
            $pedido = $pedidoAgrupado['dados'];
            $itens  = $pedidoAgrupado['itens'];

            // aplicar máscara no CNPJ
            $pedido->cnpj_cliente = $this->aplicarMascaraCNPJ($pedido->cnpj_cliente);
            // nome do Vendedor
            $nomeUsuario = explode(" ", $pedido->nome_usuario)[0];

            // data e hora formatada
            $pedido->data_pedido = date('d/m/Y H:i:s', strtotime($pedido->data_pedido));
            // Cabeçalho do pedido
            $html .= '<div class="pedido-info">
                <div><strong>Número do Pedido:</strong> ' . htmlspecialchars($pedido->numero_pedido ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>Data do Pedido:</strong> ' . htmlspecialchars($pedido->data_pedido ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>Status do Pedido:</strong> ' . htmlspecialchars($pedido->status_pedido ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>Cliente:</strong> ' . htmlspecialchars($pedido->nome_fantasia ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>CNPJ:</strong> ' . htmlspecialchars($pedido->cnpj_cliente ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>Forma de Pagamento:</strong> ' . htmlspecialchars($pedido->descricao ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                <div><strong>Vendedor:</strong> ' . htmlspecialchars($nomeUsuario ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                </div>';

            // Tabela de itens
            $html .= '<table>
                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Cor</th>
                        <th>Largura</th>
                        <th>Quantidade (m)</th>
                        <th>Valor Unitário</th>
                        <th>Total Produto</th>
                    </tr>
                </thead>
                <tbody>';

            foreach ($itens as $item) {
                $html .= '<tr>
                    <td>' . htmlspecialchars($item['nome_produto'], ENT_QUOTES, 'UTF-8') . '</td>
                    <td>' . htmlspecialchars($item['cor'], ENT_QUOTES, 'UTF-8') . '</td>
                    <td>' . htmlspecialchars($item['largura'], ENT_QUOTES, 'UTF-8') . ' m</td>
                    <td>' . (float)$item['quantidade'] . ' m</td>
                    <td>R$ ' . number_format((float)$item['valor_unitario'], 2, ',', '.') . '</td>
                    <td>R$ ' . number_format((float)$item['totalValor_produto'], 2, ',', '.') . '</td>
                </tr>';
            }

            $html .= '</tbody></table>';
            // Rodapé com totais

            $valorFrete = isset($pedido->valor_frete) && is_numeric($pedido->valor_frete) ? (float)$pedido->valor_frete : 0;


            // Mostrar frete somente se existir
            if ($valorFrete > 0) {

                // Valor total dos produtos (sem frete)
                $html .= '<div class="valor-total">Valor Total dos Produtos: R$ ' .
                    number_format((float)($pedido->valor_total - $valorFrete), 2, ',', '.') . '</div>';

                $html .= '<div class="valor-total">Frete: R$ ' .
                    number_format($valorFrete, 2, ',', '.') . '</div>';
            }

            // Valor total do pedido (já incluindo frete)
            $html .= '<div class="valor-total">Valor Total do Pedido: R$ ' .
                number_format((float)$pedido->valor_total, 2, ',', '.') . '</div>';

            $html .= '<hr>';
        }
        $html .= '</body></html>';

        // Configurações do Dompdf
        $options = new \Dompdf\Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');

        if (ob_get_length()) {
            ob_end_clean();
        }

        // Gera o PDF
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="pedido_' . $pedido->numero_pedido . '.pdf"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');

        $dompdf->render();
        print $dompdf->output();
        exit;
    }

    // método de gerar pdf
    public function imprimirPedido($numero_pedido)
    {
        $objPedido = new Pedido();
        $pedidos = $objPedido->buscarPedidosPorNumero($numero_pedido);
        if (!empty($pedidos)) {
            $this->gerarPdfPedidos($pedidos);
        } else {
            // Carregar o menu
            $menu = $this->menu();
            // Inclui a view principal
            include_once 'View/principal.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao buscar pedido");
        }
    }
    // validar usuario (com suporte à opção "Manter logado")
    public function validar($cpf, $senha, $manterLogado = false)
    {
        // Instancia a classe Usuario
        $objUsuario = new Usuario();
        // Valida o usuário usando o método que revisamos
        $resultado = $objUsuario->validarLogin($cpf, $senha);
        if ($resultado['validado'] === true) {
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            session_regenerate_id(true);
            // Seta variáveis de sessão
            $_SESSION['usuario']    = $resultado['nome'];
            $_SESSION['perfil']     = $resultado['perfil'];
            $_SESSION['id_usuario'] = $resultado['id_usuario'];

            // Gerencia token persistente conforme escolha do usuário
            if ($manterLogado) {
                $token = $objUsuario->criarTokenManterLogado($resultado['id_usuario'], self::DIAS_MANTER_LOGADO);
                if ($token && !empty($token['cookie'])) {
                    $this->definirCookieManterLogado($token['cookie'], (int)$token['expira_ts']);
                }
            } else {
                $this->limparCookieManterLogado();
            }

            // Monta o menu
            $menu = $this->menu();
            // Carrega a view principal
            include_once 'View/principal.php';
        } else {
            // Usuário ou senha inválidos: volta para login com mensagem
            // limpando o chache do navegador
            header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
            header("Cache-Control: post-check=0, pre-check=0", false);
            header("Pragma: no-cache");

            include_once 'login.php';
            $this->mostrarMensagemErro("Login ou senha inválida");
        }
    }

    // validar sessao (tenta restaurar sessão via cookie seguro "Manter logado" quando aplicável)
    public function validarSessao()
    {
        // limpar cache do navegador
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        // verifica se sessão está iniciada; caso contrário tenta login persistente
        if (!isset($_SESSION['usuario']) || !isset($_SESSION['perfil'])) {
            if ($this->tentarLoginPorCookie()) {
                return;
            }

            // se for uma chamada de API, não redireciona
            if (defined('IS_API_CALL') && IS_API_CALL === true) {
                http_response_code(401);
                echo json_encode([
                    'sucesso' => false,
                    'erro' => 'Sessão expirada ou não autenticada.'
                ]);
                exit;
            } else {
                // se for acesso normal (via navegador), redireciona
                header("Location: login.php");
                exit;
            }
        }
    }

    // validar cpf
    public function validarCPF($cpf)
    {
        // Remove caracteres não numéricos
        $cpf = preg_replace('/\D/', '', $cpf);

        // Verifica se tem 11 dígitos
        if (strlen($cpf) != 11) {
            return false;
        }

        // Evita CPFs com todos os dígitos iguais (ex: 00000000000)
        if (preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        // Validação dos dígitos verificadores
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += $cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ($cpf[$t] != $digito) {
                return false;
            }
        }
        return true;
    }
    // validar cnpj
    public function validarCNPJ($cnpj)
    {
        // Remove caracteres não numéricos
        $cnpj = preg_replace('/\D/', '', $cnpj);

        // Verifica se tem 14 dígitos
        if (strlen($cnpj) != 14) {
            return false;
        }

        // Evita CNPJs com todos os dígitos iguais
        if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        // Validação dos dígitos verificadores
        $pesos1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $pesos2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        // Calcula o primeiro dígito verificador
        $soma = 0;
        for ($i = 0; $i < 12; $i++) {
            $soma += $cnpj[$i] * $pesos1[$i];
        }
        $resto = $soma % 11;
        $digito1 = ($resto < 2) ? 0 : 11 - $resto;

        // Calcula o segundo dígito verificador
        $soma = 0;
        for ($i = 0; $i < 13; $i++) {
            $soma += $cnpj[$i] * $pesos2[$i];
        }
        $resto = $soma % 11;
        $digito2 = ($resto < 2) ? 0 : 11 - $resto;

        // Verifica se os dígitos conferem
        if ($cnpj[12] != $digito1 || $cnpj[13] != $digito2) {
            return false;
        }

        return true;
    }
    // permissoes do sistema
    public function temPermissao($perfisPermitidos)
    {
        $perfilAtual = strtolower(trim($_SESSION['perfil'] ?? ''));
        $perfisPermitidos = array_map('strtolower', $perfisPermitidos);
        return in_array($perfilAtual, $perfisPermitidos);
    }
    // sair do sistema
    public function logout()
    {
        // limpando o chache do navegador
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        // Revoga sempre o token e o cookie de "Manter logado" ao sair
        $this->limparCookieManterLogado();

        // Verifica se a sessão está iniciada
        if (!isset($_SESSION['usuario']) || !isset($_SESSION['perfil'])) {
            header("Location: login.php");
            exit();
        }

        // Limpa as variáveis de sessão
        unset($_SESSION['perfil']);
        unset($_SESSION['usuario']);
        unset($_SESSION['cpf_cadastro']);
        unset($_SESSION['cnpj_cadastro']);
        unset($_SESSION['produto']);
        unset($_SESSION['cnpj_cliente']);
        unset($_SESSION['mensagem_erro']);
        unset($_SESSION['mensagem_sucesso']);
        unset($_SESSION['id_usuario']);
        unset($_SESSION['sgha_ultima_consulta']);
        session_destroy(); // Destrói a sessão
        // Limpa o cache do navegador
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");
        // Redireciona para a página de login
        header("Location: login.php");
        exit();
    }
    /**
     * Helper centralizado para renderizar modais de feedback (Sucesso ou Erro).
     * Garante o mesmo padrão visual e comportamento de fechamento automático.
     *
     * @param string $titulo   Título exibido no cabeçalho da modal
     * @param string $mensagem Texto de feedback exibido ao usuário
     * @param string $tipo     Variante semântica ('success' ou 'danger')
     * @param string $icone    Classe de ícone Bootstrap Icons
     */
    private function renderModalMensagem($titulo, $mensagem, $tipo = 'success', $icone = 'bi-check-circle-fill')
    {
        $headerClass = $tipo === 'danger' ? 'sgha-modal-header--danger' : 'sgha-modal-header--success';
        $alertClass  = $tipo === 'danger' ? 'alert-danger' : 'alert-success';
        $iconBgClass = $tipo === 'danger' ? 'bg-danger bg-opacity-10 text-danger' : 'bg-success bg-opacity-10 text-success';

        print '<div class="modal fade sgha-modal" id="mensagemModal" tabindex="-1" aria-labelledby="mensagemLabel" aria-hidden="true">';
        print '  <div class="modal-dialog modal-dialog-centered">';
        print '    <div class="modal-content">';
        print '      <div class="modal-header ' . $headerClass . '">';
        print '        <h5 class="modal-title" id="mensagemLabel">';
        print '          <i class="bi ' . $icone . '"></i> ' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        print '        </h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';
        print '      <div class="modal-body text-center fs-6">';
        print '        <div class="sgha-confirm-box">';
        print '          <div class="sgha-confirm-icon ' . $iconBgClass . '"><i class="bi ' . $icone . '"></i></div>';
        print '          <div class="alert ' . $alertClass . ' mb-0 border-0 bg-opacity-75">' . $mensagem . '</div>';
        print '        </div>';
        print '      </div>';
        print '    </div>';
        print '  </div>';
        print '</div>';
        print '<script>';
        print '  document.addEventListener("DOMContentLoaded", function() {';
        print '    var modalElement = document.getElementById("mensagemModal");';
        print '    if (modalElement && typeof bootstrap !== "undefined") {';
        print '      var myModal = bootstrap.Modal.getOrCreateInstance(modalElement);';
        print '      myModal.show();';
        print '      setTimeout(function () { myModal.hide(); }, 2500);';
        print '    }';
        print '  });';
        print '</script>';
    }

    /**
     * Helper centralizado para renderizar todas as modais de confirmação de exclusão do sistema.
     * Mantém uniformidade visual, acessibilidade e proteção XSS em todas as exclusões.
     *
     * @param string $idModal      ID único do elemento modal no DOM
     * @param string $labelId      ID único do título (aria-labelledby)
     * @param string $titulo       Título exibido no cabeçalho
     * @param string $mensagemHtml Mensagem de confirmação (já com valores escapados)
     * @param array  $hiddenFields Campos ocultos [name => value] enviados no POST
     * @param string $submitName   Atributo name do botão submit
     */
    private function renderModalConfirmacaoExclusao($idModal, $labelId, $titulo, $mensagemHtml, array $hiddenFields, $submitName)
    {
        $idModalEsc = htmlspecialchars($idModal, ENT_QUOTES, 'UTF-8');
        $labelIdEsc = htmlspecialchars($labelId, ENT_QUOTES, 'UTF-8');
        $tituloEsc  = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
        $submitEsc  = htmlspecialchars($submitName, ENT_QUOTES, 'UTF-8');

        print '<div class="modal fade sgha-modal" id="' . $idModalEsc . '" tabindex="-1" aria-labelledby="' . $labelIdEsc . '" aria-hidden="true">';
        print '  <div class="modal-dialog modal-dialog-centered">';
        print '    <div class="modal-content">';
        print '      <div class="modal-header sgha-modal-header--danger">';
        print '        <h5 class="modal-title" id="' . $labelIdEsc . '"><i class="bi bi-trash3-fill"></i> ' . $tituloEsc . '</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';
        print '      <div class="modal-body">';
        print '        <div class="sgha-confirm-box">';
        print '          <div class="sgha-confirm-icon bg-danger bg-opacity-10 text-danger"><i class="bi bi-exclamation-triangle-fill"></i></div>';
        print '          <p class="mb-2">' . $mensagemHtml . '</p>';
        print '          <p class="small text-muted mb-0">Esta ação não poderá ser desfeita.</p>';
        print '        </div>';
        print '      </div>';
        print '      <form action="index.php" method="post">';
        print '        <div class="modal-footer d-flex justify-content-between">';
        foreach ($hiddenFields as $campoNome => $campoValor) {
            print '          <input type="hidden" name="' . htmlspecialchars($campoNome, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars((string)$campoValor, ENT_QUOTES, 'UTF-8') . '">';
        }
        print '          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Cancelar</button>';
        print '          <button type="submit" name="' . $submitEsc . '" class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Excluir</button>';
        print '        </div>';
        print '      </form>';
        print '    </div>';
        print '  </div>';
        print '</div>';
    }

    // modal de mensagem de sucesso
    public function mostrarMensagemSucesso($mensagem)
    {
        $this->renderModalMensagem('Sucesso', $mensagem, 'success', 'bi-check-circle-fill');
    }

    // modal de mensagem de erro
    public function mostrarMensagemErro($mensagem)
    {
        $this->renderModalMensagem('Erro', $mensagem, 'danger', 'bi-x-circle-fill');
    }

    // menu dinamico (retorna HTML válido para ser inserido dentro do <body> nas Views)
    public function menu()
    {
        // 1. Capturar e preparar as variáveis de sessão com fallback seguro
        $usuarioNome   = htmlspecialchars($_SESSION['usuario'] ?? 'Usuário', ENT_QUOTES, 'UTF-8');
        // Adiciona o perfil (com um fallback seguro)
        $perfilUsuario = htmlspecialchars($_SESSION['perfil'] ?? '', ENT_QUOTES, 'UTF-8');
        $avatarUrl     = 'https://ui-avatars.com/api/?name=' . urlencode($usuarioNome) . '&background=ffffff&color=0369a1&rounded=true&size=36';

        // Identifica a aba ativa com base na query string atual para destacar no menu
        $paginaAtual = 'principal';
        foreach (['cliente', 'produto', 'usuario', 'pedido', 'relatorios', 'auditoria', 'sobre', 'principal'] as $rota) {
            if (isset($_GET[$rota])) {
                $paginaAtual = $rota;
                break;
            }
        }

        $html  = '<header class="sgha-navbar sticky-top shadow-sm">';
        $html .= '  <nav class="container-fluid container-xl navbar navbar-expand-lg navbar-dark py-2">';

        // Logo
        $html .= '    <a class="navbar-brand fw-bold text-white d-flex align-items-center gap-2" href="index.php?principal">';
        $html .= '      <img src="assets/img/logo.jpg" alt="Logo Sistema SGHA" class="sgha-brand-logo" />';
        $html .= '      <span>Sistema SGHA</span>';
        $html .= '    </a>';

        // Botão Mobile (com atributos de acessibilidade)
        $html .= '    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Alternar navegação">';
        $html .= '      <span class="navbar-toggler-icon"></span>';
        $html .= '    </button>';

        $html .= '    <div class="collapse navbar-collapse" id="navbarNav">';

        // --- Seção do Usuário/Perfil (MOBILE ONLY) ---
        // Adiciona o nome do usuário e o perfil visível APENAS em telas pequenas (d-lg-none)
        $html .= '      <div class="d-lg-none text-white p-3 border-bottom border-white border-opacity-25 mb-2 mt-2 rounded-3 bg-white bg-opacity-10">';
        $html .= '        <div class="d-flex align-items-center">';
        $html .= '          <img src="' . $avatarUrl . '" alt="avatar" class="rounded-circle me-2 shadow-sm" width="36" height="36" />';
        $html .= '          <div>';
        $html .= '            <strong class="d-block lh-sm">' . $usuarioNome . '</strong>';
        $html .= '            <small class="text-white-50 fw-semibold">' . $perfilUsuario . '</small>';
        $html .= '          </div>';
        $html .= '        </div>';
        $html .= '      </div>';
        // ------------------------------------------------

        $html .= '      <ul class="navbar-nav d-flex align-items-lg-center gap-1 gap-lg-2 my-2 my-lg-0">';

        // Links principais (o restante do menu de links segue normal)
        $links = [
            ['principal', 'fas fa-home', 'Início'],
            ['cliente', 'fas fa-user', 'Cliente'],
            ['produto', 'fas fa-box', 'Produto']
        ];

        // Links administrativos
        if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
            $links[] = ['usuario', 'fas fa-users', 'Usuário'];
            $links[] = ['pedido', 'fas fa-shopping-bag', 'Pedidos'];
            $links[] = ['relatorios', 'fas fa-chart-bar', 'Relatórios'];
            if ($perfilUsuario === 'Administrador Master') {
                $links[] = ['auditoria', 'fas fa-shield-alt', 'Auditoria'];
            }
        }

        foreach ($links as $link) {
            $ativo = ($paginaAtual === $link[0]) ? ' active' : '';
            $html .= '        <li class="nav-item">';
            $html .= '          <a href="index.php?' . $link[0] . '" class="btn sgha-nav-btn' . $ativo . '"><i class="' . $link[1] . ' me-1"></i> ' . $link[2] . '</a>';
            $html .= '        </li>';
        }

        // Calendário
        $html .= '        <li class="nav-item">';
        $html .= '          <a href="#" class="btn sgha-nav-btn" data-bs-toggle="modal" data-bs-target="#modalCalendario">';
        $html .= '            <i class="fas fa-calendar-alt me-1"></i> Calendário';
        $html .= '          </a>';
        $html .= '        </li>';

        // Sobre o Sistema
        $sobreAtivo = ($paginaAtual === 'sobre') ? ' active' : '';
        $html .= '        <li class="nav-item">';
        $html .= '          <a href="index.php?sobre" class="btn sgha-nav-btn' . $sobreAtivo . '">';
        $html .= '            <i class="fas fa-info-circle me-1"></i> Sobre';
        $html .= '          </a>';
        $html .= '        </li>';

        // ------------------------------------------------
        // Novo item de 'Sair' para o Mobile
        // O item 'Sair' estava escondido dentro do dropdown, que não é acessível no menu colapsado (mobile).
        // Adicionei um link direto para 'Sair' apenas para mobile.
        $html .= '        <li class="nav-item d-lg-none mt-2">';
        $html .= '          <a class="btn btn-danger fw-semibold w-100" href="index.php?sair">';
        $html .= '            <i class="fas fa-sign-out-alt me-1"></i> Sair do Sistema';
        $html .= '          </a>';
        $html .= '        </li>';
        // ------------------------------------------------

        $html .= '      </ul>';

        // Container final (notificações + usuário) - Alinhar à direita
        // d-flex e ms-auto garantem que o restante do conteúdo empurre os links para a direita em telas grandes
        $html .= '      <div class="ms-auto d-flex align-items-center gap-3 mt-2 mt-lg-0">';

        // Notificações
        $html .= '        <div class="nav-item dropdown">';
        $html .= '          <a class="nav-link position-relative sgha-bell-btn" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notificações">';
        $html .= '            <i class="fas fa-bell fa-lg text-white"></i>';
        $html .= '            <span id="contadorNotificacoes" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger shadow-sm" style="font-size: 0.65rem; display:none;">0</span>';
        $html .= '          </a>';
        $html .= '          <ul id="listaNotificacoes" class="dropdown-menu dropdown-menu-end shadow-lg p-2 sgha-notif-dropdown"></ul>';
        $html .= '        </div>';

        // Linha separadora (apenas em telas grandes)
        $html .= '        <div class="vr text-white opacity-50 d-none d-lg-block"></div>';

        // Usuário (Apenas em telas Grandes - d-none em telas pequenas)
        $html .= '        <div class="dropdown d-none d-lg-block">';
        $html .= '          <a class="d-flex align-items-center text-white text-decoration-none dropdown-toggle sgha-user-pill" href="#" id="usuarioDropdown" data-bs-toggle="dropdown" aria-expanded="false">';
        $html .= '            <img src="' . $avatarUrl . '" alt="avatar" class="rounded-circle me-2 shadow-sm" width="34" height="34" />';
        $html .= '            <div class="text-start lh-sm">';
        $html .= '              <strong class="d-block small">' . $usuarioNome . '</strong>';
        $html .= '              <small class="text-white-50" style="font-size: 0.72rem;">' . $perfilUsuario . '</small>';
        $html .= '            </div>';
        $html .= '          </a>';
        $html .= '          <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-2" aria-labelledby="usuarioDropdown">';
        $html .= '            <li><a class="dropdown-item text-danger fw-semibold" href="index.php?sair"><i class="fas fa-sign-out-alt me-2"></i> Sair</a></li>';
        $html .= '          </ul>';
        $html .= '        </div>';

        $html .= '      </div>'; // fecha container notificações + usuário
        $html .= '    </div>'; // fecha collapse
        $html .= '  </nav>';
        $html .= '</header>';

        return $html;
    }

    // USUARIO

    /**
     * Monta o conteúdo organizado e explicativo (HTML + texto puro) do e-mail de recuperação de senha.
     *
     * @param string $senha       Senha temporária acessível gerada pelo sistema.
     * @param string $nomeUsuario Nome do usuário para personalização da saudação.
     * @return array{assunto: string, html: string, texto: string}
     */
    public function montarEmailRecuperacao($senha, $nomeUsuario = ''): array
    {
        $primeiroNome = trim((string)$nomeUsuario) !== ''
            ? explode(' ', trim((string)$nomeUsuario))[0]
            : 'usuário';
        $nomeEsc = htmlspecialchars($primeiroNome, ENT_QUOTES, 'UTF-8');
        $senhaEsc = htmlspecialchars((string)$senha, ENT_QUOTES, 'UTF-8');
        $dataHora = date('d/m/Y \à\s H:i');
        $anoAtual = date('Y');

        $assunto = 'Recuperação de Senha - Sistema SGHA';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title>{$assunto}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f1f5f9;padding:28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #cbd5e1;box-shadow:0 8px 24px rgba(15,23,42,0.08);">
          <!-- Cabeçalho -->
          <tr>
            <td style="background:linear-gradient(135deg,#0f172a,#1e293b);padding:26px 32px;text-align:left;border-bottom:3px solid #0284c7;">
              <p style="margin:0 0 6px;font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:#7dd3fc;font-weight:700;">Sistema SGHA</p>
              <h1 style="margin:0;font-size:22px;line-height:1.3;color:#ffffff;font-weight:700;">Recuperação de Senha</h1>
            </td>
          </tr>

          <!-- Corpo principal -->
          <tr>
            <td style="padding:30px 32px;">
              <p style="margin:0 0 14px;font-size:16px;line-height:1.5;color:#0f172a;">
                Olá, <strong>{$nomeEsc}</strong>!
              </p>
              <p style="margin:0 0 22px;font-size:14px;line-height:1.65;color:#334155;">
                Recebemos uma solicitação de recuperação de senha para a sua conta no <strong>Sistema SGHA</strong> em <strong>{$dataHora}</strong>.
                Geramos uma nova <strong>senha temporária acessível</strong> para que você consiga acessar o sistema normalmente:
              </p>

              <!-- Caixa com a senha temporária -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 24px;">
                <tr>
                  <td style="background-color:#f0f9ff;border:1px solid #bae6fd;border-left:4px solid #0284c7;border-radius:10px;padding:18px 20px;text-align:center;">
                    <p style="margin:0 0 8px;font-size:12px;text-transform:uppercase;letter-spacing:0.8px;color:#0369a1;font-weight:700;">
                      Sua nova senha temporária
                    </p>
                    <p style="margin:0;font-family:'Consolas','Courier New',monospace;font-size:26px;font-weight:700;letter-spacing:2px;color:#0f172a;">
                      {$senhaEsc}
                    </p>
                    <p style="margin:8px 0 0;font-size:12px;color:#475569;">
                      Respeite letras maiúsculas, minúsculas, números e símbolo ao digitar.
                    </p>
                  </td>
                </tr>
              </table>

              <!-- Passo a passo -->
              <h2 style="margin:0 0 12px;font-size:15px;color:#0f172a;font-weight:700;">
                Como acessar e definir sua senha pessoal
              </h2>
              <ol style="margin:0 0 22px;padding-left:20px;font-size:14px;line-height:1.7;color:#334155;">
                <li style="margin-bottom:6px;">Acesse a tela de login do <strong>Sistema SGHA</strong> informando seu CPF cadastrado e a senha temporária acima.</li>
                <li style="margin-bottom:6px;">No menu superior, acesse <strong>Usuários</strong>, localize o seu cadastro e clique em <strong>Alterar Senha</strong>.</li>
                <li>Digite a senha temporária deste e-mail no campo <strong>Sua senha atual</strong> e cadastre uma nova senha de sua preferência.</li>
              </ol>

              <!-- Regras de senha -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 22px;">
                <tr>
                  <td style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px 18px;">
                    <p style="margin:0 0 8px;font-size:13px;font-weight:700;color:#0f172a;">
                      Requisitos ao criar sua nova senha:
                    </p>
                    <ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.65;color:#475569;">
                      <li>Entre <strong>8 e 12 caracteres</strong> (sem espaços);</li>
                      <li>Pelo menos <strong>1 letra maiúscula</strong> (A–Z);</li>
                      <li>Pelo menos <strong>1 número</strong> (0–9);</li>
                      <li>Pelo menos <strong>1 símbolo</strong> (ex.: @, #, !, $, *).</li>
                    </ul>
                  </td>
                </tr>
              </table>

              <!-- Aviso de segurança -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="background-color:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:8px;padding:14px 16px;">
                    <p style="margin:0;font-size:13px;line-height:1.55;color:#92400e;">
                      <strong>Aviso de segurança:</strong> por precaução, todas as sessões anteriores conectadas com "Manter logado" foram encerradas.
                      Se você não solicitou esta recuperação, entre em contato imediatamente com o administrador do sistema.
                    </p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Rodapé -->
          <tr>
            <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:18px 32px;text-align:center;">
              <p style="margin:0 0 4px;font-size:12px;color:#64748b;">
                &copy; {$anoAtual} Sistema SGHA — Sistema de Gestão Integrada.
              </p>
              <p style="margin:0;font-size:11px;color:#94a3b8;">
                Este é um e-mail automático. Por favor, não responda a esta mensagem.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $texto = "SISTEMA SGHA - RECUPERAÇÃO DE SENHA\n"
            . "==================================================\n\n"
            . "Olá, {$primeiroNome}!\n\n"
            . "Recebemos uma solicitação de recuperação de senha para a sua conta no Sistema SGHA em {$dataHora}.\n\n"
            . "SUA NOVA SENHA TEMPORÁRIA:\n"
            . "  {$senha}\n\n"
            . "COMO ACESSAR E DEFINIR SUA SENHA PESSOAL:\n"
            . "1. Acesse a tela de login do Sistema SGHA usando seu CPF cadastrado e a senha temporária acima.\n"
            . "2. No menu superior, acesse Usuários, localize o seu cadastro e clique em Alterar Senha.\n"
            . "3. Informe a senha temporária deste e-mail no campo 'Sua senha atual' e defina sua nova senha.\n\n"
            . "REQUISITOS PARA A NOVA SENHA:\n"
            . "- Entre 8 e 12 caracteres (sem espaços)\n"
            . "- Pelo menos 1 letra maiúscula (A-Z)\n"
            . "- Pelo menos 1 número (0-9)\n"
            . "- Pelo menos 1 símbolo (ex.: @, #, !, $, *)\n\n"
            . "AVISO DE SEGURANÇA:\n"
            . "Por precaução, eventuais sessões anteriores conectadas com 'Manter logado' foram encerradas.\n"
            . "Se você não solicitou esta recuperação, avise imediatamente o administrador do sistema.\n\n"
            . "--\n"
            . "Sistema SGHA (E-mail automático, não responda).";

        return [
            'assunto' => $assunto,
            'html'    => $html,
            'texto'   => $texto,
        ];
    }

    // funcao de envio de email
    public function enviarEmailRecuperacao($email, $senha, $nomeUsuario = '')
    {
        $mail = new PHPMailer(true);
        try {
            // SMTP básico
            $mail->isSMTP();
            $mail->SMTPAuth   = true;
            $mail->SMTPSecure = getenv('SMTP_SECURE');
            $mail->Host       = getenv('SMTP_HOST');
            $mail->Port       = getenv('SMTP_PORT');

            // Credenciais (do .env)
            $mail->Username   = getenv('SMTP_USER');
            $mail->Password   = getenv('SMTP_PASS');

            // Remetente
            $mail->setFrom(
                getenv('MAIL_FROM'),
                getenv('MAIL_FROM_NAME') ?: 'Sistema SGHA'
            );

            // Monta o e-mail organizado e explicativo (HTML + texto alternativo)
            $conteudo = $this->montarEmailRecuperacao($senha, $nomeUsuario);

            // Destinatário e conteúdo
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = $conteudo['assunto'];
            $mail->Body    = $conteudo['html'];
            $mail->AltBody = $conteudo['texto'];
            $mail->CharSet = 'UTF-8';
            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Erro ao enviar e-mail de recuperação: {$mail->ErrorInfo}");
            return false;
        }
    }
    /**
     * Método principal para o processo de recuperação de senha.
     *
     * @param string $email O e-mail fornecido pelo usuário.
     */
    public function recuperarSenha($email)
    {
        // Instancia o objeto de usuário (Model)
        $objUsuario = new Usuario();
        // Verifica se o e-mail consta no sistema e obtém o nome do usuário
        $dadosUsuario = $objUsuario->buscarUsuarioPorEmail($email);
        // Se o e-mail não foi encontrado no banco de dados
        if (empty($dadosUsuario)) {
            // Define a mensagem de erro
            $this->mostrarMensagemErro("Usuário não encontrado!");
            include_once 'recuperarSenha.php';
            exit();
        }
        // Gera uma nova senha temporária acessível que cumpre a política de 8 a 12 caracteres
        $novaSenha = $this->gerarNovaSenha();
        // Chamamos o método para alterar a senha no banco e guardamos o resultado.
        $alterouSenha = $objUsuario->alterarSenhaRecuperacao($email, $novaSenha);
        if ($alterouSenha == false) {
            $this->mostrarMensagemErro("Erro ao tentar alterar a senha no banco de dados.");
            include_once 'recuperarSenha.php';
            exit();
        }
        $nomeUsuario = $dadosUsuario['nome_usuario'] ?? '';
        $enviouEmail = $this->enviarEmailRecuperacao($email, $novaSenha, $nomeUsuario);
        if ($enviouEmail == false) {
            $this->mostrarMensagemErro("Erro ao enviar o e-mail de recuperação. Tente novamente.");
            include_once 'recuperarSenha.php';
            exit();
        } else {
            $this->mostrarMensagemSucesso("Uma nova senha temporária foi enviada para o e-mail cadastrado!");
            include_once 'login.php';
            exit();
        }
    }

    /**
     * Gera uma senha temporária acessível e fácil de digitar para recuperação de conta.
     * Padrão: Palavra legível (4-5 letras, inicial maiúscula) + símbolo simples + 4 dígitos sem ambiguidade.
     * Regras garantidas:
     *  - Entre 8 e 12 caracteres (9 a 10 caracteres)
     *  - Pelo menos 1 letra maiúscula
     *  - Números (sem 0 e 1 para evitar confusão com O e l/I)
     *  - Símbolo simples de digitar (@, #, !, $, *)
     *
     * @return string A senha temporária acessível gerada.
     */
    public function gerarNovaSenha()
    {
        // Palavras curtas, sem acentos e fáceis de ler/digitar em celular e computador
        $palavras = [
            'Alfa', 'Azul', 'Base', 'Bela', 'Brisa', 'Caju', 'Casa', 'Celo', 'Cima', 'Claro',
            'Copa', 'Duna', 'Eixo', 'Faro', 'Fino', 'Flor', 'Foco', 'Galo', 'Gama', 'Gelo',
            'Giro', 'Lago', 'Leme', 'Lima', 'Lote', 'Luar', 'Lupa', 'Mapa', 'Mata', 'Mesa',
            'Meta', 'Mina', 'Moda', 'Muro', 'Nave', 'Neve', 'Nexo', 'Norte', 'Nota', 'Nuvem',
            'Obra', 'Onda', 'Ouro', 'Pato', 'Pena', 'Pico', 'Pino', 'Polo', 'Ponte', 'Porta',
            'Prata', 'Raio', 'Ramo', 'Rede', 'Remo', 'Rima', 'Rota', 'Sala', 'Sede', 'Selo',
            'Seta', 'Sino', 'Solis', 'Soma', 'Talo', 'Tela', 'Tema', 'Tera', 'Teto', 'Tubo',
            'Vaga', 'Vale', 'Vaso', 'Vela', 'Vento', 'Vera', 'Vida', 'Viga', 'Vila', 'Zona'
        ];
        // Símbolos diretos e fáceis de encontrar em qualquer teclado
        $simbolosFaceis = ['@', '#', '!', '$', '*'];
        // Dígitos sem 0 e 1 para evitar confusão visual com O, l ou I
        $digitosClaros = '23456789';

        $palavra = $palavras[random_int(0, count($palavras) - 1)];
        $simbolo = $simbolosFaceis[random_int(0, count($simbolosFaceis) - 1)];
        $numeros = '';
        for ($i = 0; $i < 4; $i++) {
            $numeros .= $digitosClaros[random_int(0, strlen($digitosClaros) - 1)];
        }

        // Exemplos gerados: Norte@4829, Brisa#7394, Prata!5286 (9 ou 10 caracteres)
        return $palavra . $simbolo . $numeros;
    }

    // verificar se o usuario ja existe
    public function consultarUsuario_Cpf($cpf)
    {
        // instanciando a classe usuario
        $objUsuario = new Usuario();
        // verficando a existencia no banco de dados
        if ($objUsuario->consultarUsuarioCpf($cpf)) {
            $menu = $this->menu();
            include_once 'View/usuario.php';
            $this->mostrarMensagemErro("Usuário já cadastrado");
        } else {
            $menu = $this->menu();
            $_SESSION['cpf_cadastro'] = $cpf;
            include_once 'View/usuario.php';
        }
    }
    /**
     * Gera a modal para Cadastro de novo usuário.
     */
    public function modal_cadastroUsuario()
    {
        print '<div class="modal fade sgha-modal" id="modal_usuario" tabindex="-1" aria-labelledby="modalUsuarioLabel" aria-hidden="true">';
        print '<div class="modal-dialog modal-lg modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho da modal
        print '<div class="modal-header sgha-modal-header--primary">';
        print '<h5 class="modal-title" id="modalUsuarioLabel"><i class="bi bi-person-plus-fill"></i> Novo Usuário</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo da modal
        print '<div class="modal-body">';
        // Adicionado 'novalidate' para desativar a validação nativa do HTML5
        print '<form action="index.php" method="POST" id="formulario_usuario" novalidate>';
        print '<input type="hidden" name="origem" value="usuario">';
        print '<div class="row g-2">';

        // Seção Dados Pessoais
        print '<div class="col-md-12">';
        print '<fieldset class="border border-black p-1 mb-4">';
        print '<legend class="float-none w-auto px-2">Dados Pessoais</legend>';
        print '<div class="row g-2">';

        print '<div class="col-md-6">';
        print '<label for="nome_usuario" class="form-label">Nome *</label>';
        print '<input type="text" class="form-control" name="nome_usuario" id="nome_usuario"
                    required autocomplete="off" placeholder="Digite o nome completo"
                    pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]+$"
                    title="Somente letras e espaços são permitidos">';
        print '</div>';

        print '<div class="col-md-6">';
        $this->select_perfilUsuario();
        print '</div>';

        print '<div class="col-md-6">';
        print '<label for="telefone" class="form-label">Telefone *</label>';
        print '<input type="tel" class="form-control" id="telefone" name="telefone"
                    required autocomplete="off" placeholder="(00) 00000-0000"
                    pattern="\(\d{2}\) \d{4,5}-\d{4}" title="Formato esperado: (XX) XXXXX-XXXX">';
        print '</div>';

        print '<div class="col-md-6">';
        print '<label for="email_usuario" class="form-label">Email *</label>';
        print '<input type="email" class="form-control" id="email_usuario" name="email_usuario"
                    required autocomplete="off" placeholder="exemplo@dominio.com">';
        print '</div>';

        print '<div class="col-md-6">';
        print '<label for="cpf_usuario" class="form-label">CPF *</label>';
        print '<input type="text" class="form-control" id="cpf" name="cpf" value="' . ($_SESSION['cpf_cadastro'] ?? '') . '"
                    required autocomplete="off" placeholder="000.000.000-00"
                    pattern="\d{3}\.\d{3}\.\d{3}-\d{2}" title="Formato esperado: XXX.XXX.XXX-XX">';
        print '</div>';

        print '</div>'; // fecha row
        print '</fieldset>';
        print '</div>'; // fecha col-md-12

        // --- SEÇÃO SENHA AJUSTADA ---
        print '<div class="col-md-12">';
        print '<fieldset class="border border-black p-1 mb-4">';
        print '<legend class="float-none w-auto px-2">Segurança</legend>';
        print '<div class="row g-2">';

        // --- CAMPO SENHA AJUSTADO (8 a 12 caracteres, maiúscula, número e símbolo) ---
        print '<div class="col-md-6">';
        print '<label for="senha_cadastro" class="form-label">Senha *</label>';
        print '<div class="input-group">';
        print '<input type="password" class="form-control" id="senha_cadastro" name="senha"
                    required autocomplete="new-password" placeholder="Entre 8 e 12 caracteres"
                    minlength="8" maxlength="12">';
        // Atributos 'pattern' e 'title' removidos (validado dinamicamente via JS e no backend)
        print '<span class="input-group-text bg-white" style="cursor: pointer;" onclick="toggleSenha(\'_cadastro\', false)">';
        print '<i class="fas fa-eye" id="toggleSenhaIcon_cadastro"></i>';
        print '</span>';
        print '</div>'; // fecha input-group
        print '<div class="form-text small text-muted">8 a 12 caracteres com maiúscula, número e símbolo.</div>';
        // O feedback do JS será inserido aqui dinamicamente
        print '</div>';

        // --- CAMPO CONFIRMAR SENHA AJUSTADO ---
        print '<div class="col-md-6">';
        print '<label for="confSenha_cadastro" class="form-label">Confirme a Senha *</label>';
        print '<div class="input-group">';
        print '<input type="password" class="form-control" id="confSenha_cadastro" name="confSenha"
                    required autocomplete="new-password" placeholder="Repita a nova senha"
                    minlength="8" maxlength="12">';
        // Atributos 'oninput' e 'title' removidos
        print '<span class="input-group-text bg-white" style="cursor: pointer;" onclick="toggleSenha(\'_cadastro\', true)">';
        print '<i class="fas fa-eye" id="toggleConfSenhaIcon_cadastro"></i>';
        print '</span>';
        print '</div>'; // fecha input-group
        // O feedback do JS será inserido aqui dinamicamente
        print '</div>';

        print '</div>'; // fecha row
        print '</fieldset>';
        print '</div>'; // fecha col-md-12

        print '</div>'; // fecha .row g-2
        print '</div>'; // fecha .modal-body

        // Rodapé da modal com botões
        print '<div class="modal-footer">';
        print '<div class="container-fluid">';
        print '<div class="row g-2">';
        print '<div class="col-md-6">';
        print '<button type="reset" class="btn btn-outline-secondary w-100 py-2">';
        print '<i class="bi bi-arrow-counterclockwise"></i> Limpar';
        print '</button>';
        print '</div>';
        print '<div class="col-md-6">';
        print '<button type="submit" name="cadastrar_usuario" class="btn btn-success w-100 py-2">';
        print '<i class="bi bi-check-circle"></i> Cadastrar';
        print '</button>';
        print '</div>';
        print '</div>'; // fecha row
        print '</div>'; // fecha container-fluid
        print '</div>'; // fecha modal-footer
        print '</form>';
        print '</div>'; // fecha modal-content
        print '</div>'; // fecha modal-dialog
        print '</div>'; // fecha modal

        // Script para abrir a modal automaticamente (se necessário)
        print '<script>';
        print '     document.addEventListener("DOMContentLoaded", function() {';
        print '     const modalUsuario = document.getElementById("modal_usuario");';
        print '     const modalInstance = bootstrap.Modal.getOrCreateInstance(modalUsuario);';
        print '     modalInstance.show();';
        print '     });';
        print ' </script>';
    }
    // cadastrar usuario
    public function cadastrar_Usuario($nome_usuario, $email_usuario, $senhaHash, $id_perfil, $telefone, $cpf)
    {
        $objUsuario = new Usuario();
        // Validação do CPF
        if ($this->validarCPF($cpf) == false) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/usuario.php';
            $this->mostrarMensagemErro("CPF inválido");
            exit();
        } else {
            // Invocar o método da classe Usuario para cadastrar o usuário
            if ($objUsuario->cadastrarUsuario($nome_usuario, $email_usuario, $senhaHash, $id_perfil, $telefone, $cpf) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/usuario.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Usuário cadastrado com sucesso");
                exit();
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/usuario.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao cadastrar usuário");
                exit();
            }
        }
    }
    // metodo de alterar a senha (exige confirmação com a própria senha atual do usuário logado)
    public function alterar_Senha($id_usuario, $nova_senha, $senha_atual = null)
    {
        // Instancia a classe Usuario
        $objUsuario = new Usuario();
        // Tenta alterar a senha validando a senha atual do usuário autenticado
        $retorno = $objUsuario->alterarSenha($id_usuario, $nova_senha, $senha_atual);
        $menu = $this->menu();
        include_once 'View/usuario.php';
        if ($retorno === true) {
            $this->mostrarMensagemSucesso("Senha do usuário alterada com sucesso");
        } else {
            $msg = is_string($retorno) ? $retorno : "Erro ao alterar a senha do usuário";
            $this->mostrarMensagemErro($msg);
        }
    }
    /**
     * Gera a modal para Alterar Senha de um usuário específico.
     * Exige a senha atual do usuário logado para autorizar a alteração (própria ou de terceiros).
     */
    public function modalAlterarSenha($id_usuario, $nome_usuario)
    {
        $idLogado = $_SESSION['id_usuario'] ?? null;
        $ehProprioUsuario = ($idLogado !== null && (int)$idLogado === (int)$id_usuario);
        $nomeSeguro = htmlspecialchars((string)$nome_usuario, ENT_QUOTES, 'UTF-8');
        $labelSenhaAtual = $ehProprioUsuario
            ? 'Sua senha atual *'
            : 'Sua senha atual (confirmação de segurança) *';
        $ajudaSenhaAtual = $ehProprioUsuario
            ? 'Informe sua senha atual para confirmar a alteração.'
            : 'Por segurança, informe a SUA própria senha para autorizar a alteração da senha deste usuário.';

        print '<div class="modal fade sgha-modal" id="alterar_senha' . $id_usuario . '" tabindex="-1" aria-labelledby="alterarSenhaLabel' . $id_usuario . '" aria-hidden="true">';
        print '   <div class="modal-dialog modal-dialog-centered">';
        print '     <div class="modal-content">';

        // Cabeçalho
        print '       <div class="modal-header sgha-modal-header--edit">';
        print '         <h5 class="modal-title" id="alterarSenhaLabel' . $id_usuario . '"><i class="bi bi-lock-fill"></i> Alterar Senha</h5>';
        print '         <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '       </div>';

        // Corpo
        print '       <div class="modal-body px-4 py-4">';
        // Adicionado 'novalidate' para desativar a validação nativa do HTML5
        print '         <form action="index.php" method="post" novalidate>';

        print '           <h6 class="text-muted text-uppercase mb-2 small fw-bold">Alterar senha de:</h6>';
        print '           <div class="alert alert-secondary text-center fw-bold py-2 mb-3">' . $nomeSeguro . '</div>';

        // --- CAMPO SENHA ATUAL DO USUÁRIO LOGADO (OBRIGATÓRIO PARA AUTORIZAÇÃO) ---
        print '           <div class="mb-3">';
        print '             <label for="senhaAtual' . $id_usuario . '" class="form-label">' . $labelSenhaAtual . '</label>';
        print '             <div class="input-group">';
        print '               <span class="input-group-text bg-white"><i class="bi bi-shield-lock text-primary"></i></span>';
        print '               <input type="password" class="form-control" id="senhaAtual' . $id_usuario . '" name="senha_atual"
                                required
                                placeholder="Digite sua senha atual"
                                autocomplete="current-password">';
        print '               <span class="input-group-text bg-white" style="cursor: pointer;" onclick="toggleSenhaCampo(\'senhaAtual' . $id_usuario . '\', \'toggleSenhaAtualIcon' . $id_usuario . '\')">';
        print '                 <i class="fas fa-eye" id="toggleSenhaAtualIcon' . $id_usuario . '"></i>';
        print '               </span>';
        print '             </div>';
        print '             <div class="form-text small text-muted">' . $ajudaSenhaAtual . '</div>';
        print '           </div>';

        // --- CAMPO NOVA SENHA AJUSTADO (8 a 12 caracteres, maiúscula, número e símbolo) ---
        print '           <div class="mb-3">';
        print '             <label for="senha' . $id_usuario . '" class="form-label">Nova senha *</label>';
        print '             <div class="input-group">';
        print '               <input type="password" class="form-control" id="senha' . $id_usuario . '" name="senha"
                                required
                                minlength="8"
                                maxlength="12"
                                placeholder="Entre 8 e 12 caracteres"
                                autocomplete="new-password">';
        // Atributos 'pattern' e 'title' removidos (validado dinamicamente via JS e no backend)
        print '               <span class="input-group-text bg-white" style="cursor: pointer;" onclick="toggleSenha(' . $id_usuario . ', false)">';
        print '                 <i class="fas fa-eye" id="toggleSenhaIcon' . $id_usuario . '"></i>';
        print '               </span>';
        print '             </div>';
        print '             <div class="form-text small text-muted">Entre 8 e 12 caracteres, com letra maiúscula, número e símbolo.</div>';
        // O feedback do JS será inserido aqui dinamicamente
        print '           </div>';

        // --- CAMPO CONFIRMAR NOVA SENHA AJUSTADO ---
        print '           <div class="mb-4">';
        print '             <label for="confSenha' . $id_usuario . '" class="form-label">Confirmar nova senha *</label>';
        print '             <div class="input-group">';
        print '               <input type="password" class="form-control" id="confSenha' . $id_usuario . '" name="confSenha"
                                required
                                minlength="8"
                                maxlength="12"
                                placeholder="Repita a nova senha"
                                autocomplete="new-password">';
        // Atributos 'oninput' e 'title' removidos
        print '               <span class="input-group-text bg-white" style="cursor: pointer;" onclick="toggleSenha(' . $id_usuario . ', true)">';
        print '                 <i class="fas fa-eye" id="toggleConfSenhaIcon' . $id_usuario . '"></i>';
        print '               </span>';
        print '             </div>';
        // O feedback do JS será inserido aqui dinamicamente
        print '           </div>';

        // Botões
        print '           <input type="hidden" name="id_usuario" value="' . $id_usuario . '">';
        print '           <div class="d-grid gap-2 d-md-flex justify-content-md-center">';
        print '             <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">';
        print '               <i class="bi bi-x-circle me-1"></i>Fechar';
        print '             </button>';
        print '             <button type="submit" name="alterar_senha" class="btn btn-primary px-4">';
        print '               <i class="bi bi-check-circle me-1"></i>Alterar';
        print '             </button>';
        print '           </div>';

        print '         </form>';
        print '       </div>'; // modal-body
        print '     </div>'; // modal-content
        print '   </div>';   // modal-dialog
        print '</div>';     // modal
    }
    // consultar usuario (com limite inicial + botão Carregar mais)
    public function consultar_Usuario($nome_usuario, $id_perfil)
    {
        // Instancia a classe Usuario
        $objUsuario = new Usuario();
        $total = $objUsuario->contarUsuarios($nome_usuario, $id_perfil);
        $resultado = $objUsuario->ConsultarUsuario($nome_usuario, $id_perfil, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($resultado)) {
            $this->registrarPaginacao('usuario', ['nome_usuario' => $nome_usuario, 'id_perfil' => $id_perfil], count($resultado), $total);
            $menu = $this->menu();
            include_once 'View/usuario.php';
        } else {
            $this->limparConsultaAtiva('usuario');
            $menu = $this->menu();
            include_once 'View/usuario.php';
            $this->mostrarMensagemErro("Usuário não encontrado");
        }
    }
    // =======================
    // ALTERAR USUÁRIO
    // =======================
    public function alterar_Usuario($id_usuario, $nome_usuario, $email, $id_perfil, $cpf, $telefone)
    {
        $objUsuario = new Usuario();

        // Validação do CPF
        if ($this->validarCPF($cpf) == false) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/usuario.php';
            $this->mostrarMensagemErro("CPF inválido");
            return;
        }

        // Chama o método do model
        $retorno = $objUsuario->alterarUsuario($id_usuario, $nome_usuario, $email, $id_perfil, $cpf, $telefone);

        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $menu = $this->menu();
        include_once 'View/usuario.php';

        if ($retorno === true) {
            $this->mostrarMensagemSucesso("Usuário alterado com sucesso");
        } else {
            $this->mostrarMensagemErro($retorno);
        }
    }
    // EXCLUIR USUÁRIO
    public function excluir_Usuario($id_usuario)
    {
        $objUsuario = new Usuario();

        // Chama o método do model
        $retorno = $objUsuario->excluirUsuario($id_usuario);

        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $menu = $this->menu();
        include_once 'View/usuario.php';

        if ($retorno === true) {
            $this->mostrarMensagemSucesso("Usuário excluído com sucesso");
        } else {
            $this->mostrarMensagemErro($retorno);
        }
    }
    // tabela de consulta de Usuario
    public function tabelaConsultaUsuario($resultado)
    {
        if (empty($resultado)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Nome</th>';
        print '<th scope="col">Email</th>';
        print '<th scope="col">Telefone</th>';
        print '<th scope="col">Perfil</th>';
        print '<th scope="col">Ações</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_usuario">';

        // Armazena os dados do usuário logado para facilitar a leitura do código
        $id_usuario_logado = $_SESSION['id_usuario'];
        $perfil_usuario_logado = $_SESSION['perfil'];

        foreach ($resultado as $valor) {
            // 1. Limpa e quebra o nome em partes (APENAS UMA VEZ)
            $nomeCompleto = htmlspecialchars($valor->nome_usuario, ENT_QUOTES, 'UTF-8');
            $partesNome = explode(" ", $nomeCompleto);

            // 2. Pega o primeiro nome
            $primeironome = $partesNome[0] ?? '';

            $sobrenome = $partesNome[1] ?? '';

            $perfil_usuario_linha = $valor->perfil_usuario; // Perfil do usuário na linha atual

            print '<tr>';
            // Adiciona um espaço entre o nome e o sobrenome
            print '<td>' . $primeironome . ' ' . $sobrenome . '</td>';
            print '<td>' . htmlspecialchars($valor->email, ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>' . $this->aplicarMascaraTelefone($valor->telefone) . '</td>';
            print '<td>' . htmlspecialchars($perfil_usuario_linha, ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';

            // ---- INÍCIO DA LÓGICA DE PERMISSÃO ATUALIZADA ----

            // Regra 1: O usuário está vendo a sua própria linha na tabela.
            if ($valor->id_usuario == $id_usuario_logado) {
                // Permite que o usuário edite seus próprios dados (nome, email, etc.)
                print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_usuario' . $valor->id_usuario . '"><i class="bi bi-pencil-square"></i></button>';
                // Opcional: botão para alterar a própria senha.
                print '<button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#alterar_senha' . $valor->id_usuario . '"><i class="bi bi-key"></i></button>';
            }
            // Regra 2: O usuário logado está vendo a linha de outro usuário.
            else {
                $mostrar_botoes_outros = false;

                // Se o usuário logado é "Administrador Master".
                if ($perfil_usuario_logado === 'Administrador Master') {
                    // Ele pode ver os botões para todos os outros usuários.
                    $mostrar_botoes_outros = true;
                }
                // Se o usuário logado é "Administrador".
                elseif ($perfil_usuario_logado === 'Administrador') {
                    // Ele só pode ver os botões se o perfil da linha NÃO for "Administrador Master".
                    if ($perfil_usuario_linha !== 'Administrador Master') {
                        $mostrar_botoes_outros = true;
                    }
                }

                // Se a flag for verdadeira, exibe todos os botões para o outro usuário.
                if ($mostrar_botoes_outros) {
                    print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_usuario' . $valor->id_usuario . '"><i class="bi bi-pencil-square"></i></button>';
                    print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_usuario' . $valor->id_usuario . '"><i class="bi bi-trash"></i></button>';
                    print '<button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#alterar_senha' . $valor->id_usuario . '"><i class="bi bi-key"></i></button>';
                }
            }
            // ---- FIM DA LÓGICA DE PERMISSÃO ----

            print '</div>';
            print '</td>';
            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('usuario', 'tbody_consulta_usuario');
    }
    // modal de alterar usuario
    public function modal_AlterarUsuario($id_usuario, $nome_usuario, $email, $id_perfil, $cpf, $telefone)
    {
        print '<div class="modal fade sgha-modal" id="alterar_usuario' . $id_usuario . '" tabindex="-1" aria-labelledby="alterarUsuarioLabel' . $id_usuario . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-lg modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho da modal
        print '<div class="modal-header sgha-modal-header--edit">';
        print '<h5 class="modal-title" id="alterarUsuarioLabel' . $id_usuario . '"><i class="bi bi-pencil-square"></i> Alterar Usuário</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo da modal
        print '<div class="modal-body">';
        print '<form action="index.php" method="POST" id="formulario_usuario_alterar_' . $id_usuario . '">';
        print '<input type="hidden" name="origem" value="usuario">';
        print '<input type="hidden" name="id_usuario" value="' . $id_usuario . '">';
        print '<div class="row g-2">';

        // Seção Dados Pessoais
        print '<div class="col-md-12">';
        print '<fieldset class="border border-black p-1 mb-4">';
        print '<legend class="float-none w-auto px-2">Dados Pessoais</legend>';
        print '<div class="row g-2">';

        print '<div class="col-md-6">';
        print '<label for="nome_usuario_alterar" class="form-label">Nome *</label>';
        print '<input type="text" class="form-control" name="nome_usuario" id="nome_usuario_alterar"
        required autocomplete="off" placeholder="Digite o nome completo"
        pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]+$"
        title="Somente letras e espaços são permitidos"
        value="' . htmlspecialchars($nome_usuario, ENT_QUOTES, 'UTF-8') . '">';
        print '</div>';

        // Oculta o select de perfil se for o próprio usuário (ele não pode mudar o próprio perfil)
        if ($id_usuario != $_SESSION['id_usuario']) {
            print '<div class="col-md-6">';
            $this->select_perfilUsuario($id_perfil);
            print '</div>';
        }

        print '<div class="col-md-6">';
        print '<label for="telefone_alterar" class="form-label">Telefone *</label>';
        print '<input type="tel" class="form-control" id="telefone_alterar" name="telefone"
        required autocomplete="off" placeholder="(00) 00000-0000"
        pattern="\\(\\d{2}\\) \\d{4,5}-\\d{4}" title="Formato esperado: (XX) XXXXX-XXXX"
        value="' . htmlspecialchars($telefone, ENT_QUOTES, 'UTF-8') . '">';
        print '</div>';

        print '<div class="col-md-6">';
        print '<label for="email_usuario_alterar" class="form-label">Email *</label>';
        print '<input type="email" class="form-control" id="email" name="email"
        required autocomplete="off" placeholder="exemplo@dominio.com"
        value="' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '">';
        print '</div>';


        // --- MUDANÇA AQUI ---
        // Define se o campo CPF será readonly
        // Será readonly APENAS se o ID do usuário da modal for o mesmo do usuário logado
        $cpf_readonly = ($id_usuario == $_SESSION['id_usuario']) ? 'readonly' : '';

        print '<div class="col-md-6">';
        print '<label for="cpf_usuario_alterar" class="form-label">CPF *</label>';
        // Adiciona a variável $cpf_readonly ao input
        print '<input type="text" class="form-control" id="cpf_usuario_alterar" name="cpf"
        required ' . $cpf_readonly . ' autocomplete="off" placeholder="000.000.000-00"
        pattern="\\d{3}\\.\\d{3}\\.\\d{3}-\\d{2}" title="Formato esperado: XXX.XXX.XXX-XX"
        value="' . htmlspecialchars($cpf, ENT_QUOTES, 'UTF-8') . '">';
        print '</div>';
        // --- FIM DA MUDANÇA ---


        print '</div>'; // fecha row
        print '</fieldset>';
        print '</div>'; // fecha col-md-12
        print '</div>'; // fecha .row g-2
        print '</div>'; // fecha .modal-body
        // Rodapé da modal com botões
        print '<div class="modal-footer">';
        print '<div class="container-fluid">';
        print '<div class="row g-2">';
        print '<div class="col-md-6">';
        print '<button type="reset" class="btn btn-outline-secondary w-100 py-2" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle"></i> Cancelar';
        print '</button>';
        print '</div>';
        print '<div class="col-md-6">';
        print '<button type="submit" name="alterar_usuario" class="btn btn-primary w-100 py-2">';
        print '<i class="bi bi-check-circle"></i> Alterar';
        print '</button>';
        print '</div>';
        print '</div>'; // fecha row
        print '</div>'; // fecha container-fluid
        print '</div>'; // fecha modal-footer

        print '</form>';
        print '</div>'; // fecha modal-content
        print '</div>'; // fecha modal-dialog
        print '</div>'; // fecha modal
    }
    // modal de excluir usuario
    public function modalExcluirUsuario($id_usuario, $nome_usuario)
    {
        $nomeSeguro = htmlspecialchars($nome_usuario, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_usuario' . $id_usuario,
            'excluirUsuarioLabel' . $id_usuario,
            'Excluir Usuário',
            'Tem certeza que deseja excluir o usuário <strong>' . $nomeSeguro . '</strong>?',
            ['id_usuario' => $id_usuario],
            'excluir_usuario'
        );
    }
    // select de usuarios (com cache em memória por requisição para evitar 4 consultas repetidas na página de auditoria)
    public function selectUsuario($id_usuario = null)
    {
        if ($this->cacheUsuarios === null) {
            $objUsuario = new Usuario();
            // Invocar o método da classe Usuario para consultar os usuários
            $this->cacheUsuarios = $objUsuario->consultarUsuario(null, null) ?: [];
        }
        $resultado = $this->cacheUsuarios;
        print '<label for="usuario" class="form-label"> Usuário: </label>';
        print '<select name="id_usuario" class="form-select" aria-label="Default select example" required>';
        print '<option selected value="">Selecione o Usuario </option>';
        if (!empty($resultado) && is_array($resultado)) {
            foreach ($resultado as $key => $valor) {
                if ($valor->id_usuario == $id_usuario) {
                    print '<option selected value="' . htmlspecialchars($valor->id_usuario) . '">' . htmlspecialchars($valor->nome_usuario) . '</option>';
                } else {
                    print '<option value="' . htmlspecialchars($valor->id_usuario) . '">' . htmlspecialchars($valor->nome_usuario) . '</option>';
                }
            }
        }
        print '</select>';
    }

    // PERFIL

    // cadastrar perfil de usuaio
    public function cadastrar_Perfil($perfil_usuario)
    {
        $objPerfil = new Perfil();
        if ($objPerfil->consultarPerfil($perfil_usuario) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/usuario.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Perfil de usuário já cadastrado");
            exit();
        } else {
            // Invocar o método da classe Usuario para cadastrar o perfil de usuário
            if ($objPerfil->cadastrarPerfil($perfil_usuario) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/usuario.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Perfil de usuário cadastrado com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/usuario.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao cadastrar Perfil de Usuário");
            }
        }
    }
    // consultar perfil (com limite inicial + botão Carregar mais)
    public function consultar_Perfil($perfil_usuario)
    {
        // Instancia a classe Perfil
        $objPerfil = new Perfil();
        $total = $objPerfil->contarPerfis($perfil_usuario);
        $perfil = $objPerfil->consultarPerfil($perfil_usuario, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($perfil)) {
            $this->registrarPaginacao('perfil', ['perfil_usuario' => $perfil_usuario], count($perfil), $total);
            $menu = $this->menu();
            include_once 'View/usuario.php';
        } else {
            $this->limparConsultaAtiva('usuario');
            $menu = $this->menu();
            include_once 'View/usuario.php';
            $this->mostrarMensagemErro("Perfil não encontrado");
        }
    }
    // Altera perfil
    public function alterar_Perfil($id_perfil, $perfil_usuario)
    {
        // Instancia a classe Perfil
        $objPerfil = new Perfil();
        // Invocar o método
        if ($objPerfil->alterarPerfil($id_perfil, $perfil_usuario) == true) {
            // Inicia a sessão
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/usuario.php';
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Perfil alterado com sucesso");
        } else {
            // Inicia a sessão
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/usuario.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao alterar Perfil");
        }
    }
    // excluir perfil
    public function excluir_Perfil($id_perfil)
    {
        // Instancia a classe Perfil
        $objPerfil = new Perfil();
        // Invocar o método
        if ($objPerfil->excluirPerfil($id_perfil) == true) {
            // Inicia a sessão
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/usuario.php';
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Perfil excluído com sucesso");
        } else {
            // Inicia a sessão
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/usuario.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Não é possível excluir este perfil, pois existem usuários associados a ele.");
        }
    }
    // tabela de consulta de perfil
    public function tabelaConsultaPerfil($perfis)
    {
        if (empty($perfis)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Perfil</th>';
        print '<th scope="col">Ações</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_perfil">';

        // Perfil do usuário logado
        $perfil_usuario_logado = $_SESSION['perfil'];

        foreach ($perfis as $valor) {
            $perfil_da_linha = $valor->perfil_usuario;

            print '<tr>';
            print '<td>' . htmlspecialchars($perfil_da_linha, ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';

            // ---- INÍCIO DA LÓGICA DE PERMISSÃO ----

            // Bloqueia sempre para "Administrador Master" e "Administrador"
            if ($perfil_da_linha !== 'Administrador Master' && $perfil_da_linha !== 'Administrador') {

                // Exibe os botões normalmente para os demais perfis
                print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_perfil' . $valor->id_perfil . '" title="Alterar Perfil"><i class="bi bi-pencil-square"></i></button>';
                print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_perfil' . $valor->id_perfil . '" title="Excluir Perfil"><i class="bi bi-trash"></i></button>';
            }

            print '</div>';
            print '</td>';
            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('perfil', 'tbody_consulta_perfil');
    }

    // modal de alterar Perfil de Usuario
    public function modalAlterarPerfil($id_perfil, $perfil_usuario)
    {
        print '<div class="modal fade sgha-modal" id="alterar_perfil' . $id_perfil . '" tabindex="-1" aria-labelledby="alterarPerfilLabel' . $id_perfil . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-default modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho da modal
        print '<div class="modal-header sgha-modal-header--edit">';
        print '<h5 class="modal-title" id="alterarPerfilLabel' . $id_perfil . '"><i class="bi bi-pencil-square"></i> Alterar Perfil</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo da modal
        print '<div class="modal-body">';
        print '<form action="index.php" method="POST" id="formulario_perfil_alterar_' . $id_perfil . '">';
        print '<input type="hidden" name="id_perfil" value="' . $id_perfil . '">';
        print '<fieldset class="border border-black p-3 mb-4">';
        print '<legend class="float-none w-auto px-2">Dados do Perfil</legend>';

        print '<div class="mb-3">';
        print '<label for="perfil_usuario_alterar_' . $id_perfil . '" class="form-label">Nome do Perfil *</label>';
        print '<input type="text" class="form-control" '
            . 'id="perfil_usuario_alterar_' . $id_perfil . '" '
            . 'name="perfil_usuario" '
            . 'required autocomplete="off" '
            . 'placeholder="Digite o nome do perfil" '
            . 'value="' . htmlspecialchars($perfil_usuario, ENT_QUOTES) . '" '
            . 'minlength="3" '
            . 'maxlength="30" '
            . 'pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$" '
            . 'title="O nome do perfil deve conter entre 3 e 30 caracteres, apenas letras e espaços." />';
        print '</div>';


        print '</fieldset>';
        print '</form>';
        print '</div>'; // fecha modal-body

        // Rodapé da modal com botões
        print '<div class="modal-footer">';
        print '<div class="container-fluid">';
        print '<div class="row g-2">';
        print '<div class="col-md-6">';
        print '<button type="button" class="btn btn-outline-secondary w-100 py-2" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle"></i> Cancelar';
        print '</button>';
        print '</div>';
        print '<div class="col-md-6">';
        print '<button type="submit" form="formulario_perfil_alterar_' . $id_perfil . '" name="alterar_perfil" class="btn btn-primary w-100 py-2">';
        print '<i class="bi bi-check-circle"></i> Alterar';
        print '</button>';
        print '</div>';
        print '</div>'; // fecha row
        print '</div>'; // fecha container-fluid
        print '</div>'; // fecha modal-footer

        print '</div>'; // fecha modal-content
        print '</div>'; // fecha modal-dialog
        print '</div>'; // fecha modal
    }
    // modal de excluir perfil
    public function modalExcluirPerfil($id_perfil, $perfil_usuario)
    {
        $perfilSeguro = htmlspecialchars($perfil_usuario, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_perfil' . $id_perfil,
            'excluirPerfilLabel' . $id_perfil,
            'Excluir Perfil',
            'Tem certeza que deseja excluir o perfil <strong>' . $perfilSeguro . '</strong>?',
            ['id_perfil' => $id_perfil],
            'excluir_perfil'
        );
    }
    // select com dados da classe Perfil_Usuario
    public function select_perfilUsuario($id_perfil = null)
    {
        $objUsuario = new Perfil();
        // Invocar o método da classe Perfil para consultar os perfis de usuário
        $resultado = $objUsuario->consultarPerfil(null);

        print '<label for="usuario" class="form-label">Perfil de Usuário: </label>';
        print '<select name="id_perfil" class="form-select" aria-label="Default select example" required>';
        print '<option selected value="">Selecione um Perfil</option>';
        if (!empty($resultado) && is_array($resultado)) {
            foreach ($resultado as $key => $valor) {
                if ($valor->perfil_usuario == 'Administrador Master' && !$this->temPermissao(['Administrador Master'])) {
                    continue;
                }

                if ($valor->id_perfil == $id_perfil) {
                    print '<option selected value="' . htmlspecialchars($valor->id_perfil) . '">' . htmlspecialchars($valor->perfil_usuario) . '</option>';
                } else {
                    print '<option value="' . htmlspecialchars($valor->id_perfil) . '">' . htmlspecialchars($valor->perfil_usuario) . '</option>';
                }
            }
        }

        print '</select>';
    }
    public function select_perfilUsuarioConsulta($id_perfil = null)
    {
        $objUsuario = new Perfil();
        // Invocar o método da classe Perfil para consultar os perfis de usuário
        $resultado = $objUsuario->consultarPerfil(null);

        print '<label for="usuario" class="form-label">Perfil de Usuário: </label>';
        print '<select name="id_perfil" class="form-select" aria-label="Default select example">';
        print '<option selected value="">Selecione um Perfil</option>';

        if (!empty($resultado) && is_array($resultado)) {
            foreach ($resultado as $key => $valor) {
                if ($valor->perfil_usuario == 'Administrador Master' && !$this->temPermissao(['Administrador Master'])) {
                    continue;
                }

                if ($valor->id_perfil == $id_perfil) {
                    print '<option selected value="' . htmlspecialchars($valor->id_perfil) . '">' . htmlspecialchars($valor->perfil_usuario) . '</option>';
                } else {
                    print '<option value="' . htmlspecialchars($valor->id_perfil) . '">' . htmlspecialchars($valor->perfil_usuario) . '</option>';
                }
            }
        }

        print '</select>';
    }

    // FORNECEDORES

    // consultar cnpj do fornecedor
    public function consultarFornecedor_Cnpj($cnpj_fornecedor)
    {
        $objFornecedor = new Fornecedor();
        if ($objFornecedor->consultarFornecedorCnpj($cnpj_fornecedor)) {
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Fornecedor já cadastrado");
        } else {
            $menu = $this->menu();
            $_SESSION['cnpj_cadastro'] = $cnpj_fornecedor;
            include_once 'View/produto.php';
        }
    }
    // modal de cadastro de fornecedor
    public function modal_CadastroFornecedor()
    {
        print '<div class="modal fade sgha-modal" id="modal_fornecedor" tabindex="-1" aria-labelledby="modalFornecedorLabel" aria-hidden="true">';
        print '  <div class="modal-dialog modal-dialog-centered modal-lg">';
        print '    <div class="modal-content">';

        // Cabeçalho
        print '      <div class="modal-header sgha-modal-header--primary">';
        print '        <h5 class="modal-title" id="modalFornecedorLabel"><i class="bi bi-truck"></i> Novo Fornecedor</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';

        // Corpo da modal
        print '      <div class="modal-body">';
        print '        <form action="index.php" method="POST" id="formulario_fornecedor" class="needs-validation">';
        print '          <input type="hidden" name="origem" value="fornecedor">';
        print '          <div class="row g-3">';

        // ===== Fieldset Dados Cadastrais =====
        print '            <div class="col-12">';
        print '              <fieldset class="border border-black p-3 mb-4">';
        print '                <legend class="float-none w-auto px-2">Dados Cadastrais</legend>';
        print '                <div class="row g-3">';

        print '                  <div class="col-md-6">';
        print '                    <label for="razao_social" class="form-label">Razão Social *</label>';
        print '                    <input type="text" class="form-control" id="razao_social" name="razao_social" required placeholder="Digite a razão social" minlength="3" maxlength="150" autocomplete="off">';
        print '                  </div>';

        print '                  <div class="col-md-6">';
        print '                    <label for="cnpj" class="form-label">CNPJ *</label>';
        print '                    <input type="text" class="form-control cnpj" id="cnpj" name="cnpj" value="' . ($_SESSION['cnpj_cadastro']) . '" required placeholder="00.000.000/0000-00" pattern="\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}" autocomplete="off" readonly>';
        print '                  </div>';

        print '                  <div class="col-md-6">';
        print '                    <label for="email_fornecedor" class="form-label">E-mail *</label>';
        print '                    <input type="email" class="form-control" id="email_fornecedor" name="email" required placeholder="exemplo@email.com" maxlength="150" autocomplete="off">';
        print '                  </div>';

        // ===== Telefones dinâmicos =====
        print '                  <div class="col-md-12">';
        print '                    <div id="telefones-container-fornecedor">';
        print '                      <div class="row g-3 telefone-item mb-2">';

        print '                        <div class="col-md-4">';
        print '                          <label class="form-label">Tipo de Telefone *</label>';
        print '                          <select name="telefones[0][tipo]" class="form-select telefone-tipo">';
        print '                            <option value="">Selecione</option>';
        print '                            <option value="celular">Celular</option>';
        print '                            <option value="fixo">Fixo</option>';
        print '                          </select>';
        print '                        </div>';

        print '                        <div class="col-md-8">';
        print '                          <label class="form-label">Número de Telefone *</label>';
        print '                          <div class="input-group">';
        print '                            <input type="tel" name="telefones[0][numero]" class="form-control telefone telefone-numero" id="telefone_fornecedor_0" placeholder="(00) 00000-0000" autocomplete="off">';
        print '                            <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover">';
        print '                              <i class="bi bi-x-lg"></i>';
        print '                            </button>';
        print '                            <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar">';
        print '                              <i class="bi bi-plus-lg"></i> Adicionar';
        print '                            </button>';
        print '                          </div>';
        print '                        </div>';

        print '                      </div>'; // row telefone
        print '                    </div>';   // telefones-container-fornecedor
        print '                  </div>';     // col-md-12

        print '                </div>'; // row g-3
        print '              </fieldset>';
        print '            </div>'; // col-12

        print '          </div>'; // row g-3
        print '        </form>';
        print '      </div>'; // modal-body

        // Rodapé da modal
        print '      <div class="modal-footer d-flex justify-content-end gap-2">';
        print '        <button type="reset" form="formulario_fornecedor" class="btn btn-outline-secondary">';
        print '          <i class="bi bi-arrow-counterclockwise"></i> Limpar';
        print '        </button>';
        print '        <button type="submit" form="formulario_fornecedor" class="btn btn-success" id="cadastrar_fornecedor" name="cadastrar_fornecedor">';
        print '          <i class="bi bi-check-circle"></i> Cadastrar';
        print '        </button>';
        print '      </div>';

        print '    </div>'; // modal-content
        print '  </div>'; // modal-dialog
        print '</div>'; // modal

        // Script para abrir automaticamente
        print '<script>
            document.addEventListener("DOMContentLoaded", function() {
                var myModal = new bootstrap.Modal(document.getElementById("modal_fornecedor"));
                myModal.show();
            });
        </script>';
    }
    //Consultar Fornecedor (com limite inicial + botão Carregar mais)
    public function consultar_Fornecedor($razao_social)
    {
        $objFornecedor = new Fornecedor();
        $total = $objFornecedor->contarFornecedores($razao_social);
        $fornecedor = $objFornecedor->consultarFornecedor($razao_social, null, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($fornecedor)) {
            $this->registrarPaginacao('fornecedor', ['razao_social' => $razao_social], count($fornecedor), $total);
            $menu = $this->menu();
            include_once 'View/produto.php';
        } else {
            $this->limparConsultaAtiva('produto');
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Fornecedor não encontrado");
        }
    }
    // cadastrar fornecedor
    public function cadastrar_Fornecedor(
        $razao_social,
        $cnpj,
        $email,
        $telefones
    ) {
        // instancia a classe
        $objFornecedor = new Fornecedor();
        if ($this->validarCNPJ($cnpj) == false) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("CNPJ inválido");
        } else {
            // Invocar o método da classe Usuario para cadastrar o perfil de usuário
            if ($objFornecedor->cadastrarFornecedor(
                $razao_social,
                $cnpj,
                $email,
                $telefones
            ) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Fornecedor cadastrado com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao cadastrar Fornecedor");
            }
        }
    }
    // alterar fornecedor
    public function alterar_Fornecedor(
        $id_fornecedor,
        $razao_social,
        $cnpj,
        $email,
        $telefones
    ) {
        // instancia a classe
        $objFornecedor = new Fornecedor();
        // usand o metodo de validar cnpj e o metodo de cadastrar fornecedor
        if ($this->validarCNPJ($cnpj) == false) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("CNPJ inválido");
        } else {
            // Invocar o método da classe Usuario para cadastrar o perfil de usuário
            if ($objFornecedor->alterarFornecedor(
                $id_fornecedor,
                $razao_social,
                $cnpj,
                $email,
                $telefones
            ) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Fornecedor alterado com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao alterar Fornecedor");
            }
        }
    }
    public function excluir_Fornecedor($id_fornecedor)
    {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $objFornecedor = new Fornecedor();

        // Recebe o retorno estruturado da função
        $resultado = $objFornecedor->excluirFornecedor($id_fornecedor);

        // Carrega menu e view
        $menu = $this->menu();
        include_once 'View/produto.php';

        // Exibe mensagem
        if ($resultado['sucesso']) {
            $this->mostrarMensagemSucesso($resultado['mensagem']);
        } else {
            $this->mostrarMensagemErro($resultado['mensagem']);
        }
    }

    // Modal de Alterar Fornecedor
    public function modal_AlterarFornecedor($id_fornecedor, $razao_social, $cnpj, $email, $telefones)
    {
        print '<div class="modal fade sgha-modal" id="alterar_fornecedor' . $id_fornecedor . '" tabindex="-1" aria-labelledby="alterarFornecedorLabel' . $id_fornecedor . '" aria-hidden="true">';
        print '  <div class="modal-dialog modal-lg modal-dialog-centered">';
        print '    <div class="modal-content">';

        // Cabeçalho
        print '      <div class="modal-header sgha-modal-header--edit">';
        print '        <h5 class="modal-title" id="alterarFornecedorLabel' . $id_fornecedor . '"><i class="bi bi-pencil-square"></i> Alterar Fornecedor</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';

        // Corpo
        print '      <div class="modal-body">';
        print '        <form action="index.php" method="POST" id="form_alterar_fornecedor' . $id_fornecedor . '" class="needs-validation">';
        print '          <input type="hidden" name="id_fornecedor" value="' . $id_fornecedor . '">';

        print '          <fieldset class="border border-black p-3 mb-4">';
        print '            <legend class="float-none w-auto px-2">Dados do Fornecedor</legend>';
        print '            <div class="row g-3">';

        // Razão Social
        print '              <div class="col-md-6">';
        print '                <label for="razao_social_' . $id_fornecedor . '" class="form-label">Razão Social *</label>';
        print '                <input type="text" class="form-control" id="razao_social_' . $id_fornecedor . '" name="razao_social" value="' . htmlspecialchars($razao_social) . '" required>';
        print '              </div>';

        // CNPJ
        print '              <div class="col-md-6">';
        print '                <label for="cnpj_' . $id_fornecedor . '" class="form-label">CNPJ *</label>';
        print '                <input type="text" class="form-control cnpj" id="cnpj_' . $id_fornecedor . '" name="cnpj" value="' . htmlspecialchars($cnpj) . '" required>';
        print '              </div>';

        // Email
        print '              <div class="col-md-6">';
        print '                <label for="email_' . $id_fornecedor . '" class="form-label">E-mail *</label>';
        print '                <input type="email" class="form-control" id="email_' . $id_fornecedor . '" name="email" value="' . htmlspecialchars($email) . '" required>';
        print '              </div>';

        // Telefones
        print '              <div class="col-md-12">';
        print '                <fieldset class="border p-2 mb-3">';
        print '                  <legend class="float-none w-auto px-2">Telefones</legend>';
        print '                  <div id="telefones-container-fornecedor-' . $id_fornecedor . '">';

        // Primeira linha vazia (para adicionar novo)
        print '                    <div class="row g-3 telefone-item mb-2">';
        print '                      <div class="col-md-4">';
        print '                        <label class="form-label">Tipo de Telefone *</label>';
        print '                        <select name="telefones[0][tipo]" class="form-select telefone-tipo">';
        print '                          <option value="">Selecione...</option>';
        print '                          <option value="celular">Celular</option>';
        print '                          <option value="fixo">Fixo</option>';
        print '                        </select>';
        print '                      </div>';
        print '                      <div class="col-md-8">';
        print '                        <label class="form-label">Número de Telefone *</label>';
        print '                        <div class="input-group">';
        print '                          <input type="tel" name="telefones[0][numero]" class="form-control telefone telefone-numero" id="telefone_fornecedor_' . $id_fornecedor . '_0" placeholder="(00) 00000-0000" autocomplete="off">';
        print '                          <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover"><i class="bi bi-x-lg"></i></button>';
        print '                          <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar"><i class="bi bi-plus-lg"></i> Adicionar</button>';
        print '                        </div>';
        print '                      </div>';
        print '                    </div>';

        // Telefones existentes
        if (!empty($telefones)) {
            $rows = [];
            if (is_array($telefones)) {
                foreach ($telefones as $t) {
                    $rows[] = [
                        'id_telefone' => $t['id_telefone'] ?? null,
                        'tipo'        => strtolower(trim($t['tipo'] ?? '')),
                        'numero'      => preg_replace('/\D/', '', $t['numero'] ?? '')
                    ];
                }
            } else {
                // string do GROUP_CONCAT
                $lista = preg_split('/\s*,\s*/', $telefones);
                foreach ($lista as $item) {
                    $partes = explode(':', $item, 3);
                    if (count($partes) === 3) {
                        $rows[] = [
                            'id_telefone' => (int)$partes[0],
                            'tipo'        => strtolower(trim($partes[1])),
                            'numero'      => preg_replace('/\D/', '', $partes[2])
                        ];
                    }
                }
            }

            $index = 1;
            foreach ($rows as $r) {
                $idTel = $r['id_telefone'];
                $tipo  = htmlspecialchars($r['tipo']);
                $num   = htmlspecialchars($r['numero']);

                print '                    <div class="row g-3 telefone-item mb-2">';
                print '                      <div class="col-md-4">';
                print '                        <label class="form-label">Tipo de Telefone *</label>';
                print '                        <select name="telefones[' . $index . '][tipo]" class="form-select telefone-tipo" required>';
                $options = ['celular' => 'Celular', 'fixo' => 'Fixo'];
                foreach ($options as $val => $label) {
                    $sel = ($val === $tipo) ? 'selected' : '';
                    print "<option value=\"$val\" $sel>$label</option>";
                }
                print '                        </select>';
                print '                      </div>';
                print '                      <div class="col-md-8">';
                print '                        <label class="form-label">Número de Telefone *</label>';
                print '                        <div class="input-group">';
                print '                          <input type="tel" name="telefones[' . $index . '][numero]" class="form-control telefone telefone-numero" id="telefone_fornecedor_' . $id_fornecedor . '_' . $index . '" value="' . $num . '" placeholder="(00) 00000-0000" autocomplete="off" required>';
                if ($idTel) {
                    print '                          <input type="hidden" name="telefones[' . $index . '][id_telefone]" value="' . $idTel . '">';
                }
                print '                          <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover"><i class="bi bi-x-lg"></i></button>';
                print '                          <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar"><i class="bi bi-plus-lg"></i> Adicionar</button>';
                print '                        </div>';
                print '                      </div>';
                print '                    </div>';
                $index++;
            }
        }

        print '                  </div>'; // telefones-container
        print '                </fieldset>';
        print '              </div>'; // col-md-12

        print '            </div>'; // row g-3
        print '          </fieldset>';

        // Rodapé
        print '          <div class="modal-footer d-flex justify-content-end gap-2">';
        print '            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle"></i> Cancelar</button>';
        print '            <button type="submit" class="btn btn-primary" name="alterar_fornecedor"><i class="bi bi-check-circle"></i> Alterar</button>';
        print '          </div>';

        print '        </form>';
        print '      </div>'; // modal-body

        print '    </div>'; // modal-content
        print '  </div>'; // modal-dialog
        print '</div>'; // modal
    }
    // modal excluir fornecedor
    public function modalExcluirFornecedor($id_fornecedor, $razao_social)
    {
        $razaoSegura = htmlspecialchars($razao_social, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_fornecedor' . $id_fornecedor,
            'excluirFornecedorLabel' . $id_fornecedor,
            'Excluir Fornecedor',
            'Tem certeza que deseja excluir o fornecedor <strong>' . $razaoSegura . '</strong>?',
            ['id_fornecedor' => $id_fornecedor],
            'excluir_fornecedor'
        );
    }
    // tabela de consulta de Fornecedor
    public function tabelaConsultarFornecedor($fornecedor)
    {
        if (empty($fornecedor)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Razão Social</th>';
        print '<th scope="col">E-mail</th>';


        print '<th scope="col">Ações</th>';


        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_fornecedor">';

        foreach ($fornecedor as $valor) {
            print '<tr>';
            print '<td>' . htmlspecialchars($valor->razao_social) . '</td>';
            print '<td>' . htmlspecialchars($valor->email) . '</td>';


            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
            print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_fornecedor' . $valor->id_fornecedor . '" title="Alterar Fornecedor">
                    <i class="bi bi-pencil-square"></i>
                   </button>';
            print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_fornecedor' . $valor->id_fornecedor . '" title="Excluir Fornecedor">
                    <i class="bi bi-trash"></i>
                   </button>';
            print '<button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#detalhes_fornecedor' . $valor->id_fornecedor . '" title="Detalhes do Fornecedor">
                    <i class="bi bi-eye"></i>
                   </button>';
            print '</div>';
            print '</td>';


            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('fornecedor', 'tbody_consulta_fornecedor');
    }
    // modal de detalhes de um único fornecedor (layout organizado em cabeçalho resumo + seções)
    public function modalDetalhesFornecedor($fornecedor)
    {
        if (empty($fornecedor)) return;

        foreach ($fornecedor as $valor) {
            // Telefones
            $celular = [];
            $fixo    = [];
            if (!empty($valor->telefones)) {
                $lista = explode(',', $valor->telefones);
                foreach ($lista as $t) {
                    $partes = explode(':', $t, 3);
                    if (count($partes) === 3) {
                        $tipo   = strtolower(trim($partes[1]));
                        $numero = $this->aplicarMascaraTelefone(trim($partes[2]));
                        if ($tipo === 'celular') {
                            $celular[] = $numero;
                        } elseif ($tipo === 'fixo') {
                            $fixo[] = $numero;
                        }
                    }
                }
            }

            $razaoEsc = htmlspecialchars($valor->razao_social ?? '', ENT_QUOTES, 'UTF-8');
            $cnpjFmt  = htmlspecialchars($this->aplicarMascaraCNPJ($valor->cnpj_fornecedor ?? ''), ENT_QUOTES, 'UTF-8');
            $emailEsc = htmlspecialchars($valor->email ?? '', ENT_QUOTES, 'UTF-8');
            $chipsCel = !empty($celular)
                ? '<div class="sgha-chip-list">' . implode('', array_map(fn($n) => '<span class="sgha-chip"><i class="bi bi-phone"></i>' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</span>', $celular)) . '</div>'
                : '<span class="text-muted fw-normal">Não informado</span>';
            $chipsFixo = !empty($fixo)
                ? '<div class="sgha-chip-list">' . implode('', array_map(fn($n) => '<span class="sgha-chip"><i class="bi bi-telephone"></i>' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</span>', $fixo)) . '</div>'
                : '<span class="text-muted fw-normal">Não informado</span>';

            print '
        <div class="modal fade sgha-modal" id="detalhes_fornecedor' . (int)$valor->id_fornecedor . '" tabindex="-1"
            aria-labelledby="detalhesFornecedorLabel' . (int)$valor->id_fornecedor . '" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">

                    <div class="modal-header sgha-modal-header--info">
                        <h5 class="modal-title" id="detalhesFornecedorLabel' . (int)$valor->id_fornecedor . '">
                            <i class="bi bi-building"></i> Detalhes do Fornecedor
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>

                    <div class="modal-body">
                        <div class="sgha-detail-hero">
                            <div class="sgha-detail-hero-main">
                                <div class="sgha-detail-avatar"><i class="bi bi-truck"></i></div>
                                <div>
                                    <h6 class="sgha-detail-hero-title">' . $razaoEsc . '</h6>
                                    <div class="sgha-detail-hero-sub">Fornecedor #' . (int)$valor->id_fornecedor . '</div>
                                </div>
                            </div>
                            <div class="sgha-detail-kpi">
                                <span class="sgha-detail-kpi-label">CNPJ</span>
                                <span class="sgha-detail-kpi-value text-dark fs-6">' . $cnpjFmt . '</span>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-briefcase me-1"></i> Identificação</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card">
                                    <span class="sgha-detail-label"><i class="bi bi-building"></i> Razão Social</span>
                                    <span class="sgha-detail-value">' . $razaoEsc . '</span>
                                </div>
                                <div class="sgha-detail-card">
                                    <span class="sgha-detail-label"><i class="bi bi-card-text"></i> CNPJ</span>
                                    <span class="sgha-detail-value">' . $cnpjFmt . '</span>
                                </div>
                                <div class="sgha-detail-card">
                                    <span class="sgha-detail-label"><i class="bi bi-envelope"></i> E-mail</span>
                                    <span class="sgha-detail-value">' . ($emailEsc !== '' ? '<a href="mailto:' . $emailEsc . '" class="text-decoration-none">' . $emailEsc . '</a>' : '<span class="text-muted fw-normal">Não informado</span>') . '</span>
                                </div>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-telephone-forward me-1"></i> Contatos</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card">
                                    <span class="sgha-detail-label"><i class="bi bi-phone"></i> Celular</span>
                                    <div class="sgha-detail-value">' . $chipsCel . '</div>
                                </div>
                                <div class="sgha-detail-card">
                                    <span class="sgha-detail-label"><i class="bi bi-telephone"></i> Fixo</span>
                                    <div class="sgha-detail-value">' . $chipsFixo . '</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                    </div>

                </div>
            </div>
        </div>';
        }
    }
    // metodo de buscar fornecedor dinamicamente
    public function buscarFornecedor($fornecedor)
    {
        $objFornecedor = new Fornecedor(); // Certifique-se de que a classe Fornecedor esteja carregada
        $fornecedores = $objFornecedor->consultarFornecedorDinamico($fornecedor);

        if (!empty($fornecedores)) {
            foreach ($fornecedores as $valor) {
                $id_fornecedor = (int)$valor['id_fornecedor'];
                $razao_social = htmlspecialchars($valor['razao_social'] ?? '', ENT_QUOTES, 'UTF-8');
                $cnpj = htmlspecialchars($valor['cnpj_fornecedor'] ?? '', ENT_QUOTES, 'UTF-8');
                $cnpjHtml = $cnpj !== '' ? "<span class='sgha-ac-badge'><i class='bi bi-building'></i>{$cnpj}</span>" : '';
                print "<span class='list-group-item list-group-item-action fornecedor-item sgha-ac-item'
                    data-id='{$id_fornecedor}'
                    data-nome='{$razao_social}'
                    data-cnpj='{$cnpj}'>
                    <div class='sgha-ac-title'><span>{$razao_social}</span>{$cnpjHtml}</div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum fornecedor encontrado</span>";
        }
    }


    // PRODUTO

    // verficar produto
    public function verificar_Produto($nome_produto, $id_cor, $largura, $id_fornecedor, $id_tipo_produto)
    {
        $objproduto = new Produto();
        $produto_cad = $objproduto->verificarProduto($nome_produto, $id_cor, $largura, $id_fornecedor, $id_tipo_produto);

        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $menu = $this->menu();

        if ($produto_cad['existe']) {
            // Produto já existe
            $this->mostrarMensagemErro("Produto já cadastrado");
            include_once 'View/produto.php';
        } else {
            $_SESSION['produto_cadastro'] = [
                'nome_produto' => $nome_produto,
                'cor'          => $produto_cad['nome_cor'],
                'largura'      => $largura,
                'fornecedor'   => $produto_cad['fornecedor'],
                'id_fornecedor' => $id_fornecedor,
                'id_cor'       => $id_cor,
                'tipo_produto' => $produto_cad['nome_tipo'],
                'id_tipo_produto' => $id_tipo_produto
            ];
            include_once 'View/produto.php';
        }
    }

    // Cadastrar Produto (com dupla checagem antiduplicidade)
    public function cadastrar_Produto(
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
    ) {
        // instancia a classe
        $objproduto = new Produto();

        // Impede duplicação caso já exista outro produto com a mesma combinação identificadora
        if ($objproduto->existeProdutoDuplicado($nome_produto, $id_cor, $largura, $id_fornecedor, $id_tipo_produto)) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Já existe um produto cadastrado com o mesmo nome, tipo, cor, largura e fornecedor.");
            return;
        }

        // Invocar o método da classe Produto para cadastrar produto
        if ($objproduto->cadastrarProduto(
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
        ) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do produto
            include_once 'View/produto.php';
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Produto cadastrado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do produto
            include_once 'View/produto.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao cadastrar Produto");
        }
    }
    // consultar produto (com limite inicial + botão Carregar mais)
    public function consultar_Produto($nome_produto, $id_tipo_produto, $id_cor, $id_fornecedor)
    {
        $objproduto = new Produto();
        $total = $objproduto->contarProdutos($nome_produto, $id_tipo_produto, $id_cor, $id_fornecedor);
        $produto = $objproduto->consultarProduto($nome_produto, $id_tipo_produto, $id_cor, $id_fornecedor, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($produto)) {
            $this->registrarPaginacao('produto', [
                'nome_produto'    => $nome_produto,
                'id_tipo_produto' => $id_tipo_produto,
                'id_cor'          => $id_cor,
                'id_fornecedor'   => $id_fornecedor,
            ], count($produto), $total);
            $menu = $this->menu();
            include_once 'View/produto.php';
        } else {
            $this->limparConsultaAtiva('produto');
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Produto não encontrado");
        }
    }
    // alterar produto (com bloqueio de duplicidade e soma automática de entrada de estoque)
    public function alterar_Produto(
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
        $quantidade_adicionada = 0
    ) {
        // instancia a classe
        $objproduto = new Produto();

        // Garante que o produto não fique com as mesmas informações identificadoras de outro produto existente
        if ($objproduto->existeProdutoDuplicado($nome_produto, $id_cor, $largura, $id_fornecedor, $id_tipo_produto, $id_produto)) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Não é possível alterar: já existe outro produto cadastrado com o mesmo nome, tipo, cor, largura e fornecedor.");
            return;
        }

        if ($objproduto->alterarProduto(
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
            $img_produto
        ) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do produto
            include_once 'View/produto.php';
            // Exibir mensagem de sucesso informando a soma automática quando houver entrada de estoque
            if ((float)$quantidade_adicionada > 0) {
                $qtdFinalFmt = number_format((float)$quantidade, 2, ',', '.');
                $qtdAddFmt   = number_format((float)$quantidade_adicionada, 2, ',', '.');
                $this->mostrarMensagemSucesso("Produto alterado com sucesso! Estoque atualizado para {$qtdFinalFmt} m (+{$qtdAddFmt} m adicionados).");
            } else {
                $this->mostrarMensagemSucesso("Produto alterado com sucesso");
            }
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do produto
            include_once 'View/produto.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao alterar Produto");
        }
    }
    // excluir usuario
    public function excluir_Produto($id_produto)
    {
        // instancia a classe
        $objproduto = new Produto();
        // invocar o metodo de revisar se o produto esta em algum pedido
        if ($objproduto->produtoEmAlgumPedido($id_produto) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/produto.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Produto não pode ser excluído, pois está vinculado a um pedido");
        } else {
            // Invocar o método da classe Usuario para excluir o perfil de usuário
            if ($objproduto->excluirProduto($id_produto) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Produto excluído com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/produto.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao excluir Produto");
            }
        }
    }
    /**
     * Renderiza o painel interativo de análise de margens em tempo real e a calculadora rápida embutida
     * nas modais de cadastro completo e alteração de produto.
     */
    private function renderizarPainelMargensECalculadora(string $contextoId, bool $ehAlteracao = false): void
    {
        $ctx = htmlspecialchars($contextoId, ENT_QUOTES, 'UTF-8');
        print '                  <!-- Painel de Margens em Tempo Real + Calculadora Embutida -->';
        print '                  <div class="col-12">';
        print '                    <div class="sgha-margin-panel" data-sgha-margin-panel="' . $ctx . '">';
        print '                      <div class="sgha-margin-header">';
        print '                        <div class="d-flex align-items-center flex-wrap gap-2">';
        print '                          <span class="sgha-margin-title"><i class="bi bi-graph-up-arrow text-primary me-1"></i>Margens do Produto em Tempo Real</span>';
        print '                          <span class="badge rounded-pill bg-secondary bg-opacity-10 text-secondary sgha-margin-status" data-margin-status>Informe custo e venda</span>';
        print '                        </div>';
        print '                        <button type="button" class="btn btn-sm btn-outline-primary sgha-toggle-calc" data-calc-target="calc_box_' . $ctx . '" aria-expanded="false">';
        print '                          <i class="bi bi-calculator me-1"></i>Calculadora';
        print '                        </button>';
        print '                      </div>';

        // 4 indicadores calculados ao vivo (Lucro Unitário, Margem sobre Venda, Markup sobre Custo e Lucro Total Estimado)
        print '                      <div class="row g-2 mt-1">';
        print '                        <div class="col-6 col-md-3">';
        print '                          <div class="sgha-margin-kpi">';
        print '                            <span class="sgha-margin-kpi-label">Lucro Unitário</span>';
        print '                            <strong class="sgha-margin-kpi-value" data-margin-lucro-unit>R$ 0,00</strong>';
        print '                            <small class="sgha-margin-kpi-sub">Venda &minus; Custo</small>';
        print '                          </div>';
        print '                        </div>';
        print '                        <div class="col-6 col-md-3">';
        print '                          <div class="sgha-margin-kpi">';
        print '                            <span class="sgha-margin-kpi-label">Margem de Lucro</span>';
        print '                            <strong class="sgha-margin-kpi-value" data-margin-percent>0,00%</strong>';
        print '                            <small class="sgha-margin-kpi-sub">Sobre o valor de venda</small>';
        print '                          </div>';
        print '                        </div>';
        print '                        <div class="col-6 col-md-3">';
        print '                          <div class="sgha-margin-kpi">';
        print '                            <span class="sgha-margin-kpi-label">Markup</span>';
        print '                            <strong class="sgha-margin-kpi-value" data-margin-markup>0,00%</strong>';
        print '                            <small class="sgha-margin-kpi-sub">Sobre o custo de compra</small>';
        print '                          </div>';
        print '                        </div>';
        print '                        <div class="col-6 col-md-3">';
        print '                          <div class="sgha-margin-kpi">';
        print '                            <span class="sgha-margin-kpi-label">Lucro Estimado</span>';
        print '                            <strong class="sgha-margin-kpi-value" data-margin-lucro-total>R$ 0,00</strong>';
        print '                            <small class="sgha-margin-kpi-sub" data-margin-qtd-ref>Estoque: 0,00 m</small>';
        print '                          </div>';
        print '                        </div>';
        print '                      </div>';

        // Calculadora rápida retrátil com aplicação direta nos campos do formulário
        print '                      <div class="sgha-calc-panel d-none mt-3" id="calc_box_' . $ctx . '" data-sgha-calc>';
        print '                        <div class="row g-3 align-items-stretch">';
        print '                          <div class="col-md-7 col-lg-6">';
        print '                            <div class="sgha-calc-screen">';
        print '                              <div class="sgha-calc-expr" data-calc-expr>&nbsp;</div>';
        print '                              <div class="sgha-calc-display" data-calc-display>0</div>';
        print '                            </div>';
        print '                            <div class="sgha-calc-grid">';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--fn" data-calc-key="C">C</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--fn" data-calc-key="BACK" title="Apagar"><i class="bi bi-backspace"></i></button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--fn" data-calc-key="%">%</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--op" data-calc-key="/">÷</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="7">7</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="8">8</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="9">9</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--op" data-calc-key="*">×</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="4">4</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="5">5</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="6">6</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--op" data-calc-key="-">&minus;</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="1">1</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="2">2</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key="3">3</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--op" data-calc-key="+">+</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--zero" data-calc-key="0">0</button>';
        print '                              <button type="button" class="sgha-calc-key" data-calc-key=",">,</button>';
        print '                              <button type="button" class="sgha-calc-key sgha-calc-key--eq" data-calc-key="=">=</button>';
        print '                            </div>';
        print '                          </div>';
        print '                          <div class="col-md-5 col-lg-6 d-flex flex-column justify-content-between">';
        print '                            <div>';
        print '                              <p class="small fw-semibold text-dark mb-1"><i class="bi bi-arrow-up-right-square text-primary me-1"></i>Enviar resultado para o campo:</p>';
        print '                              <p class="small text-muted mb-2">Calcule custos, somas de rolos ou preços sugeridos e aplique com 1 clique.</p>';
        print '                              <div class="d-grid gap-2">';
        print '                                <button type="button" class="btn btn-sm btn-outline-secondary text-start sgha-calc-apply" data-calc-apply="custo_compra"><i class="bi bi-tag me-1"></i>Aplicar em Custo de Compra</button>';
        print '                                <button type="button" class="btn btn-sm btn-outline-primary text-start sgha-calc-apply" data-calc-apply="valor_venda"><i class="bi bi-cash-coin me-1"></i>Aplicar em Valor de Venda</button>';
        print '                                <button type="button" class="btn btn-sm btn-outline-dark text-start sgha-calc-apply" data-calc-apply="quantidade"><i class="bi bi-boxes me-1"></i>Aplicar em Quantidade (m)</button>';
        if ($ehAlteracao) {
            print '                                <button type="button" class="btn btn-sm btn-outline-success text-start sgha-calc-apply" data-calc-apply="adicionar_quantidade"><i class="bi bi-plus-circle me-1"></i>Aplicar em Adicionar Quantidade</button>';
        }
        print '                              </div>';
        print '                            </div>';
        print '                            <div class="mt-3 pt-2 border-top small text-muted">';
        print '                              <i class="bi bi-info-circle me-1"></i>Dica: use <strong>%</strong> para calcular acréscimos (ex.: <code>40 + 35 % =</code>).';
        print '                            </div>';
        print '                          </div>';
        print '                        </div>';
        print '                      </div>';
        print '                    </div>';
        print '                  </div>';
    }

    // Modal de cadastro de produto
    public function modal_CadastroProduto()
    {
        print '<div class="modal fade sgha-modal" id="modal_produto" tabindex="-1" aria-labelledby="modalProdutoLabel" aria-hidden="true">';
        print '  <div class="modal-dialog modal-dialog-centered modal-xl">';
        print '    <div class="modal-content">';

        // Cabeçalho
        print '      <div class="modal-header sgha-modal-header--primary">';
        print '        <h5 class="modal-title" id="modalProdutoLabel"><i class="bi bi-box-seam-fill"></i> Novo Produto</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';

        // Corpo
        print '      <div class="modal-body">';
        print '        <form action="index.php" method="POST" enctype="multipart/form-data" id="formulario_produto">';
        print '          <input type="hidden" name="origem" value="produto">';

        print '          <div class="row g-3">';
        print '            <div class="col-12">';
        print '              <fieldset class="border border-black p-3 mb-4">';
        print '                <legend class="float-none w-auto px-2">Dados do Produto</legend>';
        print '                <div class="row g-3">';

        // Imagem
        print '                  <div class="col-md-6">';
        print '                    <label for="img_produto" class="form-label">Imagem *</label>';
        print '                    <input type="file" class="form-control" id="img_produto" name="img_produto" accept="image/*">';
        print '                    <label id="legenda_imagem_cadastro" class="form-label d-block legenda"></label>';
        print '                    <div id="preview_imagem_cadastro">';
        print '                      <img src="" class="img-thumbnail d-none" style="max-width: 80px; height: auto;">';
        print '                    </div>';
        print '                  </div>';

        // Nome
        print '                  <div class="col-md-6">';
        print '                    <label for="nome_produto" class="form-label">Nome *</label>';
        print '                    <input type="text" class="form-control" id="nome_produto" name="nome_produto" readonly value="' . $_SESSION['produto_cadastro']['nome_produto'] . '" required placeholder="Digite o nome do produto">';
        print '                  </div>';

        // Tipo com botão +
        print '                  <div class="col-md-4">';
        print '                    <label for="tipo_produto" class="form-label">Tipo *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_tipo_hidden_cadastro" name="id_tipo_produto" value="' . $_SESSION['produto_cadastro']['id_tipo_produto'] . '" />';
        print '                      <div class="input-group">';
        print '                        <span class="input-group-text"><i class="bi bi-search"></i></span>';
        print '                        <input type="text" class="form-control" id="tipo_produto" placeholder="Digite o tipo de produto" readonly autocomplete="off" required value="' . $_SESSION['produto_cadastro']['tipo_produto'] . '"/>';
        print '                      </div>';
        print '                      <div id="resultado_busca_tipo" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';

        // Cor com botão +
        print '                  <div class="col-md-4">';
        print '                    <label for="cor" class="form-label">Cor *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_cor_hidden_cadastro" name="id_cor" value="' . $_SESSION['produto_cadastro']['id_cor'] . '"/>';
        print '                      <div class="input-group">';
        print '                        <input type="text" class="form-control" id="cor_cadastro" placeholder="Digite a cor" autocomplete="off" required readonly value="' . $_SESSION['produto_cadastro']['cor'] . '"/>';
        print '                      </div>';
        print '                      <div id="resultado_busca_cor_cadastro" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';

        // Quantidade
        print '                  <div class="col-md-4">';
        print '                    <label for="quantidade" class="form-label">Quantidade (m) *</label>';
        print '                    <input type="text" class="form-control quantidade" id="quantidade" name="quantidade" required placeholder="0,00" autocomplete="off">';
        print '                  </div>';

        // Quantidade mínima, Largura, Composição
        print '                  <div class="col-md-4">';
        print '                    <label for="quantidade_minima" class="form-label">Quantidade Mínima (m) *</label>';
        print '                    <input type="text" class="form-control quantidade_minima" id="quantidade_minima" name="quantidade_minima" required placeholder="0,00" autocomplete="off">';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="largura" class="form-label">Largura (m) *</label>';
        print '                    <input type="text" class="form-control" id="largura" readonly name="largura" value="' . $_SESSION['produto_cadastro']['largura'] . '" required placeholder="Digite a largura" autocomplete="off">';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="composicao" class="form-label">Composição *</label>';
        print '                    <input type="text" class="form-control" id="composicao" name="composicao" required placeholder="Digite a composição">';
        print '                  </div>';

        // Custo, Valor, Data
        print '                  <div class="col-md-4">';
        print '                    <label for="custo_compra" class="form-label">Custo de Compra *</label>';
        print '                    <div class="input-group">';
        print '                      <span class="input-group-text">R$</span>';
        print '                      <input type="text" class="form-control dinheiro" id="custo_compra" name="custo_compra" required placeholder="0,00" autocomplete="off">';
        print '                    </div>';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="valor_venda" class="form-label">Valor de Venda *</label>';
        print '                    <div class="input-group">';
        print '                      <span class="input-group-text">R$</span>';
        print '                      <input type="text" class="form-control dinheiro" id="valor_venda" name="valor_venda" required placeholder="0,00" autocomplete="off">';
        print '                    </div>';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="data_compra" class="form-label">Data Compra *</label>';
        print '                    <input type="date" class="form-control" id="data_compra" name="data_compra" required autocomplete="off">';
        print '                  </div>';

        // Painel de margens em tempo real + calculadora rápida embutida
        $this->renderizarPainelMargensECalculadora('cadastro', false);

        // NCM e Fornecedor
        print '                  <div class="col-md-6">';
        print '                    <label for="ncm_produto" class="form-label">NCM *</label>';
        print '                    <input type="text" class="form-control" id="ncm_produto" name="ncm_produto" required placeholder="Digite o código NCM" autocomplete="off"  maxlength="8" pattern="[0-9]{1,8}" title="O NCM deve conter até 8 dígitos numéricos">';
        print '                  </div>';

        print '                  <div class="col-md-6">';
        print '                    <label for="fornecedor" class="form-label">Fornecedor *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_fornecedor_hidden_cadastro" name="id_fornecedor" value="' . $_SESSION['produto_cadastro']['id_fornecedor'] . '"/>';
        print '                      <div class="input-group">';
        print '                        <span class="input-group-text"><i class="bi bi-search"></i></span>';
        print '                        <input type="text" class="form-control" id="id_fornecedor_produto_cadastro" readonly placeholder="Digite o nome do fornecedor" autocomplete="off" value="' . $_SESSION['produto_cadastro']['fornecedor'] . '"/>';
        print '                      </div>';
        print '                      <div id="resultado_busca_fornecedor_cadastro" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';
        print '                </div>'; // row g-3
        print '              </fieldset>';
        print '            </div>'; // col-12
        print '          </div>'; // row g-3
        print '        </form>';
        print '      </div>'; // modal-body
        // Rodapé
        print '      <div class="modal-footer d-flex justify-content-end gap-2">';
        print '        <button type="reset" form="formulario_produto" class="btn btn-outline-secondary">';
        print '          <i class="bi bi-arrow-counterclockwise"></i> Limpar';
        print '        </button>';
        print '        <button type="submit" form="formulario_produto" class="btn btn-success" name="cadastrar_produto">';
        print '          <i class="bi bi-check-circle"></i> Cadastrar';
        print '        </button>';
        print '      </div>';
        print '    </div>'; // modal-content
        print '  </div>'; // modal-dialog
        print '</div>'; // modal

        // Script preview imagem
        print '<script>';
        print 'document.addEventListener("DOMContentLoaded", function() {';
        print '  const modal = document.getElementById("modal_produto");';
        print '  const instance = bootstrap.Modal.getOrCreateInstance(modal);';
        print '  instance.show();';

        print '  const inputImagemCadastro = document.querySelector("#img_produto");';
        print '  const previewDivCadastro = document.querySelector("#preview_imagem_cadastro");';
        print '  const legendaLabelCadastro = document.querySelector("#legenda_imagem_cadastro");';
        print '  if (inputImagemCadastro && previewDivCadastro && legendaLabelCadastro) {';
        print '    inputImagemCadastro.addEventListener("change", function () {';
        print '      const file = this.files[0];';
        print '      if (file) {';
        print '        const reader = new FileReader();';
        print '        reader.onload = function (e) {';
        print '          previewDivCadastro.innerHTML = `<img src="${e.target.result}" class="img-thumbnail" width="80" height="auto">`;';
        print '          legendaLabelCadastro.textContent = "Imagem Selecionada:";';
        print '        };';
        print '        reader.readAsDataURL(file);';
        print '      } else {';
        print '        previewDivCadastro.innerHTML = "";';
        print '        legendaLabelCadastro.textContent = "";';
        print '      }';
        print '    });';
        print '  }';
        print '});';
        print '</script>';
    }
    // Modal de Alteração Produto
    public function modalAlterarProduto(
        $id_produto,
        $nome_produto,
        $tipo_produto,
        $id_tipo_produto,
        $id_cor,
        $cor,
        $composicao,
        $quantidade,
        $quantidade_minima,
        $largura,
        $custo_compra,
        $valor_venda,
        $data_compra,
        $ncm_produto,
        $fornecedor,
        $img_produto,
        $id_fornecedor,
    ) {
        print '<div class="modal fade sgha-modal" id="alterar_produto' . $id_produto . '" tabindex="-1" aria-labelledby="alterarProdutoLabel' . $id_produto . '" aria-hidden="true">';
        print '  <div class="modal-dialog modal-dialog-centered modal-xl">';
        print '    <div class="modal-content">';

        // Cabeçalho
        print '      <div class="modal-header sgha-modal-header--edit">';
        print '        <h5 class="modal-title" id="alterarProdutoLabel' . $id_produto . '"><i class="bi bi-pencil-square"></i> Alterar Produto</h5>';
        print '        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '      </div>';

        // Corpo
        print '      <div class="modal-body">';
        print '        <form action="index.php" method="POST" enctype="multipart/form-data" id="formulario_alterar_produto' . $id_produto . '">';
        print '          <input type="hidden" name="origem" value="produto">';
        print '          <input type="hidden" name="id_produto" value="' . $id_produto . '">';
        print '          <input type="hidden" name="imagem_antiga" value="' . $img_produto . '">';

        print '          <div class="row g-3">';
        print '            <div class="col-12">';
        print '              <fieldset class="border border-black p-3 mb-4">';
        print '                <legend class="float-none w-auto px-2">Dados do Produto</legend>';
        print '                <div class="row g-3">';

        // Imagem
        print '                  <div class="col-md-6">';
        print '                    <label for="img_produto' . $id_produto . '" class="form-label">Imagem</label>';
        if (!empty($img_produto) && file_exists($img_produto)) {
            print '                    <div class="mb-2"><img src="' . $img_produto . '" class="img-thumbnail" style="max-width: 80px; height: auto;"></div>';
        }
        print '                    <input type="file" class="form-control" id="img_produto' . $id_produto . '" name="img_produto" accept="image/*">';
        print '                    <label id="legenda_imagem' . $id_produto . '" class="form-label d-block legenda"></label>';
        print '                    <div id="preview_imagem' . $id_produto . '"></div>';
        print '                  </div>';

        // Nome
        print '                  <div class="col-md-6">';
        print '                    <label for="nome_produto' . $id_produto . '" class="form-label">Nome *</label>';
        print '                    <input type="text" class="form-control" id="nome_produto' . $id_produto . '" name="nome_produto" value="' . $nome_produto . '" required placeholder="Digite o nome do produto">';
        print '                  </div>';

        // Tipo com busca
        print '                  <div class="col-md-4">';
        print '                    <label for="tipo_produto' . $id_produto . '" class="form-label">Tipo *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_tipo_hidden' . $id_produto . '" name="id_tipo_produto"  value="' . $id_tipo_produto . '"/>';
        print '                      <div class="input-group">';
        print '                        <input type="text" class="form-control" id="tipo_produto' . $id_produto . '" readonly placeholder="Digite o tipo de produto" autocomplete="off" required value="' . $tipo_produto . '"/> ';
        print '                      </div>';
        print '                      <div id="resultado_busca_tipo' . $id_produto . '" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';

        // Cor com busca
        print '                  <div class="col-md-4">';
        print '                    <label for="cor' . $id_produto . '" class="form-label">Cor *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_cor_hidden' . $id_produto . '" name="id_cor" value="' . $id_cor . '"/>';
        print '                      <div class="input-group">';
        print '                        <input type="text" class="form-control" id="cor' . $id_produto . '" placeholder="Digite a cor" autocomplete="off" required value="' . $cor . '" readonly />';
        print '                      </div>';
        print '                      <div id="resultado_busca_cor' . $id_produto . '" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';

        // Quantidade atual + campo de entrada para soma automática de estoque
        print '                  <div class="col-md-4">';
        print '                    <label for="quantidade' . $id_produto . '" class="form-label">Qtd. Atual (m) *</label>';
        print '                    <input type="text" class="form-control quantidade" id="quantidade' . $id_produto . '" name="quantidade" required placeholder="0,00" autocomplete="off" value="' . $quantidade . '">';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="adicionar_quantidade' . $id_produto . '" class="form-label text-success">Adicionar Qtd. (Entrada)</label>';
        print '                    <div class="input-group">';
        print '                      <span class="input-group-text bg-success bg-opacity-10 text-success fw-bold">+</span>';
        print '                      <input type="text" class="form-control adicionar-quantidade" id="adicionar_quantidade' . $id_produto . '" name="adicionar_quantidade" placeholder="Ex: 25,50" autocomplete="off">';
        print '                    </div>';
        print '                    <div class="form-text small text-muted sgha-preview-estoque" data-preview-estoque>Digite o que chegou para somar automaticamente ao estoque.</div>';
        print '                  </div>';

        // Quantidade mínima, Largura, Composição
        print '                  <div class="col-md-4">';
        print '                    <label for="quantidade_minima' . $id_produto . '" class="form-label">Qtd. Mínima *</label>';
        print '                    <input type="text" class="form-control quantidade_minima" id="quantidade_minima' . $id_produto . '" name="quantidade_minima" required placeholder="0,00" autocomplete="off" value="' . $quantidade_minima . '">';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="largura' . $id_produto . '" class="form-label">Largura (m) *</label>';
        print '                    <input type="text" class="form-control" id="largura' . $id_produto . '" readonly name="largura" value="' . $largura . '" required placeholder="Digite a largura" autocomplete="off">';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="composicao' . $id_produto . '" class="form-label">Composição *</label>';
        print '                    <input type="text" class="form-control" id="composicao' . $id_produto . '" name="composicao" required placeholder="Digite a composição" value="' . $composicao . '">';
        print '                  </div>';

        // Custo, Valor, Data
        print '                  <div class="col-md-4">';
        print '                    <label for="custo_compra' . $id_produto . '" class="form-label">Custo de Compra *</label>';
        print '                    <div class="input-group">';
        print '                      <span class="input-group-text">R$</span>';
        print '                      <input type="text" class="form-control dinheiro" id="custo_compra' . $id_produto . '" name="custo_compra" required placeholder="0,00" autocomplete="off" value="' . $custo_compra . '">';
        print '                    </div>';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="valor_venda' . $id_produto . '" class="form-label">Valor de Venda *</label>';
        print '                    <div class="input-group">';
        print '                      <span class="input-group-text">R$</span>';
        print '                      <input type="text" class="form-control dinheiro" id="valor_venda' . $id_produto . '" name="valor_venda" required placeholder="0,00" autocomplete="off" value="' . $valor_venda . '">';
        print '                    </div>';
        print '                  </div>';

        print '                  <div class="col-md-4">';
        print '                    <label for="data_compra' . $id_produto . '" class="form-label">Data Compra *</label>';
        print '                    <input type="date" class="form-control" id="data_compra' . $id_produto . '" name="data_compra"  readonly required autocomplete="off" value="' . date("Y-m-d", strtotime($data_compra)) . '">';
        print '                  </div>';

        // Painel de margens em tempo real + calculadora rápida embutida
        $this->renderizarPainelMargensECalculadora('alterar_' . $id_produto, true);

        // NCM e Fornecedor
        print '                  <div class="col-md-6">';
        print '                    <label for="ncm_produto' . $id_produto . '" class="form-label">NCM *</label>';
        print '                    <input type="text" class="form-control" id="ncm_produto' . $id_produto . '" name="ncm_produto" required placeholder="Digite o código NCM" autocomplete="off" maxlength="8" pattern="[0-9]{1,8}" title="O NCM deve conter até 8 dígitos numéricos" value="' . $ncm_produto . '">';
        print '                  </div>';

        print '                  <div class="col-md-6">';
        print '                    <label for="fornecedor' . $id_produto . '" class="form-label">Fornecedor *</label>';
        print '                    <div class="sgha-autocomplete-wrap">';
        print '                      <input type="hidden" id="id_fornecedor_hidden' . $id_produto . '" name="id_fornecedor" value="' . $id_fornecedor . '"/>';
        print '                      <div class="input-group">';
        print '                        <span class="input-group-text"><i class="bi bi-search"></i></span>';
        print '                        <input type="text" class="form-control" id="id_fornecedor_produto' . $id_produto . '"  readonly placeholder="Digite o nome do fornecedor" autocomplete="off" value="' . $fornecedor . '"/>';
        print '                      </div>';
        print '                      <div id="resultado_busca_fornecedor' . $id_produto . '" class="list-group sgha-autocomplete-list"></div>';
        print '                    </div>';
        print '                  </div>';

        print '                </div>'; // row g-3
        print '              </fieldset>';
        print '            </div>'; // col-12
        print '          </div>'; // row g-3
        print '        </form>';
        print '      </div>'; // modal-body

        // Rodapé
        print '      <div class="modal-footer d-flex justify-content-end gap-2">';
        print '        <button type="button" form="formulario_alterar_produto' . $id_produto . '" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
        print '          <i class="bi bi-x-octagon"></i> Cancelar';
        print '        </button>';
        print '        <button type="submit" form="formulario_alterar_produto' . $id_produto . '" class="btn btn-primary" name="alterar_produto">';
        print '          <i class="bi bi-check-circle"></i> Alterar';
        print '        </button>';
        print '      </div>';

        print '    </div>'; // modal-content
        print '  </div>'; // modal-dialog
        print '</div>'; // modal

        // Script preview imagem
        print '<script>
            document.addEventListener("DOMContentLoaded", function () {
            const inputImagem = document.querySelector("#img_produto' . $id_produto . '");
            const previewDiv = document.querySelector("#preview_imagem' . $id_produto . '");
            const legendaLabel = document.querySelector("#legenda_imagem' . $id_produto . '");

            if (inputImagem && previewDiv && legendaLabel) {
                inputImagem.addEventListener("change", function () {
                    const file = this.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = function (e) {
                            previewDiv.innerHTML = `<img src="${e.target.result}" class="img-thumbnail" width="80" height="auto">`;
                            legendaLabel.textContent = "Nova Imagem:";
                        };
                        reader.readAsDataURL(file);
                    } else {
                        previewDiv.innerHTML = "";
                        legendaLabel.textContent = "";
                    }
                });
            }
        });
        </script>';
    }
    // modal de excluir produto
    public function modalExcluirProduto($id_produto, $nome_produto)
    {
        $nomeSeguro = htmlspecialchars($nome_produto, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_produto' . $id_produto,
            'excluirProdutoLabel' . $id_produto,
            'Excluir Produto',
            'Tem certeza que deseja excluir o produto <strong>' . $nomeSeguro . '</strong>?',
            ['id_produto' => $id_produto],
            'excluir_produto'
        );
    }
    // Tabela de consulta de produto
    public function tabelaConsultarProduto($produto)
    {
        if (empty($produto)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Imagem</th>';
        print '<th scope="col">Produto</th>';
        print '<th scope="col">Tipo</th>';
        print '<th scope="col">Cor</th>';
        print '<th scope="col">Largura</th>';
        print '<th scope="col">Qtd</th>';
        print '<th scope="col">Valor de Venda</th>';
        if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
            print '<th scope="col">Ações</th>';
        }
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_produto">';

        foreach ($produto as $valor) {
            print '<tr>';

            // Imagem
            print '<td>';
            if (!empty($valor->img_produto) && file_exists($valor->img_produto)) {
                print '<img src="' . $valor->img_produto . '" alt="Produto" class="img-thumbnail rounded mx-auto d-block" style="max-width: 70px; max-height: 70px;">';
            } else {
                print '<span class="text-muted">Sem imagem</span>';
            }
            print '</td>';

            // Campos
            print '<td>' . htmlspecialchars($valor->nome_produto) . '</td>';
            print '<td>' . htmlspecialchars($valor->tipo_produto) . '</td>';
            print '<td>' . htmlspecialchars($valor->cor) . '</td>';
            print '<td>' . $valor->largura . ' m</td>';
            print '<td>' . $valor->quantidade . ' m</td>';
            print '<td>R$ ' . number_format($valor->valor_venda, 2, ',', '.') . '</td>';

            // Ações
            if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
                print '<td>';
                print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
                print '<button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#detalhes_produto' . $valor->id_produto . '" title="Detalhes do Produto"><i class="bi bi-eye"></i></button>';
                print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_produto' . $valor->id_produto . '" title="Alterar Produto"><i class="bi bi-pencil-square"></i></button>';
                print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_produto' . $valor->id_produto . '" title="Excluir Produto"><i class="bi bi-trash"></i></button>';
                print '</div>';
                print '</td>';
            }

            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('produto', 'tbody_consulta_produto');
    }
    // Modal de detalhes de produto (layout com destaque visual + especificações + dados comerciais)
    public function modalDetalhesProduto($produto)
    {
        if (empty($produto)) return;

        foreach ($produto as $valor) {
            $idProd = (int)$valor->id_produto;
            $nomeEsc = htmlspecialchars($valor->nome_produto ?? '', ENT_QUOTES, 'UTF-8');
            $tipoEsc = htmlspecialchars($valor->tipo_produto ?? '', ENT_QUOTES, 'UTF-8');
            $corEsc  = htmlspecialchars($valor->cor ?? '', ENT_QUOTES, 'UTF-8');
            $compEsc = htmlspecialchars($valor->composicao ?? '', ENT_QUOTES, 'UTF-8');
            $qtdAtual = (float)($valor->quantidade ?? 0);
            $qtdMin   = (float)($valor->quantidade_minima ?? 0);
            $estoqueBaixo = $qtdAtual <= $qtdMin;
            $badgeEstoque = $estoqueBaixo
                ? '<span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Estoque Baixo</span>'
                : '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Estoque Regular</span>';

            print '
            <div class="modal fade sgha-modal" id="detalhes_produto' . $idProd . '" tabindex="-1" aria-labelledby="detalhesProdutoLabel' . $idProd . '" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <!-- Cabeçalho -->
                        <div class="modal-header sgha-modal-header--info">
                            <h5 class="modal-title" id="detalhesProdutoLabel' . $idProd . '"><i class="bi bi-box-seam"></i> Detalhes do Produto</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>

                        <!-- Corpo -->
                        <div class="modal-body">
                            <div class="row g-3 align-items-stretch mb-3">
                                <div class="col-md-5">
                                    <div class="sgha-product-img-frame">';
            if (!empty($valor->img_produto) && file_exists($valor->img_produto)) {
                print '
                                        <img src="' . htmlspecialchars($valor->img_produto, ENT_QUOTES, 'UTF-8') . '"
                                             alt="Imagem de ' . $nomeEsc . '">';
            } else {
                print '
                                        <div class="text-center text-muted py-4">
                                            <i class="bi bi-image fs-1 opacity-50 d-block mb-1"></i>
                                            <small>Sem imagem cadastrada</small>
                                        </div>';
            }
            print '
                                    </div>
                                </div>
                                <div class="col-md-7 d-flex flex-column justify-content-between">
                                    <div class="sgha-detail-hero mb-0 h-100 flex-column align-items-start justify-content-between">
                                        <div class="w-100">
                                            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-2">
                                                <span class="sgha-ac-badge sgha-ac-badge--accent"><i class="bi bi-tags"></i>' . $tipoEsc . '</span>
                                                ' . $badgeEstoque . '
                                            </div>
                                            <h5 class="sgha-detail-hero-title fs-5 mb-1">' . $nomeEsc . '</h5>
                                            <div class="sgha-detail-hero-sub"><i class="bi bi-palette me-1"></i>Cor: <strong>' . $corEsc . '</strong> &middot; Largura: <strong>' . number_format((float)$valor->largura, 2, ',', '.') . ' m</strong></div>
                                        </div>
                                        <div class="w-100 pt-3 mt-3 border-top d-flex align-items-end justify-content-between flex-wrap gap-2">
                                            <div>
                                                <span class="sgha-detail-kpi-label">Preço de Venda</span>
                                                <span class="sgha-detail-kpi-value fs-4">R$ ' . number_format((float)$valor->valor_venda, 2, ',', '.') . '</span>
                                            </div>
                                            <div class="text-end">
                                                <span class="sgha-detail-kpi-label">Disponível</span>
                                                <span class="fw-bold fs-6 ' . ($estoqueBaixo ? 'text-danger' : 'text-dark') . '">' . number_format($qtdAtual, 2, ',', '.') . ' m</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Especificações técnicas e estoque -->
                            <div class="sgha-detail-section">
                                <div class="sgha-detail-section-title">
                                    <span><i class="bi bi-sliders me-1"></i> Especificações e Estoque</span>
                                </div>
                                <div class="sgha-detail-grid">
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-rulers"></i> Largura</span><span class="sgha-detail-value">' . number_format((float)$valor->largura, 2, ',', '.') . ' m</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-layers"></i> Composição</span><span class="sgha-detail-value">' . ($compEsc !== '' ? $compEsc : '<span class="text-muted fw-normal">—</span>') . '</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-box2"></i> Estoque Atual</span><span class="sgha-detail-value ' . ($estoqueBaixo ? 'text-danger' : '') . '">' . number_format($qtdAtual, 2, ',', '.') . ' m</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-shield-exclamation"></i> Estoque Mínimo</span><span class="sgha-detail-value">' . number_format($qtdMin, 2, ',', '.') . ' m</span></div>
                                </div>
                            </div>';

            // Campos restritos ao administrador
            if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
                $custo = (float)($valor->custo_compra ?? 0);
                $venda = (float)($valor->valor_venda ?? 0);
                $margemPct = $venda > 0 ? (($venda - $custo) / $venda) * 100 : 0;
                $dataCompraFmt = !empty($valor->data_compra) ? date("d/m/Y", strtotime($valor->data_compra)) : '—';

                print '
                            <div class="sgha-detail-section">
                                <div class="sgha-detail-section-title">
                                    <span><i class="bi bi-lock me-1"></i> Dados Comerciais e Fornecedor</span>
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border">Acesso Administrativo</span>
                                </div>
                                <div class="sgha-detail-grid">
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-cash-stack"></i> Custo de Compra</span><span class="sgha-detail-value">R$ ' . number_format($custo, 2, ',', '.') . '</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-graph-up"></i> Margem Bruta</span><span class="sgha-detail-value ' . ($margemPct < 15 ? 'text-warning' : 'text-success') . '">' . number_format($margemPct, 1, ',', '.') . '%</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-calendar-event"></i> Data da Compra</span><span class="sgha-detail-value">' . $dataCompraFmt . '</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-upc"></i> NCM</span><span class="sgha-detail-value">' . htmlspecialchars($valor->ncm_produto ?? '—', ENT_QUOTES, 'UTF-8') . '</span></div>
                                    <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-truck"></i> Fornecedor</span><span class="sgha-detail-value">' . htmlspecialchars($valor->fornecedor ?? '—', ENT_QUOTES, 'UTF-8') . '</span></div>
                                </div>
                            </div>';
            }
            print '
                        </div>
                        <!-- Rodapé -->
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                        </div>
                    </div>
                </div>
            </div>';
        }
    }
    // Função ajax da cor do produto
    public function buscarCorProduto($cor_produto)
    {
        $objCor = new Cor();
        $cores = $objCor->consultarCor($cor_produto);
        if (!empty($cores)) {
            $cores = array_slice($cores, 0, 25);
            foreach ($cores as $valor) {
                $id_cor = (int)$valor->id_cor;
                $nome_cor = htmlspecialchars($valor->nome_cor ?? '', ENT_QUOTES, 'UTF-8');
                print "<span class='list-group-item list-group-item-action cor-item sgha-ac-item' data-id='{$id_cor}' data-nome='{$nome_cor}'>
                    <div class='sgha-ac-title'><span><i class='bi bi-palette text-primary me-1'></i>{$nome_cor}</span></div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhuma cor encontrada</span>";
        }
    }
    //  funcao ajax do tipo de tecido
    public function buscarTipoProduto($tipo_produto)
    {
        $objTipo = new TipoProduto();
        $tipo = $objTipo->consultarTipo($tipo_produto);
        if (!empty($tipo)) {
            $tipo = array_slice($tipo, 0, 25);
            foreach ($tipo as $valor) {
                $id_tipo = (int)$valor->id_tipo_produto;
                $nome_tipo = htmlspecialchars($valor->nome_tipo ?? '', ENT_QUOTES, 'UTF-8');
                print "<span class='list-group-item list-group-item-action tipo-item sgha-ac-item' data-id='{$id_tipo}' data-nome='{$nome_tipo}'>
                    <div class='sgha-ac-title'><span><i class='bi bi-tags text-primary me-1'></i>{$nome_tipo}</span></div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum tipo encontrado</span>";
        }
    }


    // COR DO PRODUTO

    // Função de cadastro de cor do produto com resposta diferenciada para requisições AJAX
    public function cadastrar_CorProduto($nome_cor, $origem)
    {
        $objCor = new Cor();

        // 1. Verifica se a cor já existe no banco de dados
        if (!empty($objCor->consultarCor($nome_cor))) {
            // Se a requisição veio do JavaScript, responde com JSON de erro
            if ($origem === 'javascript') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Esta cor já está cadastrada.']);
                exit; // Para a execução aqui
            }

            // Se for uma requisição normal, exibe a página com a mensagem de erro
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Cor já cadastrada");
            exit();
        }

        // 2. Se a cor não existe, tenta cadastrar
        $cadastrouComSucesso = $objCor->cadastrarCor($nome_cor);

        // 3. Verifica a origem para decidir o que responder
        if ($origem === 'javascript') {
            header('Content-Type: application/json');
            if ($cadastrouComSucesso) {
                echo json_encode(['success' => true, 'message' => 'Cor cadastrada com sucesso!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erro inesperado ao tentar cadastrar a cor.']);
            }
            exit; // Para a execução aqui
        } else {
            // Se for uma requisição normal, exibe a página com a mensagem apropriada
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            if ($cadastrouComSucesso) {
                $this->mostrarMensagemSucesso("Cor cadastrada com sucesso");
            } else {
                $this->mostrarMensagemErro("Erro ao cadastrar Cor");
            }
        }
    }
    // Funcao de consultara cor do produto (com limite inicial + botão Carregar mais)
    public function consultar_CorProduto($nome_cor = null)
    {
        $objCor = new Cor();
        $total = $objCor->contarCores($nome_cor);
        $cores = $objCor->consultarCor($nome_cor, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($cores)) {
            $this->registrarPaginacao('cor', ['nome_cor' => $nome_cor], count($cores), $total);
            $menu = $this->menu();
            include_once 'View/produto.php';
        } else {
            $this->limparConsultaAtiva('produto');
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Nenhuma cor encontrada");
        }
    }
    //funcao de alatarar cor
    public function alterar_CorProduto($id_cor, $nome_cor)
    {
        $objCor = new Cor();
        // Invoca o método de alteração
        if ($objCor->alterarCor($id_cor, $nome_cor) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';;
            $this->mostrarMensagemSucesso("Cor alterada com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Erro ao alterar Cor");
        }
    }
    // funcao de excluir cor
    public function excluir_CorProduto($id_cor)
    {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $objCor = new Cor();

        // Recebe o retorno estruturado da função
        $resultado = $objCor->excluirCor($id_cor);

        // Carrega menu e view
        $menu = $this->menu();
        include_once 'View/produto.php';

        // Exibe mensagem de acordo com o resultado
        if ($resultado['sucesso']) {
            $this->mostrarMensagemSucesso($resultado['mensagem']);
        } else {
            $this->mostrarMensagemErro($resultado['mensagem']);
        }
    }
    // Tabela de consulta de cor
    public function tabelaConsultaCor($cores)
    {
        if (empty($cores)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Cor</th>';
        print '<th scope="col">Ações</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_cor">';

        foreach ($cores as $valor) {
            print '<tr>';
            print '<td>' . htmlspecialchars($valor->nome_cor, ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
            print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_cor' . $valor->id_cor . '" title="Alterar Cor"><i class="bi bi-pencil-square"></i></button>';
            print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_cor' . $valor->id_cor . '" title="Excluir Cor"><i class="bi bi-trash"></i></button>';
            print '</div>';
            print '</td>';
            print '</tr>';
        }
        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('cor', 'tbody_consulta_cor');
    }
    // modal de alatar cor
    public function modalAlterarCor($id_cor, $nome_cor)
    {
        print '<div class="modal fade sgha-modal" id="alterar_cor' . $id_cor . '" tabindex="-1" aria-labelledby="alterarCorLabel' . $id_cor . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-default modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho
        print '<div class="modal-header sgha-modal-header--edit">';
        print '<h5 class="modal-title" id="alterarCorLabel' . $id_cor . '"><i class="bi bi-palette-fill"></i> Alterar Cor</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo
        print '<div class="modal-body">';
        print '<form action="index.php" method="POST" id="formulario_cor_alterar_' . $id_cor . '">';
        print '<input type="hidden" name="id_cor" value="' . $id_cor . '">';
        print '<fieldset class="border border-black p-3 mb-4">';
        print '<legend class="float-none w-auto px-2">Dados da Cor</legend>';

        print '<div class="mb-3">';
        print '<label for="nome_cor_alterar_' . $id_cor . '" class="form-label">Nome da Cor *</label>';
        print '<input type="text" class="form-control" '
            . 'id="nome_cor_alterar_' . $id_cor . '" '
            . 'name="nome_cor" '
            . 'required autocomplete="off" '
            . 'placeholder="Digite o nome da cor" '
            . 'value="' . htmlspecialchars($nome_cor, ENT_QUOTES) . '" '
            . 'minlength="3" '
            . 'maxlength="30" '
            . 'pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$" '
            . 'title="O nome da cor deve conter entre 3 e 30 caracteres, apenas letras e espaços." />';
        print '</div>';

        print '</fieldset>';
        print '</form>';
        print '</div>'; // fecha modal-body

        // Rodapé
        print '<div class="modal-footer">';
        print '<div class="container-fluid">';
        print '<div class="row g-2">';
        print '<div class="col-md-6">';
        print '<button type="button" class="btn btn-outline-secondary w-100 py-2" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle"></i> Cancelar';
        print '</button>';
        print '</div>';
        print '<div class="col-md-6">';
        print '<button type="submit" form="formulario_cor_alterar_' . $id_cor . '" name="alterar_cor_produto" class="btn btn-primary w-100 py-2">';
        print '<i class="bi bi-check-circle"></i> Alterar';
        print '</button>';
        print '</div>';
        print '</div>'; // fecha row
        print '</div>'; // fecha container-fluid
        print '</div>'; // fecha modal-footer

        print '</div>'; // fecha modal-content
        print '</div>'; // fecha modal-dialog
        print '</div>'; // fecha modal
    }
    //  modal de de excluir cor
    public function modalExcluirCor($id_cor, $nome_cor)
    {
        $corSegura = htmlspecialchars($nome_cor, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_cor' . $id_cor,
            'excluirCorLabel' . $id_cor,
            'Excluir Cor',
            'Tem certeza que deseja excluir a cor <strong>' . $corSegura . '</strong>?',
            ['id_cor' => $id_cor],
            'excluir_cor_produto'
        );
    }


    // TIPO DO PRODUTO

    // Função de cadastrar tipo de produto
    public function cadastrar_TipoProduto($nome_tipo, $origem)
    {
        $objTipoProduto = new TipoProduto();

        // 1. Verifica se o tipo de produto já existe
        if (!empty($objTipoProduto->consultarTipo($nome_tipo))) {
            // Se a requisição veio do JavaScript, responde com JSON de erro
            if ($origem === 'javascript') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Este tipo de produto já está cadastrado.']);
                exit; // Para a execução aqui
            }

            // Se for uma requisição normal, exibe a página com a mensagem de erro
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Tipo de produto já cadastrado");
            exit();
        }

        // 2. Se o tipo não existe, tenta cadastrar
        $cadastrouComSucesso = $objTipoProduto->cadastrarTipo($nome_tipo);

        // 3. Verifica a origem para decidir o que responder
        if ($origem === 'javascript') {
            header('Content-Type: application/json');
            if ($cadastrouComSucesso) {
                echo json_encode(['success' => true, 'message' => 'Tipo de produto cadastrado com sucesso!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erro inesperado ao tentar cadastrar o tipo.']);
            }
            exit; // Para a execução aqui
        } else {
            // Se for uma requisição normal, exibe a página com a mensagem apropriada
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            if ($cadastrouComSucesso) {
                $this->mostrarMensagemSucesso("Tipo de produto cadastrado com sucesso");
            } else {
                $this->mostrarMensagemErro("Erro ao cadastrar Tipo de Produto");
            }
        }
    }
    // Função de consultar tipo de produto (com limite inicial + botão Carregar mais)
    public function consultar_TipoProduto($nome_tipo = null)
    {
        $objTipoProduto = new TipoProduto();
        $total = $objTipoProduto->contarTipos($nome_tipo);
        $tiposProduto = $objTipoProduto->consultarTipo($nome_tipo, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($tiposProduto)) {
            $this->registrarPaginacao('tipo_produto', ['nome_tipo' => $nome_tipo], count($tiposProduto), $total);
            $menu = $this->menu();
            include_once 'View/produto.php';
        } else {
            $this->limparConsultaAtiva('produto');
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Nenhum tipo de produto encontrado");
        }
    }
    // Função de alterar tipo de produto
    public function alterar_TipoProduto($id_tipo_produto, $nome_tipo)
    {
        $objTipoProduto = new TipoProduto();

        if ($objTipoProduto->alterarTipo($id_tipo_produto, $nome_tipo) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemSucesso("Tipo de produto alterado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            $menu = $this->menu();
            include_once 'View/produto.php';
            $this->mostrarMensagemErro("Erro ao alterar Tipo de Produto");
        }
    }
    // Função de excluir tipo de produto
    public function excluir_TipoProduto($id_tipo_produto)
    {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $objTipoProduto = new TipoProduto();

        // Recebe o retorno estruturado da função
        $resultado = $objTipoProduto->excluirTipo($id_tipo_produto);

        // Carrega menu e view
        $menu = $this->menu();
        include_once 'View/produto.php';

        // Exibe mensagem de acordo com o resultado
        if ($resultado['sucesso']) {
            $this->mostrarMensagemSucesso($resultado['mensagem']);
        } else {
            $this->mostrarMensagemErro($resultado['mensagem']);
        }
    }

    // Tabela de consulta de tipo de produto
    public function tabelaConsultaTipoProduto($tiposProduto)
    {
        if (empty($tiposProduto)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Tipo de Produto</th>';
        print '<th scope="col">Ações</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_tipo_produto">';

        foreach ($tiposProduto as $valor) {
            print '<tr>';
            print '<td>' . htmlspecialchars($valor->nome_tipo, ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
            print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_tipo_produto' . $valor->id_tipo_produto . '" title="Alterar Tipo"><i class="bi bi-pencil-square"></i></button>';
            print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_tipo_produto' . $valor->id_tipo_produto . '" title="Excluir Tipo"><i class="bi bi-trash"></i></button>';
            print '</div>';
            print '</td>';
            print '</tr>';
        }
        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('tipo_produto', 'tbody_consulta_tipo_produto');
    }
    // Modal de alterar tipo de produto
    public function modalAlterarTipoProduto($id_tipo_produto, $nome_tipo)
    {
        print '<div class="modal fade sgha-modal" id="alterar_tipo_produto' . $id_tipo_produto . '" tabindex="-1" aria-labelledby="alterarTipoProdutoLabel' . $id_tipo_produto . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-default modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho
        print '<div class="modal-header sgha-modal-header--edit">';
        print '<h5 class="modal-title" id="alterarTipoProdutoLabel' . $id_tipo_produto . '"><i class="bi bi-tags-fill"></i> Alterar Tipo de Produto</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo
        print '<div class="modal-body">';
        print '<form action="index.php" method="POST" id="formulario_tipo_produto_alterar_' . $id_tipo_produto . '">';
        print '<input type="hidden" name="id_tipo_produto" value="' . $id_tipo_produto . '">';
        print '<fieldset class="border border-black p-3 mb-4">';
        print '<legend class="float-none w-auto px-2">Dados do Tipo de Produto</legend>';
        print '<div class="mb-3">';
        print '<label for="nome_tipo_alterar_' . $id_tipo_produto . '" class="form-label">Nome do Tipo de Produto *</label>';
        print '<input type="text" class="form-control" '
            . 'id="nome_tipo_alterar_' . $id_tipo_produto . '" '
            . 'name="nome_tipo" '
            . 'required autocomplete="off" '
            . 'placeholder="Digite o nome do tipo" '
            . 'value="' . htmlspecialchars($nome_tipo, ENT_QUOTES) . '" '
            . 'minlength="3" '
            . 'maxlength="30" '
            . 'pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$" '
            . 'title="O nome do tipo de produto deve conter entre 3 e 30 caracteres, apenas letras e espaços." />';
        print '</div>';
        print '</fieldset>';
        print '</form>';
        print '</div>';

        // Rodapé
        print '<div class="modal-footer">';
        print '<div class="container-fluid">';
        print '<div class="row g-2">';
        print '<div class="col-md-6">';
        print '<button type="button" class="btn btn-outline-secondary w-100 py-2" data-bs-dismiss="modal"><i class="bi bi-x-circle"></i> Cancelar</button>';
        print '</div>';
        print '<div class="col-md-6">';
        print '<button type="submit" form="formulario_tipo_produto_alterar_' . $id_tipo_produto . '" name="alterar_tipo_produto" class="btn btn-primary w-100 py-2"><i class="bi bi-check-circle"></i> Alterar</button>';
        print '</div>';
        print '</div>';
        print '</div>';
        print '</div>';

        print '</div>';
        print '</div>';
        print '</div>';
    }
    // Modal de excluir tipo de produto
    public function modalExcluirTipoProduto($id_tipo_produto, $nome_tipo)
    {
        $tipoSeguro = htmlspecialchars($nome_tipo, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_tipo_produto' . $id_tipo_produto,
            'excluirTipoProdutoLabel' . $id_tipo_produto,
            'Excluir Tipo de Produto',
            'Tem certeza que deseja excluir o tipo <strong>' . $tipoSeguro . '</strong>?',
            ['id_tipo_produto' => $id_tipo_produto],
            'excluir_tipo_produto'
        );
    }

    // CLIENTE

    // verificar cliente
    public function consultarCliente_Cnpj($cnpj_cliente)
    {
        $objCliente = new Cliente();
        if ($objCliente->verificarCliente($cnpj_cliente)) {
            $menu = $this->menu();
            include_once 'View/cliente.php';
            $this->mostrarMensagemErro("Cliente já cadastrado");
        } else {
            $_SESSION['cnpj_cliente'] = $cnpj_cliente;
            $menu = $this->menu();
            include_once 'View/cliente.php';
        }
    }
    // consultar cliente (com limite inicial + botão Carregar mais)
    public function consultar_Cliente($nome_fantasia, $razao_social, $cnpj_cliente)
    {
        $objCliente = new Cliente();
        $total = $objCliente->contarClientes($nome_fantasia, $razao_social, $cnpj_cliente);
        $cliente = $objCliente->consultarCliente($nome_fantasia, $razao_social, $cnpj_cliente, self::LIMITE_PAGINA_CONSULTA, 0);
        if (!empty($cliente)) {
            $this->registrarPaginacao('cliente', [
                'nome_fantasia' => $nome_fantasia,
                'razao_social'  => $razao_social,
                'cnpj_cliente'  => $cnpj_cliente,
            ], count($cliente), $total);
            $menu = $this->menu();
            include_once 'View/cliente.php';
        } else {
            $this->limparConsultaAtiva('cliente');
            $menu = $this->menu();
            include_once 'View/cliente.php';
            $this->mostrarMensagemErro("Cliente não encontrado");
        }
    }
    // funcoes auxiliares para aplicar mascaras na tabela e nos detalhes:
    private function aplicarMascaraCNPJ($cnpj)
    {
        return preg_replace("/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/", "$1.$2.$3/$4-$5", $cnpj);
    }
    // funcao auxiliar de mascara para telefone
    private function aplicarMascaraTelefone($numero)
    {
        $numero = preg_replace('/\D/', '', $numero);
        if (strlen($numero) === 11) {
            return preg_replace("/^(\d{2})(\d{5})(\d{4})$/", "($1) $2-$3", $numero);
        } elseif (strlen($numero) === 10) {
            return preg_replace("/^(\d{2})(\d{4})(\d{4})$/", "($1) $2-$3", $numero);
        }
        return $numero;
    }
    // funcao auxiliar para mascara de cep
    private function aplicarMascaraCEP($cep)
    {
        return preg_replace("/^(\d{5})(\d{3})$/", "$1-$2", $cep);
    }
    // tabela de consulta de cliente
    public function tabelaConsultarCliente($cliente)
    {
        if (empty($cliente)) return;
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Representante</th>';
        print '<th scope="col">Nome Fantasia</th>';
        // print '<th scope="col">E-mail</th>'; // REMOVIDO
        print '<th scope="col">Limite de Crédito</th>';

        // Lógica condicional para colunas
        if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
            print '<th scope="col">Ações</th>';
        } else {
            // Colunas de telefone para outros perfis
            print '<th scope="col">Celular</th>';
            print '<th scope="col">Fixo</th>';
        }

        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_cliente">';

        foreach ($cliente as $valor) {
            // Formata limite de crédito
            $limite = number_format($valor->limite_credito, 2, ',', '.');

            // *** LÓGICA DE TRATAMENTO DE TELEFONE (copiada da sua modal) ***
            $celular = [];
            $fixo    = [];
            if (!empty($valor->telefones)) {
                $lista = explode(',', $valor->telefones);
                foreach ($lista as $t) {
                    $partes = explode(':', $t, 3);
                    if (count($partes) === 3) {
                        $tipo   = strtolower(trim($partes[1]));
                        $numero = $this->aplicarMascaraTelefone(trim($partes[2]));
                        if ($tipo === 'celular') {
                            $celular[] = $numero;
                        } elseif ($tipo === 'fixo') {
                            $fixo[] = $numero;
                        }
                    }
                }
            }
            // Monta a linha da tabela
            print '<tr>';
            print '<td>' . htmlspecialchars($valor->nome_representante) . '</td>';
            print '<td>' . htmlspecialchars($valor->nome_fantasia) . '</td>';
            // print '<td>' . htmlspecialchars($valor->email) . '</td>'; // REMOVIDO
            print '<td>R$ ' . $limite . '</td>';
            // Lógica condicional para células
            if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
                // Célula de Ações para Admins
                print '<td>';
                print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
                print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_cliente' . $valor->id_cliente . '" title="Alterar Cliente">
                                    <i class="bi bi-pencil-square"></i>
                                </button>';
                print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_cliente' . $valor->id_cliente . '" title="Excluir Cliente">
                                    <i class="bi bi-trash"></i>
                                </button>';
                print '<button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#detalhes_cliente' . $valor->id_cliente . '" title="Detalhes do Cliente">
                                    <i class="bi bi-eye"></i>
                                </button>';
                print '</div>';
                print '</td>';
            } else {
                // Células de Telefone para outros perfis
                // Mostra o primeiro telefone encontrado ou um traço
                $celular_str = !empty($celular) ? htmlspecialchars($celular[0]) : '<span class="text-muted">—</span>';
                $fixo_str    = !empty($fixo)    ? htmlspecialchars($fixo[0])    : '<span class="text-muted">—</span>';

                print '<td>' . $celular_str . '</td>';
                print '<td>' . $fixo_str . '</td>';
            }
            print '</tr>';
        }
        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('cliente', 'tbody_consulta_cliente');
    }
    // modal de detalhes de um único cliente (layout organizado com hero + 3 seções claras)
    public function modalDetalhesCliente($cliente)
    {
        if (empty($cliente)) return;

        foreach ($cliente as $valor) {
            // Telefones
            $celular = [];
            $fixo    = [];
            if (!empty($valor->telefones)) {
                $lista = explode(',', $valor->telefones);
                foreach ($lista as $t) {
                    $partes = explode(':', $t, 3);
                    if (count($partes) === 3) {
                        $tipo   = strtolower(trim($partes[1]));
                        $numero = $this->aplicarMascaraTelefone(trim($partes[2]));
                        if ($tipo === 'celular') {
                            $celular[] = $numero;
                        } elseif ($tipo === 'fixo') {
                            $fixo[] = $numero;
                        }
                    }
                }
            }

            $idCli      = (int)$valor->id_cliente;
            $fantasia   = htmlspecialchars($valor->nome_fantasia ?? '', ENT_QUOTES, 'UTF-8');
            $razao      = htmlspecialchars($valor->razao_social ?? '', ENT_QUOTES, 'UTF-8');
            $rep        = htmlspecialchars($valor->nome_representante ?? '', ENT_QUOTES, 'UTF-8');
            $cnpjFmt    = htmlspecialchars($this->aplicarMascaraCNPJ($valor->cnpj_cliente ?? ''), ENT_QUOTES, 'UTF-8');
            $emailEsc   = htmlspecialchars($valor->email ?? '', ENT_QUOTES, 'UTF-8');
            $ieEsc      = !empty($valor->inscricao_estadual) ? htmlspecialchars($valor->inscricao_estadual, ENT_QUOTES, 'UTF-8') : '<span class="text-muted fw-normal">Não informada</span>';
            $limiteFmt  = 'R$ ' . number_format((float)$valor->limite_credito, 2, ',', '.');
            $chipsCel   = !empty($celular)
                ? '<div class="sgha-chip-list">' . implode('', array_map(fn($n) => '<span class="sgha-chip"><i class="bi bi-phone"></i>' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</span>', $celular)) . '</div>'
                : '<span class="text-muted fw-normal">Não informado</span>';
            $chipsFixo  = !empty($fixo)
                ? '<div class="sgha-chip-list">' . implode('', array_map(fn($n) => '<span class="sgha-chip"><i class="bi bi-telephone"></i>' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '</span>', $fixo)) . '</div>'
                : '<span class="text-muted fw-normal">Não informado</span>';

            print '
        <div class="modal fade sgha-modal" id="detalhes_cliente' . $idCli . '" tabindex="-1"
            aria-labelledby="detalhesClienteLabel' . $idCli . '" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">

                    <div class="modal-header sgha-modal-header--info">
                        <h5 class="modal-title" id="detalhesClienteLabel' . $idCli . '">
                            <i class="bi bi-person-vcard"></i> Detalhes do Cliente
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>

                    <div class="modal-body">
                        <div class="sgha-detail-hero">
                            <div class="sgha-detail-hero-main">
                                <div class="sgha-detail-avatar"><i class="bi bi-building-check"></i></div>
                                <div>
                                    <h6 class="sgha-detail-hero-title">' . $fantasia . '</h6>
                                    <div class="sgha-detail-hero-sub">' . $razao . ' &middot; CNPJ: ' . $cnpjFmt . '</div>
                                </div>
                            </div>
                            <div class="sgha-detail-kpi">
                                <span class="sgha-detail-kpi-label">Limite de Crédito</span>
                                <span class="sgha-detail-kpi-value">' . $limiteFmt . '</span>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-briefcase me-1"></i> Dados Cadastrais e Fiscais</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-person"></i> Representante</span><span class="sgha-detail-value">' . $rep . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-building"></i> Razão Social</span><span class="sgha-detail-value">' . $razao . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-shop"></i> Nome Fantasia</span><span class="sgha-detail-value">' . $fantasia . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-card-text"></i> CNPJ</span><span class="sgha-detail-value">' . $cnpjFmt . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-file-earmark-text"></i> Inscrição Estadual</span><span class="sgha-detail-value">' . $ieEsc . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-envelope"></i> E-mail</span><span class="sgha-detail-value">' . ($emailEsc !== '' ? '<a href="mailto:' . $emailEsc . '" class="text-decoration-none">' . $emailEsc . '</a>' : '<span class="text-muted fw-normal">—</span>') . '</span></div>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-telephone me-1"></i> Contatos</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-phone"></i> Celular</span><div class="sgha-detail-value">' . $chipsCel . '</div></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-telephone"></i> Fixo</span><div class="sgha-detail-value">' . $chipsFixo . '</div></div>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-geo-alt me-1"></i> Endereço</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-mailbox"></i> CEP</span><span class="sgha-detail-value">' . htmlspecialchars($this->aplicarMascaraCEP($valor->cep ?? ''), ENT_QUOTES, 'UTF-8') . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-geo"></i> Cidade / UF</span><span class="sgha-detail-value">' . htmlspecialchars($valor->cidade ?? '', ENT_QUOTES, 'UTF-8') . ' — ' . htmlspecialchars($valor->estado ?? '', ENT_QUOTES, 'UTF-8') . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-signpost"></i> Bairro</span><span class="sgha-detail-value">' . htmlspecialchars($valor->bairro ?? '', ENT_QUOTES, 'UTF-8') . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-house"></i> Complemento</span><span class="sgha-detail-value">' . (!empty($valor->complemento) ? htmlspecialchars($valor->complemento, ENT_QUOTES, 'UTF-8') : '<span class="text-muted fw-normal">Não informado</span>') . '</span></div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                    </div>

                </div>
            </div>
        </div>';
        }
    }
    // cadastrar cliente
    public function cadastrar_Cliente(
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
    ) {
        // instancia a classe
        $objcliente = new Cliente();
        // invocando o metodo de validar cnpj e o metodo de cadastrar cliente
        if ($this->validarCNPJ($cnpj_cliente) == false) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/cliente.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("CNPJ inválido");
        } else {
            if ($objcliente->cadastrarCliente(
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
            ) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/cliente.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Cliente cadastrado com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/cliente.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao cadastrar Cliente");
            }
        }
    }
    // modal cadastro de cliente
    public function modal_CadastroCliente()
    {
        // Mantém o modal 'xl' (extra-largo) para ter espaço
        print '<div class="modal fade sgha-modal" id="modal_cliente" tabindex="-1" aria-labelledby="modalClienteLabel" aria-hidden="true">';
        print '   <div class="modal-dialog modal-dialog-centered modal-xl">';
        print '     <div class="modal-content">';

        // Cabeçalho da Modal
        print '       <div class="modal-header sgha-modal-header--primary">';
        print '         <h5 class="modal-title" id="modalClienteLabel"><i class="bi bi-person-plus-fill"></i> Novo Cliente</h5>';
        print '         <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '       </div>';

        // Corpo da Modal
        print '       <div class="modal-body">';
        print '         <form action="index.php" method="POST" id="formulario_cliente" class="needs-validation">';

        // ===== LINHA 1: DADOS E ENDEREÇO =====
        print '           <div class="row g-3">';

        // --- Coluna da Esquerda (Dados Cadastrais) ---
        print '             <div class="col-md-6">';
        print '               <fieldset class="border border-black p-3 mb-3">';
        print '                 <legend class="float-none w-auto px-2">Dados Cadastrais</legend>';
        print '                 <div class="row g-3">';

        print '                   <div class="col-md-6">';
        print '                     <label for="nome_representante" class="form-label">Nome do Representante*</label>';
        print '                     <input type="text" class="form-control" id="nome_representante" name="nome_representante" required placeholder="Digite o nome do responsável" pattern="^[A-Za-zÀ-ÿ\s]{3,}$" minlength="3" maxlength="100" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="razao_social" class="form-label">Razão Social *</label>';
        print '                     <input type="text" class="form-control" id="razao_social" name="razao_social" required placeholder="Digite a razão social" minlength="3" maxlength="150" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="nome_fantasia" class="form-label">Nome Fantasia *</label>';
        print '                     <input type="text" class="form-control" id="nome_fantasia" name="nome_fantasia" required placeholder="Digite o nome fantasia" minlength="3" maxlength="150" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="cnpj_cliente" class="form-label">CNPJ *</label>';
        print '                     <input type="text" class="form-control cnpj_cliente" id="cnpj_cliente"  name="cnpj_cliente" value="' . $_SESSION['cnpj_cliente'] . '" required placeholder="00.000.000/0000-00" pattern="\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}" readonly autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="inscricao_estadual" class="form-label">Inscrição Estadual</label>';
        print '                     <input type="text" class="form-control" id="inscricao_estadual" name="inscricao_estadual" maxlength="15" placeholder="Digite a inscrição estadual" pattern="^[A-Za-z0-9]{3,20}$" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="email" class="form-label">E-mail *</label>';
        print '                     <input type="email" class="form-control" id="email" name="email" required placeholder="Digite o email" maxlength="150" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-12">';
        print '                     <label for="limite_credito" class="form-label">Limite de Crédito *</label>';
        print '                     <div class="input-group">';
        print '                       <span class="input-group-text">R$</span>';
        print '                       <input type="text" class="form-control dinheiro" id="limite_credito" name="limite_credito" required placeholder="0,00" autocomplete="off">';
        print '                     </div>';
        print '                   </div>';

        print '                 </div>'; // row g-3 (interno)
        print '               </fieldset>';
        print '             </div>'; // col-md-6 (Fim da Coluna Esquerda)

        // --- Coluna da Direita (Endereço) ---
        print '             <div class="col-md-6">';
        print '               <fieldset class="border border-black p-3 mb-3">'; // mb-3 aqui está OK
        print '                 <legend class="float-none w-auto px-2">Endereço</legend>';
        print '                 <div class="row g-3">';

        print '                   <div class="col-md-6">';
        print '                     <label for="cep" class="form-label">CEP *</label>';
        print '                     <input type="text" class="form-control cep" id="cep" name="cep" required placeholder="00000-000" pattern="\d{5}-\d{3}" autocomplete="off">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="estado" class="form-label">Estado (UF) *</label>';
        print '                     <input type="text" class="form-control text-uppercase" id="estado" name="estado" required placeholder="Ex: DF" pattern="[A-Za-z]{2}" maxlength="2" autocomplete="off" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">';
        print '                     <label for="cidade" class="form-label">Cidade *</label>';
        print '                     <input type="text" class="form-control" id="cidade" name="cidade" required placeholder="Digite a cidade" pattern="^[A-Za-zÀ-ÿ\s]{2,}$" maxlength="100" autocomplete="off" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">';
        print '                     <label for="bairro" class="form-label">Bairro *</label>';
        print '                     <input type="text" class="form-control" id="bairro" name="bairro" required placeholder="Digite o bairro" maxlength="100" autocomplete="off" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">';
        print '                     <label for="complemento" class="form-label">Complemento</label>';
        print '                     <input type="text" class="form-control" id="complemento" name="complemento" placeholder="Digite o complemento" maxlength="100" autocomplete="off">';
        print '                   </div>';

        print '                 </div>'; // row g-3 (interno)
        print '               </fieldset>';
        print '             </div>'; // col-md-6 (Fim da Coluna Direita)

        print '           </div>'; // FIM DA LINHA 1 (row g-3)

        // ===== LINHA 2: TELEFONES (COLUNA ÚNICA) =====
        // MUDANÇA: Bloco de telefones movido para uma nova 'row'
        print '           <div class="row g-3">';
        print '             <div class="col-12">';
        print '               <fieldset class="border border-black p-3 mb-3">';
        print '                 <legend class="float-none w-auto px-2">Telefones</legend>';
        print '                 <div id="telefones-container">';
        print '                   <div class="row g-3 telefone-item mb-2">'; // Início do primeiro item de telefone

        print '                     <div class="col-md-4">'; // Coluna do Tipo
        print '                       <label class="form-label">Tipo * </label>';
        print '                       <select name="telefones[0][tipo]" class="form-select telefone-tipo">';
        print '                         <option value="">Selecione</option>';
        print '                         <option value="celular">Celular</option>';
        print '                         <option value="fixo">Fixo</option>';
        print '                       </select>';
        print '                     </div>';

        print '                     <div class="col-md-8">'; // Coluna do Número e Botões
        print '                       <label class="form-label">Número *</label>';
        print '                       <div class="input-group">';
        print '                         <input type="tel"  name="telefones[0][numero]" class="form-control telefone telefone-numero" id="telefone_0" placeholder="(00) 00000-0000" autocomplete="off">';
        print '                         <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover">';
        print '                           <i class="bi bi-x-lg"></i>';
        print '                         </button>';
        print '                         <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar">';
        print '                           <i class="bi bi-plus-lg"></i> Adicionar'; // Adicionei o texto "Adicionar" de volta
        print '                         </button>';
        print '                       </div>';
        print '                     </div>';

        print '                   </div>'; // Fim do 'row g-3' do item de telefone
        print '                 </div>';   // telefones-container
        print '               </fieldset>';
        print '             </div>'; // col-12
        print '           </div>'; // FIM DA LINHA 2 (row g-3)

        print '         </form>';
        print '       </div>'; // modal-body

        // Rodapé da Modal
        print '       <div class="modal-footer d-flex justify-content-end gap-2">';
        print '         <button type="reset" form="formulario_cliente" class="btn btn-outline-secondary">';
        print '           <i class="bi bi-arrow-counterclockwise"></i> Limpar';
        print '         </button>';
        print '         <button type="submit" form="formulario_cliente" class="btn btn-success" id="cadastrar_cliente" name="cadastrar_cliente">';
        print '           <i class="bi bi-check-circle"></i> Cadastrar';
        print '         </button>';
        print '       </div>';
        print '     </div>'; // modal-content
        print '   </div>'; // modal-dialog
        print '</div>'; // modal
        print '<script>
            document.addEventListener("DOMContentLoaded", function() {
                var myModal = new bootstrap.Modal(document.getElementById("modal_cliente"));
                myModal.show();
            });
            </script>';
    }

    // alterar cliente
    public function alterar_Cliente(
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
    ) {
        // instancia a classe
        $objcliente = new Cliente();

        // verificar se o cnpj digitado ja pertence a OUTRO cliente
        if ($objcliente->verificarCliente($cnpj_cliente, $id_cliente) == true) {
            $menu = $this->menu();
            include_once 'View/cliente.php';
            $this->mostrarMensagemErro("Esse CNPJ já pertence a outro cliente");
        } else {
            // Invocar o método de validar cnpj e o metodo de alterar cliente
            if ($this->validarCNPJ($cnpj_cliente) == false) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/cliente.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("CNPJ inválido");
            } else {
                if ($objcliente->alterarCliente(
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
                ) == true) {
                    if (session_status() === PHP_SESSION_NONE) { session_start(); }
                    // Carregar o menu
                    $menu = $this->menu();
                    // Incluir a view do usuário
                    include_once 'View/cliente.php';
                    // Exibir mensagem de sucesso
                    $this->mostrarMensagemSucesso("Cliente alterado com sucesso");
                } else {
                    if (session_status() === PHP_SESSION_NONE) { session_start(); }
                    // Carregar o menu
                    $menu = $this->menu();
                    // Incluir a view do usuário
                    include_once 'View/cliente.php';
                    // Exibir mensagem de erro
                    $this->mostrarMensagemErro("Erro ao alterar Cliente");
                }
            }
        }
    }
    public function modal_AlterarCliente(
        $id_cliente,
        $nome_representante,
        $razao_social,
        $nome_fantasia,
        $cnpj_cliente,
        $email,
        $limite_credito,
        $inscricao_estadual,
        $telefones,
        $cidade,
        $estado,
        $bairro,
        $cep,
        $complemento
    ) {
        // MUDANÇA: de modal-lg para modal-xl
        print '<div class="modal fade sgha-modal" id="alterar_cliente' . $id_cliente . '" tabindex="-1" aria-labelledby="alterarClienteLabel' . $id_cliente . '" aria-hidden="true">';
        print '   <div class="modal-dialog modal-dialog-centered modal-xl">';
        print '     <div class="modal-content">';

        // Cabeçalho
        print '       <div class="modal-header sgha-modal-header--edit">';
        print '         <h5 class="modal-title" id="alterarClienteLabel' . $id_cliente . '"><i class="bi bi-pencil-square"></i> Alterar Cliente</h5>';
        print '         <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '       </div>';

        // Corpo
        print '       <div class="modal-body">';
        print '         <form action="index.php" method="POST" id="form_alterar_cliente' . $id_cliente . '" class="needs-validation">';
        print '           <input type="hidden" name="id_cliente" value="' . $id_cliente . '">';

        // ===== LINHA 1: DADOS E ENDEREÇO =====
        print '           <div class="row g-3">';

        // --- Coluna da Esquerda (Dados Cadastrais) ---
        // MUDANÇA: de col-12 para col-md-6
        print '             <div class="col-md-6">';
        print '               <fieldset class="border border-black p-3 mb-3">'; // mb-3
        print '                 <legend class="float-none w-auto px-2">Dados Cadastrais</legend>';
        print '                 <div class="row g-3">';

        print '                   <div class="col-md-6">';
        print '                     <label for="responsavel_' . $id_cliente . '" class="form-label">Nome do Representante*</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="text" class="form-control" id="responsavel_' . $id_cliente . '" name="nome_representante" required placeholder="Digite o nome do responsável" pattern="^[A-Za-zÀ-ÿ\s]{3,}$" minlength="3" maxlength="100" autocomplete="off" value="' . htmlspecialchars($nome_representante) . '">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="razao_social_' . $id_cliente . '" class="form-label">Razão Social *</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="text" class="form-control" id="razao_social_' . $id_cliente . '" name="razao_social" required placeholder="Digite a razão social" minlength="3" maxlength="150" autocomplete="off" value="' . htmlspecialchars($razao_social) . '">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="nome_fantasia_' . $id_cliente . '" class="form-label">Nome Fantasia *</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="text" class="form-control" id="nome_fantasia_' . $id_cliente . '" name="nome_fantasia" required placeholder="Digite o nome fantasia" minlength="3" maxlength="150" autocomplete="off" value="' . htmlspecialchars($nome_fantasia) . '">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="cnpj_cliente_' . $id_cliente . '" class="form-label">CNPJ *</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="text" class="form-control cnpj_cliente" id="cnpj_cliente_' . $id_cliente . '" name="cnpj_cliente" required placeholder="00.000.000/0000-00" pattern="\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}" autocomplete="off" value="' . htmlspecialchars($cnpj_cliente) . '">';
        print '                   </div>';

        // (O bloco de telefones foi MOVIDO para baixo)

        // Outros dados
        print '                   <div class="col-md-6">';
        print '                     <label for="inscricao_estadual_' . $id_cliente . '" class="form-label">Inscrição Estadual</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="text" class="form-control" id="inscricao_estadual_' . $id_cliente . '" name="inscricao_estadual" maxlength="15" placeholder="Digite a inscrição estadual" pattern="^[A-Za-z0-9]{3,20}$" autocomplete="off" value="' . htmlspecialchars($inscricao_estadual) . '">';
        print '                   </div>';

        print '                   <div class="col-md-6">';
        print '                     <label for="email_' . $id_cliente . '" class="form-label">E-mail *</label>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                     <input type="email" class="form-control" id="email_' . $id_cliente . '" name="email" required placeholder="Digite o email" maxlength="150" autocomplete="off" value="' . htmlspecialchars($email) . '">';
        print '                   </div>';

        print '                   <div class="col-md-12">'; // Ocupa a linha toda
        print '                     <label for="limite_credito_' . $id_cliente . '" class="form-label">Limite de Crédito *</label>';
        print '                     <div class="input-group">';
        print '                       <span class="input-group-text">R$</span>';
        // CORREÇÃO: Adicionado htmlspecialchars
        print '                       <input type="text" class="form-control dinheiro" id="limite_credito_' . $id_cliente . '" name="limite_credito" required placeholder="0,00" autocomplete="off" value="' . htmlspecialchars($limite_credito) . '">';
        print '                     </div>';
        print '                   </div>';

        print '                 </div>'; // row g-3 (interno)
        print '               </fieldset>';
        print '             </div>'; // col-md-6 (Fim da Coluna Esquerda)


        // --- Coluna da Direita (Endereço) ---
        // MUDANÇA: de col-12 para col-md-6
        print '             <div class="col-md-6">';
        print '               <fieldset class="border border-black p-3 mb-3">';
        print '                 <legend class="float-none w-auto px-2">Endereço</legend>';
        print '                 <div class="row g-3">';

        print '                   <div class="col-md-6">'; // Ajustado de 4 para 6
        print '                     <label for="cep_' . $id_cliente . '" class="form-label">CEP *</label>';
        print '                     <input type="text" class="form-control cep" id="cep_' . $id_cliente . '" name="cep" required value="' . htmlspecialchars($cep) . '" placeholder="00000-000">';
        print '                   </div>';

        print '                   <div class="col-md-6">'; // Ajustado de 4 para 6
        print '                     <label for="estado_' . $id_cliente . '" class="form-label">Estado *</label>';
        print '                     <input type="text" class="form-control" id="estado_' . $id_cliente . '" name="estado" value="' . htmlspecialchars($estado) . '" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">'; // Ajustado de 4 para 12
        print '                     <label for="cidade_' . $id_cliente . '" class="form-label">Cidade *</label>';
        print '                     <input type="text" class="form-control" id="cidade_' . $id_cliente . '" name="cidade" value="' . htmlspecialchars($cidade) . '" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">'; // Ajustado de 4 para 12
        print '                     <label for="bairro_' . $id_cliente . '" class="form-label">Bairro *</label>';
        print '                     <input type="text" class="form-control" id="bairro_' . $id_cliente . '" name="bairro" value="' . htmlspecialchars($bairro) . '" readonly>';
        print '                   </div>';

        print '                   <div class="col-md-12">'; // Ajustado de 8 para 12
        print '                     <label for="complemento_' . $id_cliente . '" class="form-label">Complemento</label>';
        print '                     <input type="text" class="form-control" id="complemento_' . $id_cliente . '" name="complemento" value="' . htmlspecialchars($complemento ?? '') . '">';
        print '                   </div>';

        print '                 </div>'; // row g-3 (interno)
        print '               </fieldset>';
        print '             </div>'; // col-md-6 (Fim da Coluna Direita)

        print '           </div>'; // FIM DA LINHA 1 (row g-3)


        // ===== LINHA 2: TELEFONES (COLUNA ÚNICA) =====
        // MUDANÇA: Bloco de telefones movido para uma nova 'row'
        print '           <div class="row g-3">';
        print '             <div class="col-12">'; // Ocupa a linha inteira
        print '               <fieldset class="border p-2 mb-3">';
        print '                 <legend class="float-none w-auto px-2">Telefones</legend>';
        print '                 <div id="telefones-container-' . $id_cliente . '">';

        // (Início da sua lógica complexa de telefones - NÃO ALTERADA, APENAS MOVIDA)
        $rows = [];
        if (!empty($telefones)) {
            if (is_array($telefones)) {
                foreach ($telefones as $t) {
                    $tipoRaw   = $t['tipo'] ?? '';
                    $numeroRaw = $t['numero'] ?? '';
                    $numeroLimpo = preg_replace('/\D/', '', $numeroRaw);
                    $rows[] = ['tipo' => strtolower(trim($tipoRaw)), 'numero' => $numeroLimpo];
                }
            } else {
                // string do GROUP_CONCAT, ex: "1:celular:61999998888,2:fixo:6133334444"
                $lista = preg_split('/\s*,\s*/', $telefones);
                foreach ($lista as $item) {
                    $item = trim($item);
                    if ($item === '') continue;

                    $partes = explode(':', $item, 3);
                    if (count($partes) === 3) {
                        $idTel     = (int) $partes[0];
                        $tipo      = strtolower(trim($partes[1]));
                        $numeroRaw = trim($partes[2]);
                    } else {
                        $idTel     = null;
                        $tipo      = '';
                        $numeroRaw = trim($item);
                    }

                    $numeroLimpo = preg_replace('/\D/', '', $numeroRaw);
                    $rows[] = [
                        'id_telefone' => $idTel,
                        'tipo'        => $tipo,
                        'numero'      => $numeroLimpo
                    ];
                }
            }
        }

        // Sempre imprime uma primeira linha vazia (para adicionar novo telefone)
        print '                   <div class="row g-3 telefone-item mb-2">';
        print '                     <div class="col-md-4">';
        print '                       <label class="form-label">Tipo de Telefone *</label>';
        print '                       <select name="telefones[0][tipo]" class="form-select telefone-tipo">';
        $options = ['' => 'Selecione...', 'celular' => 'Celular', 'fixo' => 'Fixo'];
        foreach ($options as $val => $label) {
            print "<option value=\"$val\">$label</option>";
        }
        print '                       </select>';
        print '                     </div>';
        print '                     <div class="col-md-8">';
        print '                       <label class="form-label">Número de Telefone *</label>';
        print '                       <div class="input-group">';
        print '                         <input type="tel" name="telefones[0][numero]" class="form-control telefone telefone-numero" id="telefone_' . $id_cliente . '_0" placeholder="(00) 00000-0000" autocomplete="off">';
        print '                         <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover"><i class="bi bi-x-lg"></i></button>';
        print '                         <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar"><i class="bi bi-plus-lg"></i> Adicionar</button>';
        print '                       </div>';
        print '                     </div>';
        print '                   </div>';

        // Agora imprime os telefones existentes (com índice a partir de 1)
        if (!empty($rows)) {
            $index = 1;
            foreach ($rows as $r) {
                $idTel = $r['id_telefone'];
                $tipoNorm = htmlspecialchars($r['tipo']);
                $numeroVal = htmlspecialchars($r['numero']);
                print '                   <div class="row g-3 telefone-item mb-2">';
                print '                     <div class="col-md-4">';
                print '                       <label class="form-label">Tipo de Telefone *</label>';
                print '                       <select name="telefones[' . $index . '][tipo]" class="form-select telefone-tipo" required>';
                $options = ['celular' => 'Celular', 'fixo' => 'Fixo'];
                foreach ($options as $val => $label) {
                    $sel = ($val === strtolower($tipoNorm)) ? 'selected' : '';
                    print "<option value=\"$val\" $sel>$label</option>";
                }
                print '                       </select>';
                print '                     </div>';
                print '                     <div class="col-md-8">';
                print '                       <label class="form-label">Número de Telefone *</label>';
                print '                       <div class="input-group">';
                print '                         <input type="tel" name="telefones[' . $index . '][numero]" class="form-control telefone telefone-numero" id="telefone_' . $id_cliente . '_' . $index . '" placeholder="(00) 00000-0000" autocomplete="off" value="' . $numeroVal . '" required>';
                print '                         <input type="hidden" name="telefones[' . $index . '][id_telefone]" value="' . $idTel . '">';
                print '                         <button type="button" class="btn btn-outline-danger remover-telefone" title="Remover"><i class="bi bi-x-lg"></i></button>';
                print '                         <button type="button" class="btn btn-outline-success add-telefone" title="Adicionar"><i class="bi bi-plus-lg"></i> Adicionar</button>';
                print '                       </div>';
                print '                     </div>';
                print '                   </div>';
                $index++;
            }
        }
        // (Fim da sua lógica complexa de telefones)

        print '                 </div>'; // telefones-container
        print '               </fieldset>';
        print '             </div>'; // col-12
        print '           </div>'; // FIM DA LINHA 2 (row g-3)

        // Rodapé
        // MUDANÇA: Rodapé movido para DENTRO do <form>
        print '           <div class="modal-footer d-flex justify-content-end gap-2">';
        print '             <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
        print '               <i class="bi bi-x-circle"></i> Cancelar';
        print '             </button>';
        // CORREÇÃO: Adicionado o atributo 'form' (embora agora esteja dentro do form, é uma boa prática)
        print '             <button type="submit" class="btn btn-primary" name="alterar_cliente" form="form_alterar_cliente' . $id_cliente . '">';
        print '               <i class="bi bi-check-circle"></i> Alterar';
        print '             </button>';
        print '           </div>';

        print '         </form>';
        print '       </div>'; // modal-body

        print '     </div>'; // modal-content
        print '   </div>'; // modal-dialog
        print '</div>'; // modal
    }
    // excluir cliente
    public function excluir_Cliente($id_cliente)
    {
        // instancia a classe
        $objcliente = new Cliente();
        // invocar o metodo de  verificar se o cliente tem pedidos
        if ($objcliente->clienteEmAlgumPedido($id_cliente) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do usuário
            include_once 'View/cliente.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Cliente não pode ser excluído, pois possui pedidos associados");
        } else {
            if ($objcliente->excluirCliente($id_cliente) == true) {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/cliente.php';
                // Exibir mensagem de sucesso
                $this->mostrarMensagemSucesso("Cliente excluído com sucesso");
            } else {
                if (session_status() === PHP_SESSION_NONE) { session_start(); }
                // Carregar o menu
                $menu = $this->menu();
                // Incluir a view do usuário
                include_once 'View/cliente.php';
                // Exibir mensagem de erro
                $this->mostrarMensagemErro("Erro ao excluir Cliente");
            }
        }
    }
    // modal excluir cliente
    public function modal_ExcluirCliente($id_cliente, $razao_social)
    {
        $nomeSeguro = htmlspecialchars($razao_social, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_cliente' . $id_cliente,
            'excluirClienteLabel' . $id_cliente,
            'Excluir Cliente',
            'Tem certeza que deseja excluir o cliente <strong>' . $nomeSeguro . '</strong>?',
            ['id_cliente' => $id_cliente],
            'excluir_cliente'
        );
    }
    // FORMA DE PAGAMENTO

    // Método de consultar Forma de Pagamento (com limite inicial + botão Carregar mais)
    public function consultarForma_Pagamento($forma_pagamento)
    {
        $objFormaPagamento = new FormaPagamento();
        $total = $objFormaPagamento->contarFormasPagamento($forma_pagamento);
        $formas_pagamento = $objFormaPagamento->consultarFormaPagamento($forma_pagamento, self::LIMITE_PAGINA_CONSULTA, 0);

        if (!empty($formas_pagamento)) {
            $this->registrarPaginacao('forma_pagamento', ['descricao' => $forma_pagamento], count($formas_pagamento), $total);
            $menu = $this->menu();
            include_once 'View/pedido.php';
        } else {
            $this->limparConsultaAtiva('pedido');
            $menu = $this->menu();
            include_once 'View/pedido.php';
            $this->mostrarMensagemErro("Forma de pagamento não encontrada");
        }
    }
    // cadastrar forma de pagamento
    public function cadastrarForma_Pagamento($forma_pagamento)
    {
        // instancia a classe
        $objFormaPagamento = new FormaPagamento();
        // Invocar o método da classe FormaPagamento para cadastrar a forma de pagamento
        if ($objFormaPagamento->cadastrarFormaPagamento($forma_pagamento) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do pedido
            include_once 'View/pedido.php';
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Forma de pagamento cadastrada com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do pedido
            include_once 'View/pedido.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao cadastrar Forma de pagamento");
        }
    }
    //alterar forma de pagamento
    public function alterarForma_Pagamento($id_forma_pagamento, $forma_pagamento)
    {
        // instancia a classe
        $objFormaPagamento = new FormaPagamento();
        // Invocar o método da classe FormaPagamento para alterar a forma de pagamento
        if ($objFormaPagamento->alterarFormaPagamento($id_forma_pagamento, $forma_pagamento) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do pedido
            include_once 'View/pedido.php';
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Forma de pagamento alterada com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view do pedido
            include_once 'View/pedido.php';
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao alterar Forma de pagamento");
        }
    }
    // Excluir forma de pagamento
    public function excluirForma_Pagamento($id_forma_pagamento)
    {
        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        $objFormaPagamento = new FormaPagamento();

        // Chama o método da classe e recebe o retorno estruturado
        $resultado = $objFormaPagamento->excluirFormaPagamento($id_forma_pagamento);

        // Carregar o menu
        $menu = $this->menu();
        include_once 'View/pedido.php';

        // Exibir mensagem de acordo com o resultado
        if ($resultado['sucesso']) {
            $this->mostrarMensagemSucesso($resultado['mensagem']);
        } else {
            $this->mostrarMensagemErro($resultado['mensagem']);
        }
    }

    // modal de alterar forma de pagamento
    public function modalAlterarForma_Pagamento($id_forma_pagamento, $forma_pagamento)
    {
        print '<div class="modal fade sgha-modal" id="alterar_forma_pagamento' . $id_forma_pagamento . '" tabindex="-1" aria-labelledby="alterarFormaPagamentoLabel' . $id_forma_pagamento . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-dialog-centered">';
        print '<div class="modal-content">';
        print '<div class="modal-header sgha-modal-header--edit">';
        print '<h5 class="modal-title" id="alterarFormaPagamentoLabel' . $id_forma_pagamento . '"><i class="bi bi-credit-card-2-front"></i> Alterar Forma de Pagamento</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';
        print '<div class="modal-body">';
        print '<form action="index.php" method="post">';
        print '<div class="row g-3">';
        print '<div class="col-md-12">';
        print '<label for="forma_pagamento_alterar_' . $id_forma_pagamento . '" class="form-label">Forma de Pagamento</label>';
        print '<input type="text" class="form-control" '
            . 'id="forma_pagamento_alterar_' . $id_forma_pagamento . '" '
            . 'name="descricao" '
            . 'value="' . htmlspecialchars($forma_pagamento, ENT_QUOTES) . '" '
            . 'required autocomplete="off" '
            . 'placeholder="Digite a forma de pagamento" '
            . 'pattern="^[A-Za-zÀ-ÖØ-öø-ÿ0-9\s]{3,40}$" '
            . 'minlength="3" '
            . 'maxlength="40" '
            . 'title="A descrição deve conter entre 3 e 40 caracteres e pode incluir letras, números e espaços." />';
        print '</div>';
        print '</div>';
        print '<div class="d-flex justify-content-center gap-2 mt-4">';
        print '<input type="hidden" name="id_forma_pagamento" value="' . $id_forma_pagamento . '">';
        print '<button type="button" class="btn btn-outline-secondary w-50 py-2" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle"></i> Fechar';
        print '</button>';
        print '<button type="submit" name="alterar_forma_pagamento" class="btn btn-primary w-50 py-2">';
        print '<i class="bi bi-check-circle"></i> Alterar';
        print '</button>';
        print '</div>';
        print '</form>';
        print '</div>';
        print '</div>';
        print '</div>';
        print '</div>';
    }
    // modal de exclusão de forma de pagamento
    public function modalExcluirForma_Pagamento($id_forma_pagamento, $forma_pagamento)
    {
        $formaSegura = htmlspecialchars($forma_pagamento, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_forma_pagamento' . $id_forma_pagamento,
            'excluirFormaPagamentoLabel' . $id_forma_pagamento,
            'Excluir Forma de Pagamento',
            'Tem certeza que deseja excluir a forma de pagamento <strong>' . $formaSegura . '</strong>?',
            ['id_forma_pagamento' => $id_forma_pagamento],
            'excluir_forma_pagamento'
        );
    }
    // tabela de consulta de forma de pagamento
    public function tabelaConsultarForma_Pagamento($forma_pagamento)
    {
        if (empty($forma_pagamento)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Formas de Pagamento</th>';

        print '<th scope="col">Ações</th>';

        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_forma_pagamento">';
        foreach ($forma_pagamento as $valor) {
            print '<tr>';
            print '<td>' . $valor->descricao . '</td>';

            print '<td>';
            print '<div class="d-flex gap-2 justify-content-center flex-wrap">';
            print '<button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#alterar_forma_pagamento' . $valor->id_forma_pagamento . '" title="Alterar Forma de Pagamento"><i class="bi bi-pencil-square"></i></button>';
            print '<button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#excluir_forma_pagamento' . $valor->id_forma_pagamento . '" title="Excluir Forma de Pagamento"><i class="bi bi-trash"></i></button>';
            print '</div>';
            print '</td>';

            print '</tr>';
        }
        print '</tbody>';
        print '</table>';
        print '</div>';
        $this->renderizarBarraCarregarMais('forma_pagamento', 'tbody_consulta_forma_pagamento');
    }
    // select de consulta de formas pagamento (com cache em memória por requisição)
    public function selectConsultaForma_Pagamento($id_forma_pagamento = null)
    {
        if ($this->cacheFormasPagamento === null) {
            $objFormaPagamento = new FormaPagamento();
            $this->cacheFormasPagamento = $objFormaPagamento->consultarFormaPagamento(null) ?: [];
        }
        $formas_pagamento = $this->cacheFormasPagamento;

        print '<label for="id_forma_pagamento" class="form-label">Forma de Pagamento</label>';
        print '<select name="id_forma_pagamento" id="id_forma_pagamento" class="form-select" aria-label="Selecionar forma de pagamento">';
        // Opção inicial
        $selected = empty($id_forma_pagamento) ? 'selected' : '';
        print "<option value=\"\" $selected>Forma de Pagamento</option>";

        // Opções dinâmicas
        if (!empty($formas_pagamento) && is_array($formas_pagamento)) {
            foreach ($formas_pagamento as $forma) {
                $selected = ($forma->id_forma_pagamento == $id_forma_pagamento) ? 'selected' : '';
                print "<option value=\"" . htmlspecialchars($forma->id_forma_pagamento) . "\" $selected>" . htmlspecialchars($forma->descricao) . "</option>";
            }
        }
        print '</select>';
    }

    //Pedido

    // metodo de buscar cliente AJAX (resposta estruturada e adaptativa ao layout da modal)
    public function buscarCliente($cliente)
    {
        $objCliente = new Cliente();
        $clientes = $objCliente->consultarClientePedido($cliente);
        if (!empty($clientes)) {
            foreach ($clientes as $valor) {
                $id_cliente = (int)$valor['id_cliente'];
                $nome = htmlspecialchars($valor['nome_fantasia'] ?? '', ENT_QUOTES, 'UTF-8');
                $razao = htmlspecialchars($valor['razao_social'] ?? '', ENT_QUOTES, 'UTF-8');
                $cnpj = htmlspecialchars($valor['cnpj_cliente'] ?? '', ENT_QUOTES, 'UTF-8');
                $cnpjBadge = $cnpj !== '' ? "<span class='sgha-ac-badge'><i class='bi bi-card-text'></i>{$cnpj}</span>" : '';
                $razaoSub = ($razao !== '' && $razao !== $nome) ? "<span class='sgha-ac-sub'>{$razao}</span>" : '';
                print "<span class='list-group-item list-group-item-action cliente-item sgha-ac-item' data-id='{$id_cliente}' data-nome='{$nome}' data-razao='{$razao}' data-cnpj='{$cnpj}'>
                    <div class='sgha-ac-title'><span>{$nome}</span>{$cnpjBadge}</div>
                    {$razaoSub}
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum cliente encontrado</span>";
        }
    }
    // metodo de limite de credito
    public function verificarLimiteCredito($id_cliente, $valor_totalPedido)
    {
        $objCliente = new Cliente();
        $resultado = $objCliente->verificar_LimiteCredito($id_cliente, $valor_totalPedido);
        // Só retorna algo se o limite foi excedido
        if (is_array($resultado) && isset($resultado['status']) && $resultado['status'] === false) {
            header('Content-Type: application/json');
            echo json_encode([
                "status" => false,
                "mensagem" => $resultado['mensagem'],
                "limite_credito" => $resultado['limite_credito'],
                "valor_total" => $resultado['valor_total'],
                "excedente" => $resultado['excedente']
            ]);
            exit;
        }

        // Se o limite for aceito, não retorna nada
    }
    // metodo de buscar produto AJAX (layout flexível com badges para nunca quebrar a modal)
    public function buscarProduto($produto, $tipo)
    {
        $objProduto = new Produto();
        $produtos = $objProduto->consultarProdutoDinamico($produto);
        if (!empty($produtos) && !in_array($tipo, ['relatorio', 'consulta'], true)) {
            $produtos = array_filter($produtos, function ($item) {
                return (float)$item['quantidade'] > 0;
            });
        }
        if (!empty($produtos)) {
            foreach ($produtos as $valor) {
                $id_produto = (int)$valor['id_produto'];
                $nome = htmlspecialchars($valor['nome_produto'] ?? '', ENT_QUOTES, 'UTF-8');
                $largura = htmlspecialchars($valor['largura'] ?? '', ENT_QUOTES, 'UTF-8');
                $cor = htmlspecialchars($valor['cor'] ?? '', ENT_QUOTES, 'UTF-8');
                $valorVendaBruto = (float)($valor['valor_venda'] ?? 0);
                $quantidadeBruta = (float)($valor['quantidade'] ?? 0);
                $valorFormatado = number_format($valorVendaBruto, 2, ',', '.');
                $qtdFormatada = number_format($quantidadeBruta, 2, ',', '.');

                if ($tipo === 'relatorio' || $tipo === 'consulta') {
                    $estoqueClass = $quantidadeBruta > 0 ? 'sgha-ac-badge--ok' : 'sgha-ac-badge--warn';
                    print "<span class='list-group-item list-group-item-action produto-item sgha-ac-item'
                        data-id='{$id_produto}'
                        data-nome='{$nome}'
                        data-cor='{$cor}'
                        data-largura='{$largura}'>
                        <div class='sgha-ac-title'><span>{$nome}</span><span class='sgha-ac-badge {$estoqueClass}'>Est.: {$qtdFormatada} m</span></div>
                        <div class='sgha-ac-meta'>
                            <span class='sgha-ac-badge'>Cor: {$cor}</span>
                            <span class='sgha-ac-badge'>Larg.: {$largura} m</span>
                        </div>
                    </span>";
                } else {
                    $valor_venda = htmlspecialchars((string)($valor['valor_venda'] ?? '0'), ENT_QUOTES, 'UTF-8');
                    $quantidade = htmlspecialchars((string)($valor['quantidade'] ?? '0'), ENT_QUOTES, 'UTF-8');
                    print "<span class='list-group-item list-group-item-action produto-item sgha-ac-item'
                        data-id='{$id_produto}'
                        data-nome='{$nome}'
                        data-largura='{$largura}'
                        data-cor='{$cor}'
                        data-valorVenda='{$valor_venda}'
                        data-quantidade='{$quantidade}'>
                        <div class='sgha-ac-title'>
                            <span>{$nome}</span>
                            <span class='sgha-ac-badge sgha-ac-badge--accent'>R$ {$valorFormatado}</span>
                        </div>
                        <div class='sgha-ac-meta'>
                            <span class='sgha-ac-badge'>Cor: {$cor}</span>
                            <span class='sgha-ac-badge'>Larg.: {$largura} m</span>
                            <span class='sgha-ac-badge sgha-ac-badge--ok'>Est.: {$qtdFormatada} m</span>
                        </div>
                    </span>";
                }
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum produto encontrado</span>";
        }
    }

    // Busca dinâmica AJAX de usuários para autocomplete em modais de consulta
    public function buscarUsuarioDinamico($termo)
    {
        $objUsuario = new Usuario();
        $usuarios = $objUsuario->consultarUsuarioDinamico($termo);
        if (!empty($usuarios)) {
            foreach ($usuarios as $valor) {
                $id = (int)$valor['id_usuario'];
                $nome = htmlspecialchars($valor['nome_usuario'] ?? '', ENT_QUOTES, 'UTF-8');
                $email = htmlspecialchars($valor['email'] ?? '', ENT_QUOTES, 'UTF-8');
                $perfil = htmlspecialchars($valor['perfil_usuario'] ?? 'Sem perfil', ENT_QUOTES, 'UTF-8');
                print "<span class='list-group-item list-group-item-action usuario-item sgha-ac-item' data-id='{$id}' data-nome='{$nome}'>
                    <div class='sgha-ac-title'><span>{$nome}</span><span class='sgha-ac-badge sgha-ac-badge--accent'>{$perfil}</span></div>
                    <span class='sgha-ac-sub'>{$email}</span>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum usuário encontrado</span>";
        }
    }

    // Busca dinâmica AJAX de perfis de usuário
    public function buscarPerfilDinamico($termo)
    {
        $objPerfil = new Perfil();
        $perfis = $objPerfil->consultarPerfilDinamico($termo);
        if (!empty($perfis)) {
            foreach ($perfis as $valor) {
                $id = (int)$valor['id_perfil'];
                $perfil = htmlspecialchars($valor['perfil_usuario'] ?? '', ENT_QUOTES, 'UTF-8');
                print "<span class='list-group-item list-group-item-action perfil-item sgha-ac-item' data-id='{$id}' data-nome='{$perfil}'>
                    <div class='sgha-ac-title'><span><i class='bi bi-person-badge text-primary me-1'></i>{$perfil}</span></div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum perfil encontrado</span>";
        }
    }

    // Busca dinâmica AJAX de formas de pagamento
    public function buscarFormaPagamentoDinamico($termo)
    {
        $objForma = new FormaPagamento();
        $formas = $objForma->consultarFormaPagamentoDinamico($termo);
        if (!empty($formas)) {
            foreach ($formas as $valor) {
                $id = (int)$valor['id_forma_pagamento'];
                $descricao = htmlspecialchars($valor['descricao'] ?? '', ENT_QUOTES, 'UTF-8');
                print "<span class='list-group-item list-group-item-action forma-item sgha-ac-item' data-id='{$id}' data-nome='{$descricao}'>
                    <div class='sgha-ac-title'><span><i class='bi bi-credit-card text-primary me-1'></i>{$descricao}</span></div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhuma forma de pagamento encontrada</span>";
        }
    }

    // Busca dinâmica AJAX de pedidos por número ou nome do cliente
    public function buscarNumeroPedidoDinamico($termo)
    {
        $objPedido = new Pedido();
        $pedidos = $objPedido->consultarNumeroPedidoDinamico($termo);
        if (!empty($pedidos)) {
            foreach ($pedidos as $valor) {
                $id = (int)$valor['id_pedido'];
                $numero = htmlspecialchars((string)($valor['numero_pedido'] ?? ''), ENT_QUOTES, 'UTF-8');
                $cliente = htmlspecialchars($valor['nome_fantasia'] ?? '', ENT_QUOTES, 'UTF-8');
                $status = htmlspecialchars($valor['status_pedido'] ?? '', ENT_QUOTES, 'UTF-8');
                $total = number_format((float)($valor['valor_total'] ?? 0), 2, ',', '.');
                $badgeStatus = ($status === 'Finalizado') ? 'sgha-ac-badge--ok' : (($status === 'Cancelado') ? 'sgha-ac-badge--warn' : 'sgha-ac-badge--accent');
                print "<span class='list-group-item list-group-item-action pedido-item sgha-ac-item' data-id='{$id}' data-nome='{$numero}' data-cliente='{$cliente}'>
                    <div class='sgha-ac-title'><span>Pedido #{$numero}</span><span class='sgha-ac-badge {$badgeStatus}'>{$status}</span></div>
                    <div class='sgha-ac-meta'>
                        <span class='sgha-ac-badge'>{$cliente}</span>
                        <span class='sgha-ac-badge'>R$ {$total}</span>
                    </div>
                </span>";
            }
        } else {
            print "<span class='list-group-item sgha-ac-empty'><i class='bi bi-search'></i>Nenhum pedido encontrado</span>";
        }
    }
    // verificar a quantidade do produto no banco de dados
    public function verificarQuantidade($id_produto, $quantidade)
    {
        $objProduto = new Produto();
        // Invocar o método da classe Produto para verificar a quantidade
        if ($objProduto->verificarQuantidadeProduto($id_produto, $quantidade) == true) {
            print "ok";
        } else {
            print "erro_quantidade";
        }
    }
    // cadastrar pedido
    public function cadastrar_Pedido(
        $id_cliente,
        $status_pedido,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens,
        $origem
    ) {
        // instancia a classe
        $objPedido = new Pedido();
        // Invocar o método da classe Pedido para cadastrar o pedido
        if ($objPedido->cadastrarPedido(
            $id_cliente,
            $status_pedido,
            $valor_total,
            $id_forma_pagamento,
            $valor_frete,
            $itens
        ) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            if ($origem === 'pedido') {
                // Incluir a view do pedido
                include_once 'View/pedido.php';
            } else {
                // Incluir a view do pedido
                include_once 'View/principal.php';
            }
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Pedido cadastrado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            if ($origem === 'pedido') {
                // Incluir a view do pedido
                include_once 'View/pedido.php';
            } else {
                // Incluir a view do pedido
                include_once 'View/principal.php';
            }
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao cadastrar Pedido");
        }
    }
    // consultar pedidos
    public function consultar_Pedido(
        $numero_pedido,
        $id_cliente,
        $status_pedido,
        $data_pedido,
        $id_forma_pagamento,
        $origem,
        $cliente_nome = ''
    ) {
        // Instanciar a classe
        $objPedido = new Pedido();

        $total = $objPedido->contarPedidos(
            $numero_pedido,
            $id_cliente,
            $status_pedido,
            $data_pedido,
            $id_forma_pagamento,
            $cliente_nome
        );

        $pedidos = $objPedido->consultarPedido(
            $numero_pedido,
            $id_cliente,
            $status_pedido,
            $data_pedido,
            $id_forma_pagamento,
            $cliente_nome,
            self::LIMITE_PAGINA_CONSULTA,
            0
        );

        if (session_status() === PHP_SESSION_NONE) { session_start(); }

        if (!empty($pedidos)) {
            $this->registrarPaginacao('pedido', [
                'numero_pedido'      => $numero_pedido,
                'id_cliente'         => $id_cliente,
                'cliente_nome'       => $cliente_nome,
                'status_pedido'      => $status_pedido,
                'data_pedido'        => $data_pedido,
                'id_forma_pagamento' => $id_forma_pagamento,
            ], count($pedidos), $total, (string)$origem);
        } else {
            $this->limparConsultaAtiva($origem === 'principal' ? 'principal' : 'pedido');
        }

        // Carregar o menu
        $menu = $this->menu();

        // Incluir a View correta com base na origem (sempre ANTES da modal de erro)
        if ($origem === 'principal') {
            include_once 'View/principal.php';
        } else {
            include_once 'View/pedido.php';
        }

        if (empty($pedidos)) {
            $this->mostrarMensagemErro("Nenhum pedido encontrado");
        }
        exit;
    }
    // tabela de consulta de pedido
    public function tabelaConsultar_Pedido($pedidos)
    {
        if (empty($pedidos)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-striped table-hover table-bordered align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Nº Pedido</th>';
        print '<th scope="col">Cliente</th>';
        print '<th scope="col">Data</th>';
        print '<th scope="col">Status</th>';
        print '<th scope="col">Valor Total (R$)</th>';
        print '<th scope="col">Ações</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody id="tbody_consulta_pedido">';

        // CORREÇÃO: O loop agora itera sobre o array de pedidos já agrupado
        foreach ($pedidos as $pedido) {
            $status = $pedido['status_pedido'];

            print '<tr>';
            print '<th scope="row">' . htmlspecialchars($pedido['numero_pedido']) . '</th>';
            print '<td>' . htmlspecialchars($pedido['nome_fantasia']) . '</td>';
            print '<td>' . date('d/m/Y', strtotime($pedido['data_pedido'])) . '</td>';
            $badgeSt = 'bg-secondary';
            $iconeSt = 'bi-clock';
            if ($status === 'Finalizado') {
                $badgeSt = 'bg-success';
                $iconeSt = 'bi-check-circle-fill';
            } elseif ($status === 'Cancelado') {
                $badgeSt = 'bg-danger';
                $iconeSt = 'bi-x-circle-fill';
            } elseif ($status === 'Aguardando Pagamento') {
                $badgeSt = 'bg-info text-white';
                $iconeSt = 'bi-hourglass-split';
            } elseif ($status === 'Pendente') {
                $badgeSt = 'bg-warning text-dark';
                $iconeSt = 'bi-exclamation-circle-fill';
            }
            print '<td><span class="badge ' . $badgeSt . '"><i class="bi ' . $iconeSt . ' me-1"></i>' . htmlspecialchars($status) . '</span></td>';
            print '<td>R$ ' . number_format($pedido['valor_total'], 2, ',', '.') . '</td>';

            // Ações
            print '<td><div class="d-flex gap-2 justify-content-center flex-wrap">';

            if ($this->temPermissao(['Administrador', 'Administrador Master'])) {
                switch ($status) {
                    case 'Pendente':
                        // Pode alterar, aprovar ou excluir
                        $this->botao('success', 'aprovar_pedido' . $pedido['numero_pedido'], 'bi-check-circle', 'Aprovar Pedido');
                        $this->botao('warning', 'modal_alterar_pedido_' . $pedido['numero_pedido'], 'bi-pencil-square', 'Alterar Pedido');
                        $this->botao('danger', 'excluir_pedido' . $pedido['numero_pedido'], 'bi-trash', 'Excluir Pedido');
                        break;

                    case 'Aprovado':
                        // Pode finalizar o pedido
                        $this->botao('success', 'finalizar_pedido' . $pedido['numero_pedido'], 'bi-check-circle', 'Finalizar Pedido');
                        break;
                    case 'Aguardando Pagamento':
                        // Pode cancelar ou finalizar
                        $this->botao('danger', 'cancelar_pedido' . $pedido['numero_pedido'], 'bi-x-circle', 'Cancelar Pedido');
                        $this->botao('success', 'finalizar_pedido' . $pedido['numero_pedido'], 'bi-check-circle', 'Finalizar Pedido');
                        break;
                    // Finalizado e Cancelado: apenas visualização
                    default:
                        // Não ha mais acoes
                        break;
                }
            }
            // Botões sempre visíveis: Detalhes e Imprimir
            // CORREÇÃO: Usar o ID da modal correto
            print '<button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#detalhes_pedido' . htmlspecialchars($pedido['numero_pedido']) . '" title="Detalhes do Pedido"><i class="bi bi-eye"></i></button>';

            print '<a class="btn btn-secondary btn-sm" title="Imprimir Pedido" href="index.php?acao=imprimir_pedido&numero_pedido=' . urlencode($pedido['numero_pedido']) . '" target="_blank">';
            print '<i class="bi bi-printer"></i>';
            print '</a>';
            print '</div></td>';
            print '</tr>';
        }
        print '</tbody></table></div>';
        $this->renderizarBarraCarregarMais('pedido', 'tbody_consulta_pedido');
    }
    // modal de detalhes do pedido (layout executivo com hero, status semântico, resumo financeiro e itens)
    public function modalDetalhesPedido($pedidos)
    {
        if (empty($pedidos)) return;

        // CORREÇÃO: O loop agora itera sobre o array de pedidos já agrupado
        foreach ($pedidos as $pedido) {
            $itens = $pedido['itens'] ?? [];
            $numeroEsc = htmlspecialchars((string)$pedido['numero_pedido'], ENT_QUOTES, 'UTF-8');
            $clienteEsc = htmlspecialchars((string)($pedido['nome_fantasia'] ?? ''), ENT_QUOTES, 'UTF-8');
            $status = (string)($pedido['status_pedido'] ?? '');
            $statusEsc = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
            $formaEsc = htmlspecialchars((string)($pedido['descricao_forma_pagamento'] ?? 'Não informada'), ENT_QUOTES, 'UTF-8');
            $usuarioEsc = htmlspecialchars((string)($pedido['nome_usuario'] ?? ''), ENT_QUOTES, 'UTF-8');
            $dataPedFmt = !empty($pedido['data_pedido']) ? date('d/m/Y H:i', strtotime($pedido['data_pedido'])) : '—';
            $dataFinFmt = !empty($pedido['data_finalizacao']) ? date('d/m/Y H:i', strtotime($pedido['data_finalizacao'])) : '';
            $valorFrete = (float)($pedido['valor_frete'] ?? 0);
            $valorTotal = (float)($pedido['valor_total'] ?? 0);
            $subtotalItens = 0.0;
            foreach ($itens as $it) {
                $subtotalItens += (float)($it['totalValor_produto'] ?? 0);
            }

            $badgeStatusClass = 'bg-secondary';
            $iconeStatus = 'bi-clock';
            if ($status === 'Finalizado') {
                $badgeStatusClass = 'bg-success';
                $iconeStatus = 'bi-check-circle-fill';
            } elseif ($status === 'Cancelado') {
                $badgeStatusClass = 'bg-danger';
                $iconeStatus = 'bi-x-circle-fill';
            } elseif ($status === 'Aguardando Pagamento') {
                $badgeStatusClass = 'bg-info text-white';
                $iconeStatus = 'bi-hourglass-split';
            } elseif ($status === 'Pendente') {
                $badgeStatusClass = 'bg-warning text-dark';
                $iconeStatus = 'bi-exclamation-circle-fill';
            }

            print '
        <div class="modal fade sgha-modal" id="detalhes_pedido' . $numeroEsc . '" tabindex="-1" aria-labelledby="detalhesPedidoLabel' . $numeroEsc . '" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--info">
                        <h5 class="modal-title" id="detalhesPedidoLabel' . $numeroEsc . '"><i class="bi bi-receipt"></i> Pedido #' . $numeroEsc . '</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="sgha-detail-hero">
                            <div class="sgha-detail-hero-main">
                                <div class="sgha-detail-avatar"><i class="bi bi-bag-check"></i></div>
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                        <h6 class="sgha-detail-hero-title">Pedido #' . $numeroEsc . '</h6>
                                        <span class="badge ' . $badgeStatusClass . '"><i class="bi ' . $iconeStatus . ' me-1"></i>' . $statusEsc . '</span>
                                    </div>
                                    <div class="sgha-detail-hero-sub"><i class="bi bi-building me-1"></i>' . $clienteEsc . ' &middot; <i class="bi bi-calendar3 me-1"></i>' . $dataPedFmt . '</div>
                                </div>
                            </div>
                            <div class="sgha-detail-kpi">
                                <span class="sgha-detail-kpi-label">Valor Total</span>
                                <span class="sgha-detail-kpi-value">R$ ' . number_format($valorTotal, 2, ',', '.') . '</span>
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-info-circle me-1"></i> Resumo do Pedido</span>
                            </div>
                            <div class="sgha-detail-grid">
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-person-badge"></i> Cliente</span><span class="sgha-detail-value">' . $clienteEsc . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-credit-card"></i> Pagamento</span><span class="sgha-detail-value">' . $formaEsc . '</span></div>
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-truck"></i> Frete</span><span class="sgha-detail-value">R$ ' . number_format($valorFrete, 2, ',', '.') . '</span></div>';
            if ($usuarioEsc !== '') {
                print '
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-person-check"></i> Registrado por</span><span class="sgha-detail-value">' . $usuarioEsc . '</span></div>';
            }
            if ($dataFinFmt !== '') {
                print '
                                <div class="sgha-detail-card"><span class="sgha-detail-label"><i class="bi bi-calendar-check"></i> Finalização</span><span class="sgha-detail-value">' . $dataFinFmt . '</span></div>';
            }
            print '
                            </div>
                        </div>

                        <div class="sgha-detail-section">
                            <div class="sgha-detail-section-title">
                                <span><i class="bi bi-list-ul me-1"></i> Itens do Pedido</span>
                                <span class="sgha-ac-badge sgha-ac-badge--accent">' . count($itens) . ' ' . (count($itens) === 1 ? 'item' : 'itens') . '</span>
                            </div>
                            <div class="table-responsive rounded-3 border bg-white">
                                <table class="table table-hover table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Produto</th>
                                            <th>Cor</th>
                                            <th class="text-center">Larg. (m)</th>
                                            <th class="text-center">Qtd. (m)</th>
                                            <th class="text-end">Unitário</th>
                                            <th class="text-end">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>';
            if (!empty($itens)) {
                foreach ($itens as $item) {
                    print '
                                        <tr>
                                            <td class="fw-semibold text-start">' . htmlspecialchars((string)$item['nome_produto'], ENT_QUOTES, 'UTF-8') . '</td>
                                            <td>' . (!empty($item['nome_cor']) ? '<span class="sgha-ac-badge">' . htmlspecialchars((string)$item['nome_cor'], ENT_QUOTES, 'UTF-8') . '</span>' : '<span class="text-muted">—</span>') . '</td>
                                            <td class="text-center">' . (!empty($item['largura']) ? number_format((float)$item['largura'], 2, ',', '.') : '—') . '</td>
                                            <td class="text-center">' . number_format((float)$item['quantidade'], 2, ',', '.') . '</td>
                                            <td class="text-end">R$ ' . number_format((float)$item['valor_unitario'], 2, ',', '.') . '</td>
                                            <td class="text-end fw-semibold">R$ ' . number_format((float)$item['totalValor_produto'], 2, ',', '.') . '</td>
                                        </tr>';
                }
            } else {
                print '<tr><td colspan="6" class="text-center text-muted py-3">Nenhum item encontrado para este pedido.</td></tr>';
            }

            print '
                                    </tbody>
                                    <tfoot class="table-light">
                                        <tr>
                                            <td colspan="5" class="text-end text-muted small">Subtotal dos Itens</td>
                                            <td class="text-end fw-semibold">R$ ' . number_format($subtotalItens, 2, ',', '.') . '</td>
                                        </tr>
                                        <tr>
                                            <td colspan="5" class="text-end text-muted small">Frete</td>
                                            <td class="text-end fw-semibold">R$ ' . number_format($valorFrete, 2, ',', '.') . '</td>
                                        </tr>
                                        <tr>
                                            <td colspan="5" class="text-end fw-bold text-dark">Total Geral</td>
                                            <td class="text-end fw-bold text-success">R$ ' . number_format($valorTotal, 2, ',', '.') . '</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a class="btn btn-outline-primary" href="index.php?acao=imprimir_pedido&numero_pedido=' . urlencode((string)$pedido['numero_pedido']) . '" target="_blank">
                            <i class="bi bi-printer me-1"></i>Imprimir
                        </a>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                    </div>
                </div>
            </div>
        </div>';
        }
    }
    // Método auxiliar para criar botões
    private function botao($classe, $target, $icone, $titulo = '')
    {
        print '<button class="btn btn-' . $classe . ' btn-sm" data-bs-toggle="modal" data-bs-target="#' . $target . '" title="' . $titulo . '">';
        print '<i class="bi ' . $icone . '"></i>';
        print '</button>';
    }

    public function modalAlterarPedido($pedidos, $origem)
    {
        if (empty($pedidos)) return;

        // CORREÇÃO: O loop agora itera diretamente sobre o array de pedidos já agrupado.
        // A lógica anterior de reagrupamento foi removida.
        foreach ($pedidos as $pedido) {
            $idModal = 'modal_alterar_pedido_' . $pedido['numero_pedido'];
            $itens   = $pedido['itens'];
            $valorFrete = isset($pedido['valor_frete']) ? $pedido['valor_frete'] : 0;

            print '<div class="modal fade sgha-modal modal-alterar-pedido" id="' . $idModal . '" tabindex="-1" aria-labelledby="' . $idModal . '_label" aria-hidden="true">';
            print '   <div class="modal-dialog modal-xl modal-dialog-centered">';
            print '     <div class="modal-content">';

            // Cabeçalho
            print '       <div class="modal-header sgha-modal-header--edit">';
            print '         <h5 class="modal-title" id="' . $idModal . '_label">';
            print '           <i class="bi bi-pencil-square"></i> Alterar Pedido #' . htmlspecialchars($pedido['numero_pedido']);
            print '         </h5>';
            print '         <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
            print '       </div>';

            // Corpo
            print '       <div class="modal-body">';
            print '         <form action="index.php" method="POST" class="form-alterar-pedido" id="form_' . htmlspecialchars($pedido['numero_pedido']) . '">';
            print '           <input type="hidden" name="origem" value="' . htmlspecialchars($origem) . '">';
            print '           <input type="hidden" name="id_pedido" value="' . $pedido['id_pedido'] . '">';
            print '           <input type="hidden" name="alterar_pedido" value="1">';

            print '           <div class="row g-4">';

            /** LADO ESQUERDO **/
            print '             <div class="col-md-4">';

            // Cliente
            print '               <fieldset class="border rounded p-3 mb-4">';
            print '                 <legend class="float-none w-auto px-3 fw-semibold text-primary">Cliente</legend>';
            print '                 <div class="mb-3 sgha-autocomplete-wrap">';
            print '                   <label for="cliente_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '" class="form-label">Buscar Cliente</label>';
            print '                   <div class="input-group">';
            print '                     <span class="input-group-text"><i class="bi bi-search"></i></span>';
            print '                     <input type="text" class="form-control cliente-input" id="cliente_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '" name="cliente_pedido" value="' . htmlspecialchars($pedido['nome_fantasia']) . '" placeholder="Nome fantasia, razão social ou CNPJ" autocomplete="off">';
            print '                   </div>';
            print '                   <div id="resultado_busca_cliente_' . htmlspecialchars($pedido['numero_pedido']) . '" class="list-group sgha-autocomplete-list"></div>';
            print '                   <input type="hidden" class="id-cliente" name="id_cliente" value="' . $pedido['id_cliente'] . '">';
            print '                 </div>';
            print '               </fieldset>';

            // Dados do pedido
            print '               <fieldset class="border rounded p-3 mb-4">';
            print '                 <legend class="float-none w-auto px-3 fw-semibold text-primary">Dados do Pedido</legend>';
            print '                 <div class="row g-3">';
            print '                   <div class="col-md-6">';
            print '                     <label for="frete_' . htmlspecialchars($pedido['numero_pedido']) . '" class="form-label">Frete</label>';
            print '                     <input type="text" class="form-control frete" id="frete_' . htmlspecialchars($pedido['numero_pedido']) . '" name="valor_frete" value="R$ ' . number_format($valorFrete, 2, ',', '.') . '">';
            print '                   </div>';
            print '                   <div class="col-md-6">';
            print '                     <label for="valor_total_' . htmlspecialchars($pedido['numero_pedido']) . '" class="form-label">Valor Total</label>';
            print '                     <input type="text" class="form-control valor-total" id="valor_total_' . htmlspecialchars($pedido['numero_pedido']) . '" name="valor_total" readonly value="R$ ' . number_format($pedido['valor_total'], 2, ',', '.') . '">';
            print '                   </div>';
            print '                   <div class="col-12">';
            $this->selectConsultaForma_Pagamento($pedido['id_forma_pagamento']);
            print '                   </div>';
            print '                 </div>';
            print '               </fieldset>';

            print '             </div>';

            /** LADO DIREITO **/
            print '             <div class="col-md-8">';
            print '               <fieldset class="border rounded p-3 h-100">';
            print '                 <legend class="float-none w-auto px-3 fw-semibold text-primary">Produtos</legend>';

            // Busca produto
            print '                 <div class="row g-3 align-items-end mb-3">';
            print '                   <div class="col-md-8 sgha-autocomplete-wrap">';
            print '                     <label for="produto_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '" class="form-label">Buscar Produto</label>';
            print '                     <div class="input-group">';
            print '                       <span class="input-group-text"><i class="bi bi-search"></i></span>';
            print '                       <input type="text" class="form-control produto-input" id="produto_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '" name="produto_pedido" placeholder="Digite o nome, cor ou código do produto" autocomplete="off">';
            print '                     </div>';
            print '                     <div id="resultado_busca_produto_' . htmlspecialchars($pedido['numero_pedido']) . '" class="list-group sgha-autocomplete-list"></div>';
            print '                   </div>';
            print '                   <div class="col-md-4">';
            print '                     <label for="quantidade_' . htmlspecialchars($pedido['numero_pedido']) . '" class="form-label">Quantidade</label>';
            print '                     <div class="input-group">';
            print '                       <input type="text" class="form-control quantidade-input" id="quantidade_' . htmlspecialchars($pedido['numero_pedido']) . '" name="quantidade" min="1" autocomplete="off">';
            print '                       <button type="button" class="btn btn-outline-primary adicionar-produto" id="adicionar_produto_' . htmlspecialchars($pedido['numero_pedido']) . '">';
            print '                         <i class="bi bi-plus"></i>';
            print '                       </button>';
            print '                     </div>';
            print '                   </div>';
            print '                 </div>';

            // Tabela produtos
            print '                 <div class="table-responsive">';
            print '                   <label class="form-label fw-semibold">Produtos do Pedido</label>';
            print '                   <table class="table table-bordered table-striped table-sm align-middle text-center">';
            print '                     <thead class="table-light">';
            print '                       <tr>';
            print '                         <th class="text-start">Produto</th>';
            print '                         <th>Cor</th>';
            print '                         <th>Largura (m)</th>';
            print '                         <th>Quantidade</th>';
            print '                         <th>Valor Unitário</th>';
            print '                         <th>Valor Total</th>';
            print '                         <th>Ação</th>';
            print '                       </tr>';
            print '                     </thead>';
            print '                     <tbody id="tbody_lista_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '">';

            foreach ($itens as $item) {
                $valorTotalLinha = $item['quantidade'] * $item['valor_unitario'];
                print '                       <tr data-id-produto="' . $item['id_produto'] . '">';
                print '                         <td class="text-start">' . htmlspecialchars($item['nome_produto']) . '</td>';
                print '                         <td>' . (!empty($item['nome_cor']) ? htmlspecialchars($item['nome_cor']) : '-') . '</td>';
                print '                         <td>' . (!empty($item['largura']) ? htmlspecialchars($item['largura']) : '-') . '</td>';
                print '                         <td><input type="text" class="form-control form-control-sm text-center quantidade-item" name="itens[' . $item['id_produto'] . '][quantidade]" value="' . $item['quantidade'] . '" min="1"></td>';
                print '                         <td>R$ ' . number_format($item['valor_unitario'], 2, ',', '.') . '</td>';
                print '                         <td>R$ ' . number_format($valorTotalLinha, 2, ',', '.') . '</td>';
                print '                         <td class="acao-item"></td>';
                print '                         <input type="hidden" name="itens[' . $item['id_produto'] . '][id_produto]" value="' . $item['id_produto'] . '">';
                print '                         <input type="hidden" name="itens[' . $item['id_produto'] . '][valor_unitario]" value="' . $item['valor_unitario'] . '">';
                print '                         <input type="hidden" name="itens[' . $item['id_produto'] . '][valor_total]" value="' . $valorTotalLinha . '">';
                print '                       </tr>';
            }

            print '                     </tbody>';
            print '                   </table>';
            print '                 </div>';

            print '               </fieldset>';
            print '             </div>';

            print '           </div>'; // fim row

            // Rodapé
            print '           <div class="modal-footer">';
            print '             <button type="submit" class="btn btn-success salvar-pedido" id="alterar_pedido_' . htmlspecialchars($pedido['numero_pedido']) . '" disabled>';
            print '               <i class="bi bi-check-circle me-1"></i> Salvar Alterações';
            print '             </button>';
            print '             <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
            print '               <i class="bi bi-x-lg me-1"></i> Fechar';
            print '             </button>';
            print '           </div>';

            print '         </form>';
            print '       </div>';

            print '     </div>';
            print '   </div>';
            print '</div>';
        }
    }

    // modal de excluir pedido
    public function modalExcluirPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia)
    {
        $numSeguro  = htmlspecialchars((string)$numero_pedido, ENT_QUOTES, 'UTF-8');
        $nomeSeguro = htmlspecialchars($nome_fantasia, ENT_QUOTES, 'UTF-8');
        $this->renderModalConfirmacaoExclusao(
            'excluir_pedido' . $numero_pedido,
            'excluirPedidoLabel' . $numero_pedido,
            'Excluir Pedido Nº ' . $numero_pedido,
            'Tem certeza que deseja excluir o pedido <strong>Nº ' . $numSeguro . '</strong> do cliente <strong>' . $nomeSeguro . '</strong>?',
            ['id_pedido' => $id_pedido, 'origem' => $origem],
            'excluir_pedido'
        );
    }

    //metodo de excluir pedido
    public function excluir_Pedido($id_pedido, $origem)
    {
        // instancia a classe
        $objPedido = new Pedido();

        // Invocar o método da classe Pedido para excluir o pedido
        if ($objPedido->excluirPedido($id_pedido) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view
            if ($origem === 'pedido') {
                include_once 'View/pedido.php';
            } else {
                include_once 'View/principal.php';
            }
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Pedido excluído com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view
            if ($origem === 'pedido') {
                include_once 'View/pedido.php';
            } else {
                include_once 'View/principal.php';
            }
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao excluir Pedido");
        }
    }

    // metodo para alterar o pedido
    public function alterar_Pedido(
        $id_pedido,
        $id_cliente,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens,
        $origem
    ) {
        // instancia a classe
        $objPedido = new Pedido();
        // Invocar o método da classe Pedido para cadastrar o pedido
        if ($objPedido->alterarPedido(
            $id_pedido,
            $id_cliente,
            $valor_total,
            $id_forma_pagamento,
            $valor_frete,
            $itens
        ) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            if ($origem === 'pedido') {
                // Incluir a view do pedido
                include_once 'View/pedido.php';
            } else {
                // Incluir a view do pedido
                include_once 'View/principal.php';
            }
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Pedido alterado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            if ($origem === 'pedido') {
                // Incluir a view do pedido
                include_once 'View/pedido.php';
            } else {
                // Incluir a view do pedido
                include_once 'View/principal.php';
            }
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao alterar Pedido");
        }
    }
    // modal de aprovar o pedido
    public function modalAprovarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia)
    {
        $numSeguro = htmlspecialchars((string)$numero_pedido, ENT_QUOTES, 'UTF-8');
        print '<div class="modal fade sgha-modal" id="aprovar_pedido' . $numSeguro . '" tabindex="-1" aria-labelledby="aprovarPedidoLabel' . $numSeguro . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-dialog-centered">';
        print '<div class="modal-content">';
        // Cabeçalho
        print '<div class="modal-header sgha-modal-header--warning">';
        print '<h5 class="modal-title" id="aprovarPedidoLabel' . $numSeguro . '">';
        print '<i class="bi bi-exclamation-triangle-fill"></i> Confirmação de Aprovação';
        print '</h5>';
        print '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';
        // Corpo
        print '<div class="modal-body">';
        print '<div class="sgha-confirm-box">';
        print '<div class="sgha-confirm-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-check2-circle"></i></div>';
        print '<p class="mb-3">';
        print '<strong>Você está prestes a aprovar o pedido <span class="text-danger">Nº ' . $numSeguro . '</span></strong><br>';
        print 'do cliente <strong>' . htmlspecialchars($nome_fantasia) . '</strong>.';
        print '</p>';
        print '<div class="alert alert-warning text-center mb-0 border-0" role="alert">';
        print '<i class="bi bi-info-circle-fill me-2"></i> Após a aprovação, os <strong>itens ou cliente não poderão mais ser alterados</strong>.';
        print '</div>';
        print '</div>';
        print '</div>';
        // Rodapé com formulário
        print '<form action="index.php" method="post">';
        print '<div class="modal-footer d-flex justify-content-between">';
        print '<input type="hidden" name="id_pedido" value="' . $id_pedido . '">';
        print '<input type="hidden" name="origem" value="' . $origem . '">';
        print '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle me-1"></i>Cancelar';
        print '</button>';
        print '<button type="submit" name="aprovar_pedido" class="btn btn-success">';
        print '<i class="bi bi-check-circle me-1"></i>Aprovar Pedido';
        print '</button>';
        print '</div>';
        print '</form>';
        print '</div>'; // modal-content
        print '</div>'; // modal-dialog
        print '</div>'; // modal
    }
    // metodo de aprovar o pedido
    public function aprovar_Pedido($id_pedido, $origem)
    {
        $objPedido = new Pedido();
        $resultado = $objPedido->aprovarPedido($id_pedido);

        if (session_status() === PHP_SESSION_NONE) { session_start(); }
        // Carregar o menu
        $menu = $this->menu();

        if ($origem === 'pedido') {
            include_once 'View/pedido.php';
        } else {
            include_once 'View/principal.php';
        }

        // Exibir mensagem de acordo com resultado
        if ($resultado['success']) {
            $this->mostrarMensagemSucesso($resultado['message']);
        } else {
            $this->mostrarMensagemErro("Erro ao aprovar pedido: " . $resultado['message']);
        }
    }
    // modal de cancelar o pedido
    public function modalCancelarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia)
    {
        $numSeguro = htmlspecialchars((string)$numero_pedido, ENT_QUOTES, 'UTF-8');
        print '<div class="modal fade sgha-modal" id="cancelar_pedido' . $numSeguro . '" tabindex="-1" aria-labelledby="cancelarPedidoLabel' . $numSeguro . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-dialog-centered">';
        print '<div class="modal-content">';
        // Cabeçalho
        print '<div class="modal-header sgha-modal-header--danger">';
        print '<h5 class="modal-title" id="cancelarPedidoLabel' . $numSeguro . '">';
        print '<i class="bi bi-x-octagon-fill"></i> Confirmação de Cancelamento';
        print '</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';
        // Corpo
        print '<div class="modal-body">';
        print '<div class="sgha-confirm-box">';
        print '<div class="sgha-confirm-icon bg-danger bg-opacity-10 text-danger"><i class="bi bi-x-octagon-fill"></i></div>';
        print '<p class="mb-3">';
        print '<strong>Você está prestes a <span class="text-danger">cancelar</span> o pedido Nº <span class="text-danger">' . $numSeguro . '</span></strong><br>';
        print 'do cliente <strong>' . htmlspecialchars($nome_fantasia) . '</strong>.';
        print '</p>';
        print '<div class="alert alert-danger text-center mb-0 border-0" role="alert">';
        print '<i class="bi bi-info-circle-fill me-2"></i> Esta ação é <strong>irreversível</strong> e afetará o controle de estoque e relatórios.';
        print '</div>';
        print '</div>';
        print '</div>';

        // Rodapé com formulário
        print '<form action="index.php" method="post">';
        print '<div class="modal-footer d-flex justify-content-between">';
        print '<input type="hidden" name="id_pedido" value="' . $id_pedido . '">';
        print '<input type="hidden" name="origem" value="' . $origem . '">';
        print '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle me-1"></i>Fechar';
        print '</button>';
        print '<input type="hidden" name="status_pedido" value="Cancelado">';
        print '<button type="submit" name="cancelar_pedido" class="btn btn-danger">';
        print '<i class="bi bi-x-octagon me-1"></i>Cancelar Pedido';
        print '</button>';
        print '</div>';
        print '</form>';
        print '</div>'; // modal-content
        print '</div>'; // modal-dialog
        print '</div>'; // modal
    }
    // metodo de cancelar pedido
    public function cancelar_Pedido($id_pedido, $status_pedido, $origem)
    {
        // instancia a classe
        $objPedido = new Pedido();
        // Invocar o método da classe Pedido para cancelar o pedido
        if ($objPedido->cancelarPedido($id_pedido, $status_pedido) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view
            if ($origem === 'pedido') {
                include_once 'View/pedido.php';
            } else {
                include_once 'View/principal.php';
            }
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Pedido cancelado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view
            if ($origem === 'pedido') {
                include_once 'View/pedido.php';
            } else {
                include_once 'View/principal.php';
            }
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao cancelar Pedido");
        }
    }
    // modal finalizar pedido
    public function modalFinalizarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia)
    {
        $numSeguro = htmlspecialchars((string)$numero_pedido, ENT_QUOTES, 'UTF-8');
        print '<div class="modal fade sgha-modal" id="finalizar_pedido' . $numSeguro . '" tabindex="-1" aria-labelledby="finalizarPedidoLabel' . $numSeguro . '" aria-hidden="true">';
        print '<div class="modal-dialog modal-dialog-centered">';
        print '<div class="modal-content">';

        // Cabeçalho
        print '<div class="modal-header sgha-modal-header--success">';
        print '<h5 class="modal-title" id="finalizarPedidoLabel' . $numSeguro . '">';
        print '<i class="bi bi-check-circle-fill"></i> Confirmação de Finalização';
        print '</h5>';
        print '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>';
        print '</div>';

        // Corpo
        print '<div class="modal-body">';
        print '<div class="sgha-confirm-box">';
        print '<div class="sgha-confirm-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle-fill"></i></div>';
        print '<p class="mb-3">';
        print '<strong>Você está prestes a finalizar o pedido <span class="text-success">Nº ' . $numSeguro . '</span></strong><br>';
        print 'do cliente <strong>' . htmlspecialchars($nome_fantasia) . '</strong>.';
        print '</p>';
        print '<div class="alert alert-success text-center mb-0 border-0" role="alert">';
        print '<i class="bi bi-info-circle-fill me-2"></i> Após a finalização, não será possível fazer alterações ou cancelar esse pedido.';
        print '</div>';
        print '</div>';
        print '</div>';

        // Rodapé com formulário
        print '<form action="index.php" method="post">';
        print '<div class="modal-footer d-flex justify-content-between">';
        print '<input type="hidden" name="id_pedido" value="' . $id_pedido . '">';
        print '<input type="hidden" name="origem" value="' . $origem . '">';
        print '<input type="hidden" name="status_pedido" value="Finalizado">';
        print '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">';
        print '<i class="bi bi-x-circle me-1"></i>Cancelar';
        print '</button>';
        print '<button type="submit" name="finalizar_pedido" class="btn btn-success">';
        print '<i class="bi bi-check-circle me-1"></i>Finalizar Pedido';
        print '</button>';
        print '</div>';
        print '</form>';
        print '</div>'; // modal-content
        print '</div>'; // modal-dialog
        print '</div>'; // modal
    }
    // metodo de aprovar o pedido
    public function finalizar_Pedido($id_pedido, $status_pedido, $origem)
    {
        // instancia a classe
        $objPedido = new Pedido();
        // Invocar o método da classe Pedido para aprovar o pedido
        if ($objPedido->finalizarPedido($id_pedido, $status_pedido) == true) {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Incluir a view
            if ($origem === 'pedido') {
                // Carregar o menu
                $menu = $this->menu();
                include_once 'View/pedido.php';
            } else {
                // Carregar o menu
                $menu = $this->menu();
                include_once 'View/principal.php';
            }
            // Exibir mensagem de sucesso
            $this->mostrarMensagemSucesso("Pedido finalizado com sucesso");
        } else {
            if (session_status() === PHP_SESSION_NONE) { session_start(); }
            // Carregar o menu
            $menu = $this->menu();
            // Incluir a view
            if ($origem === 'pedido') {
                include_once 'View/pedido.php';
            } else {
                include_once 'View/principal.php';
            }
            // Exibir mensagem de erro
            $this->mostrarMensagemErro("Erro ao finalizar Pedido");
        }
    }



    // Relatorios de pedidos

    // faturamento do mes por ano inserido
    public function faturamento_Mensal($ano_faturamento, $mes_faturamento)
    {
        $objPedido = new Pedido();
        $meses_faturamento = $objPedido->faturamentoMensal($ano_faturamento, $mes_faturamento);
        if (!empty($meses_faturamento)) {
            $mes_filtro = $mes_faturamento;
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum faturamento encontrado nesse periodo!");
        }
    }
    //  tabela de mes faturamento
    public function tabelaFaturamentoMensal($meses_faturamento, $mes_filtro)
    {
        if (!is_array($meses_faturamento)) return;

        $meses = [
            1 => 'Janeiro',
            2 => 'Fevereiro',
            3 => 'Março',
            4 => 'Abril',
            5 => 'Maio',
            6 => 'Junho',
            7 => 'Julho',
            8 => 'Agosto',
            9 => 'Setembro',
            10 => 'Outubro',
            11 => 'Novembro',
            12 => 'Dezembro'
        ];

        // Reorganiza os dados vindos do banco com chave pelo número do mês
        $infoPorMes = [];
        foreach ($meses_faturamento as $item) {
            $infoPorMes[(int)$item->mes] = $item;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-hover table-striped align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Mês</th>';
        print '<th scope="col">Faturamento (R$)</th>';
        print '<th scope="col">Total de Pedidos</th>';
        print '<th scope="col">Pedidos Cancelados</th>';
        print '<th scope="col">Pedidos em Aberto</th>';
        print '<th scope="col">Variação (%) </th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        $faturamentoAnterior = null;

        // Define os meses a exibir: todos se não houver filtro, ou apenas o mês filtrado
        $mesesParaMostrar = empty($mes_filtro) ? range(1, 12) : [(int)$mes_filtro];

        foreach ($mesesParaMostrar as $numero) {
            $nome = $meses[$numero] ?? 'Mês Desconhecido';

            if (isset($infoPorMes[$numero])) {
                $f = $infoPorMes[$numero];
                $faturamento = number_format($f->faturamento ?? 0, 2, ',', '.');
                $totalPedidos = $f->total_pedidos ?? 0;
                $cancelados = $f->total_cancelados ?? 0;
                $abertos = $f->total_abertos ?? 0;

                // Cálculo de crescimento
                if ($faturamentoAnterior !== null && $faturamentoAnterior > 0) {
                    $crescimento = (($f->faturamento - $faturamentoAnterior) / $faturamentoAnterior) * 100;
                    $crescimentoTexto = number_format($crescimento, 1, ',', '.') . '%';
                    $crescimentoColor = $crescimento >= 0 ? 'text-success' : 'text-danger';
                    $crescimentoHTML = "<span class='$crescimentoColor'>$crescimentoTexto</span>";
                } else {
                    $crescimentoHTML = '-';
                }

                $faturamentoAnterior = $f->faturamento;
            } else {
                $faturamento = $totalPedidos = $cancelados = $abertos = $crescimentoHTML = '-';
            }

            print "<tr>";
            print "<td>$nome</td>";
            print "<td>R$ $faturamento</td>";
            print "<td>$totalPedidos</td>";
            print "<td>$cancelados</td>";
            print "<td>$abertos</td>";
            print "<td>$crescimentoHTML</td>";
            print "</tr>";
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
    }
    // metodo de produtos mais vendidos
    public function produtos_MaisVendidos($limite)
    {
        $objPedido = new Pedido();
        $produtosMaisVendidos = $objPedido->produtosMaisVendidos($limite);
        if (!empty($produtosMaisVendidos)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum produto vendido encontrado!");
        }
    }
    // tabela de produtos mais vendidos
    public function tabelaProdutosMaisVendidos($produtosMaisVendidos)
    {
        if (empty($produtosMaisVendidos)) return;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Posição</th>';
        print '<th>Produto</th>';
        print '<th>Total Vendido (m)</th>';
        print '<th>Valor Médio Venda (R$)</th>';
        print '<th>Faturamento (R$)</th>';
        print '<th>Lucro Líquido (R$)</th>';
        print '<th>Margem (%)</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        $contador = 1;
        foreach ($produtosMaisVendidos as $item) {
            print '<tr>';
            print '<td>' . $contador++ . '</td>';
            print '<td>' . htmlspecialchars($item->nome_produto) . '</td>';
            print '<td>' . number_format((float)$item->total_vendido, 2, ',', '.') . '</td>';
            print '<td>' . number_format((float)$item->valor_medio_venda, 2, ',', '.') . '</td>';
            print '<td>' . number_format((float)$item->faturamento_total, 2, ',', '.') . '</td>';
            print '<td>' . number_format((float)$item->lucro_liquido, 2, ',', '.') . '</td>';
            print '<td>' . number_format((float)$item->margem_lucro, 2, ',', '.') . '%</td>';
            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
    }
    // metodo de quantidade de pedidos por mes
    public function pedidos_Mes($ano_referencia, $mes_referencia)
    {
        $objPedido = new Pedido();
        $dadosPedidos = $objPedido->pedidosPorMes($ano_referencia, $mes_referencia);
        if (!empty($dadosPedidos)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Erro: No ano base digitado não foi encontrado nenhum pedido!");
        }
    }
    //tabela de quantidade de pedidos por mes
    public function tabelaPedidosPorMes($dadosPedidos, $mes_referencia = null)
    {
        if (!is_array($dadosPedidos)) return;

        $meses = [
            1 => 'Janeiro',
            2 => 'Fevereiro',
            3 => 'Março',
            4 => 'Abril',
            5 => 'Maio',
            6 => 'Junho',
            7 => 'Julho',
            8 => 'Agosto',
            9 => 'Setembro',
            10 => 'Outubro',
            11 => 'Novembro',
            12 => 'Dezembro'
        ];

        $pedidosPorMes = [];
        foreach ($dadosPedidos as $item) {
            $pedidosPorMes[(int)$item->mes] = $item;
        }

        $totalPedidos = 0;
        $totalFaturamento = 0;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Mês</th>';
        print '<th>Total de Pedidos</th>';
        print '<th>Finalizados</th>';
        print '<th>Cancelados</th>';
        print '<th>Em Aberto</th>';
        print '<th>Faturamento (R$)</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        $mesesParaMostrar = empty($mes_referencia) ? range(1, 12) : [(int)$mes_referencia];

        foreach ($mesesParaMostrar as $numero) {
            $nome = $meses[$numero] ?? 'Desconhecido';

            if (isset($pedidosPorMes[$numero])) {
                $dados = $pedidosPorMes[$numero];
                $total = $dados->total_pedidos ?? 0;
                $finalizados = $dados->pedidos_finalizados ?? 0;
                $cancelados = $dados->pedidos_cancelados ?? 0;
                $abertos = $dados->pedidos_abertos ?? 0;
                $faturamento = number_format($dados->faturamento ?? 0, 2, ',', '.');

                $totalPedidos += $total;
                $totalFaturamento += $dados->faturamento ?? 0;
            } else {
                $total = $finalizados = $cancelados = $abertos = '-';
                $faturamento = '-';
            }

            print '<tr>';
            print "<td>$nome</td>";
            print "<td>$total</td>";
            print "<td>$finalizados</td>";
            print "<td>$cancelados</td>";
            print "<td>$abertos</td>";
            print "<td>R$ $faturamento</td>";
            print '</tr>';
        }

        // Linha de total
        print '<tr class="fw-bold table-secondary">';
        print '<td>Total</td>';
        print "<td>$totalPedidos</td>";
        print '<td colspan="3"></td>';
        print '<td>R$ ' . number_format($totalFaturamento, 2, ',', '.') . '</td>';
        print '</tr>';

        print '</tbody>';
        print '</table>';
        print '</div>';
    }
    // metodo de quantidade de pedido por forma de pagamento
    public function qtd_PedidoFormaPagamento()
    {
        $objPedido = new Pedido();
        $qtd_pedidos_forma_pagamento = $objPedido->formasPagamentoMaisUsadas();
        if (!empty($qtd_pedidos_forma_pagamento)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum pedido por forma de pagamento encontrado!");
        }
    }
    // tabela de quantidade de pedidos por forma de pagamento
    public function tabelaFormasPagamentoMaisUsadas($qtd_pedidos_forma_pagamento)
    {
        if (empty($qtd_pedidos_forma_pagamento)) return;
        // Total geral
        $totalGeral = 0;
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th scope="col">Forma de Pagamento</th>';
        print '<th scope="col">Quantidade de Usos</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        foreach ($qtd_pedidos_forma_pagamento as $item) {
            $descricao = htmlspecialchars($item->descricao);
            $quantidade = (int)$item->quantidade;
            $totalGeral += $quantidade;

            print '<tr>';
            print "<td>$descricao</td>";
            print "<td>$quantidade</td>";
            print '</tr>';
        }

        // Linha de total
        print '<tr class="fw-bold table-secondary">';
        print '<td>Total</td>';
        print "<td>$totalGeral</td>";
        print '</tr>';

        print '</tbody>';
        print '</table>';
        print '</div>';
    }
    // metodo de clientes que mais compraram
    public function clientes_MaisCompraram($ano_referencia, $mes_referencia, $limite)
    {
        $objPedido = new Pedido();
        $clientes_mais_compram = $objPedido->clientesQueMaisCompraram($ano_referencia, $mes_referencia, $limite);
        if (!empty($clientes_mais_compram)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum cliente encontrado para o período informado!");
        }
    }
    // tabela de clientes que mais compraram
    public function tabelaClientesMaisCompraram($clientes_mais_compram)
    {
        if (empty($clientes_mais_compram)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-sm align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Cliente</th>';
        print '<th>Total de Pedidos (qtd.)</th>';
        print '<th>Total Comprado (R$)</th>';
        print '</tr>';
        print '</thead><tbody>';

        foreach ($clientes_mais_compram as $clientes) {
            $nome = htmlspecialchars($clientes->nome_fantasia ?? '', ENT_QUOTES, 'UTF-8');
            $totalPedidos = (int)$clientes->total_pedidos;
            $totalComprado = number_format((float)$clientes->total_comprado, 2, ',', '.');
            print '<tr>';
            print "<td>$nome</td>";
            print "<td>$totalPedidos</td>";
            print "<td>R$ $totalComprado</td>";
            print '</tr>';
        }

        print '</tbody></table></div>';
    }
    // metodo de resumo de pedidos por cliente
    public function pedidos_Cliente($id_cliente)
    {
        $objPedido = new Pedido();
        $resumoPedidosCliente = $objPedido->resumoPedidosPorCliente($id_cliente);

        if (!empty($resumoPedidosCliente)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum pedido encontrado para esse cliente!");
        }
    }
    // tabela de resumo de pedidos por cliente
    public function tabelaResumoPedidosPorCliente($resumoPedidosCliente)
    {
        if (empty($resumoPedidosCliente)) return;
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Cliente  </th>';
        print '<th>Último Pedido</th>';
        print '<th>Total de Pedidos (qtd.)</th>';
        print '<th>Pendentes (qtd.)</th>';
        print '<th>Aguardando Pagamento (qtd.)</th>';
        print '<th>Cancelados (qtd.)</th>';
        print '<th>Finalizados (qtd.)</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        $contador = 1;
        foreach ($resumoPedidosCliente as $item) {
            print '<tr>';
            print '<td>' . htmlspecialchars($item->nome_fantasia) . '</td>';
            print '<td>' . date('d/m/Y', strtotime($item->data_ultimo_pedido)) . '</td>';
            print '<td>' . $item->total_pedidos . '</td>';
            print '<td>' . $item->total_pendente . '</td>';
            print '<td>' . $item->total_em_andamento . '</td>';
            print '<td>' . $item->total_cancelado . '</td>';
            print '<td>' . $item->total_finalizado . '</td>';
            print '</tr>';
        }

        print '</tbody>';
        print '</table>';
        print '</div>';
    }
    // metodo de pedidos por status com ou sem intervalo
    public function pedidos_Status($status, $data_inicio, $data_fim)
    {
        $objPedido = new Pedido();
        $pedidosPorStatus = $objPedido->pedidosPorStatus($status, $data_inicio, $data_fim);
        if (!empty($pedidosPorStatus)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum pedido encontrado para o status/período informado!");
        }
    }
    // Tabela de pedidos por status
    public function tabelaPedidosPorStatus($pedidosPorStatus)
    {
        if (empty($pedidosPorStatus)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';

        print '<th>Status do Pedido</th>';
        print '<th>Total de Pedidos</th>';
        print '<th>Valor Total (R$)</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        $totalGeralPedidos = 0;
        $valorGeral = 0;
        foreach ($pedidosPorStatus as $item) {
            print '<tr>';
            print '<td>' . htmlspecialchars($item->status_pedido ?? '', ENT_QUOTES, 'UTF-8') . '</td>';
            print '<td>' . (int)$item->total_pedidos . '</td>';
            print '<td>R$ ' . number_format((float)$item->valor_total, 2, ',', '.') . '</td>';
            print '</tr>';
            $totalGeralPedidos += (int)$item->total_pedidos;
            $valorGeral += (float)$item->valor_total;
        }
        print '</tbody>';
        print '<tfoot class="table-light fw-bold">';
        print '<tr>';
        print '<td colspan="1">Total Geral</td>';
        print '<td>' . $totalGeralPedidos . '</td>';
        print '<td>R$ ' . number_format($valorGeral, 2, ',', '.') . '</td>';
        print '</tr>';
        print '</tfoot>';
        print '</table>';
        print '</div>';
    }
    // metodo de pedidos com maior valor
    public function pedidos_MaiorValor($limite)
    {
        $objPedido = new Pedido();
        $pedidosMaiorValor = $objPedido->pedidosMaiorValor($limite);
        if (!empty($pedidosMaiorValor)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum pedido encontrado!");
        }
    }
    // tabela de pedidos com maior valor
    public function tabelaPedidosMaiorValor($pedidosMaiorValor)
    {
        if (empty($pedidosMaiorValor)) {
            return;
        }
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print "<tr>
            <th>Posição</th>
            <th>Número do Pedido</th>
            <th>Cliente</th>
            <th>Data do Pedido</th>
            <th>Valor Total (R$)</th>
        </tr>";
        print "</thead>";
        print "<tbody>";
        $contador = 1;
        foreach ($pedidosMaiorValor as $pedido) {
            print "<tr>";
            print "<td>" . ($contador++) . "</td>";
            print "<td>" . htmlspecialchars($pedido->numero_pedido) . "</td>";
            print "<td>" . htmlspecialchars($pedido->nome_fantasia) . "</td>";
            print "<td>" . date("d/m/Y", strtotime($pedido->data_pedido)) . "</td>";
            print "<td>R$ " . number_format($pedido->valor_total, 2, ',', '.') . "</td>";
            print "</tr>";
        }
        print "</tbody>";
        print "</table>";
        print "</div>";
    }
    // metodo de produtos que nunca foram vendidos
    public function produtos_NuncaVendidos()
    {
        $objPedido = new Pedido();
        $produtosNaoVendidos = $objPedido->produtosNuncaVendidos();
        if (!empty($produtosNaoVendidos)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum produto sem vendas encontrado!");
        }
    }
    // tabela de produtos que nunca foram vendidos
    public function tabelaProdutosNaoVendidos($produtosNaoVendidos)
    {
        if (empty($produtosNaoVendidos)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print "<tr>
            <th>Produto</th>
            <th> Data de Compra</th>
            <th>Valor de Venda</th>
            <th>Quantidade em Estoque</th>
            </tr>";
        print "</thead>";
        print "<tbody>";
        foreach ($produtosNaoVendidos as $produto) {
            print "<tr>";
            print "<td>" . htmlspecialchars($produto->nome_produto) . "</td>";
            print "<td>" . date("d/m/Y", strtotime($produto->data_compra)) . "</td>";
            print "<td>R$ " . number_format($produto->valor_venda, 2, ',', '.') . "</td>";
            print "<td>" . (int) $produto->quantidade . "</td>";
            print "</tr>";
        }
        print "</tbody>";
        print "</table>";
        print "</div>";
    }
    // método de pedidos recentes
    public function pedidos_Recentes($dias)
    {
        $objPedido = new Pedido();
        $pedidosRecentes = $objPedido->pedidosRecentes($dias);
        if (!empty($pedidosRecentes)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum pedido recente encontrado!");
        }
    }
    // tabela de pedidos recentes
    public function tabelaPedidosRecentes($pedidosRecentes)
    {
        if (empty($pedidosRecentes)) {
            return;
        }
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print "<tr>
                <th>Número do Pedido</th>
                <th>Data do Pedido</th>
                <th>Cliente</th>
                <th>Forma de Pagamento</th>
                <th>Valor Total</th>
                </tr>";
        print "</thead>";
        print "<tbody>";
        foreach ($pedidosRecentes as $pedido) {
            print "<tr>";
            print "<td>" . htmlspecialchars($pedido->numero_pedido) . "</td>";
            print "<td>" . date('d/m/Y', strtotime($pedido->data_pedido)) . "</td>";
            print "<td>" . htmlspecialchars($pedido->cliente) . "</td>";
            print "<td>" . htmlspecialchars($pedido->forma_pagamento) . "</td>";
            print "<td>R$ " . number_format($pedido->valor_total, 2, ',', '.') . "</td>";
            print "</tr>";
        }
        print "</tbody>";
        print "</table>";
        print "</div>";
    }
    // metodo de Variação de Vendas por Produto
    public function variacaoVenda_Produto($id_produto, $ano_faturamento)
    {
        $objPedido = new Pedido();
        $variacao_vendas = $objPedido->variacaoVendasPorProduto($id_produto, $ano_faturamento);
        if (!empty($variacao_vendas)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Erro ao buscar variação de vendas por produto");
        }
    }
    // Tabela de variação de vendas por produto
    public function tabelaVariacaoVendasProduto($variacao_vendas)
    {
        if (empty($variacao_vendas)) {
            return;
        }
        // Nomes dos meses
        $meses = [
            1 => 'Janeiro',
            2 => 'Fevereiro',
            3 => 'Março',
            4 => 'Abril',
            5 => 'Maio',
            6 => 'Junho',
            7 => 'Julho',
            8 => 'Agosto',
            9 => 'Setembro',
            10 => 'Outubro',
            11 => 'Novembro',
            12 => 'Dezembro'
        ];

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-sm align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Mês</th>';
        print '<th>Total Vendido (qtd.)</th>';
        print '<th>Total Faturado (R$)</th>';
        print '</tr>';
        print '</thead><tbody>';

        foreach ($variacao_vendas as $dados) {
            $mesNome = $meses[$dados['mes']];
            $totalQtd = number_format($dados['total_quantidade'], 0, ',', '.');
            $totalFat = number_format($dados['total_vendido'], 2, ',', '.');

            print '<tr>';
            print "<td>{$mesNome}</td>";
            print "<td>{$totalQtd} m</td>";
            print "<td>R$ {$totalFat}</td>";
            print '</tr>';
        }
        print '</tbody></table></div>';
    }
    // metodo de lucro mensal Bruto
    public function lucro_Mensal($ano, $mes)
    {
        $objPedido = new Pedido();
        $dadosLucroMensal = $objPedido->lucroBrutoMensal($ano, $mes);
        if (!empty($dadosLucroMensal)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum dado de lucro encontrado para o período informado");
        }
    }
    // Tabela de Lucro Mensal Bruto
    public function tabelaLucroMensal($dadosLucroMensal)
    {
        if (empty($dadosLucroMensal)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-sm align-middle text-center">';
        print '    <thead class="table-primary">';
        print '        <tr>';
        print '            <th>Mês/Ano</th>';
        print '            <th>Total Vendas (R$)</th>';
        print '            <th>Total Custos (R$)</th>';
        print '            <th>Lucro (R$)</th>';
        print '            <th>Margem (%)</th>';
        print '        </tr>';
        print '    </thead>';
        print '    <tbody>';

        foreach ($dadosLucroMensal as $linha) {
            // Mes/Ano (ano virá do método de cálculo, então precisa ser incluído no SELECT)
            $mesAno = str_pad($linha['mes'], 2, '0', STR_PAD_LEFT) . '/' . $linha['ano'];

            // Formatação de valores
            $totalVendas = number_format($linha['total_vendas'], 2, ',', '.');
            $totalCustos = number_format($linha['total_custo'], 2, ',', '.');
            $lucro       = number_format($linha['lucro_bruto'], 2, ',', '.');

            // Margem percentual - evitar divisão por zero
            $margem = $linha['total_vendas'] > 0
                ? number_format(($linha['lucro_bruto'] / $linha['total_vendas']) * 100, 2, ',', '.')
                : '0,00';

            print '        <tr>';
            print "            <td>{$mesAno}</td>";
            print "            <td>{$totalVendas}</td>";
            print "            <td>{$totalCustos}</td>";
            print "            <td>{$lucro}</td>";
            print "            <td>{$margem}%</td>";
            print '        </tr>';
        }

        print '    </tbody>';
        print '</table>';
        print '</div>';
    }

    // Relatorios de Produtos

    //  metodo de produtos com baixo estoque
    public function produtosBaixo_estoque($limite)
    {
        $objProduto = new Produto();
        $estoqueBaixoProduto = $objProduto->produtosComBaixoEstoque($limite);
        if (!empty($estoqueBaixoProduto)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum produto com baixo estoque encontrado!");
        }
    }
    // tabela de pedidos com baixo estoque
    public function tabelaProdutosBaixoEstoque($estoqueBaixoProduto)
    {
        if (empty($estoqueBaixoProduto)) {
            print '<div class="alert alert-info mt-4">Nenhum produto com baixo estoque encontrado.</div>';
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-sm">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Produto</th>';
        print '<th>Quantidade</th>';
        print '<th>Quantidade Mínima</th>';
        print '<th>Falta</th>';
        print '</tr>';
        print '</thead><tbody>';

        foreach ($estoqueBaixoProduto as $p) {
            print '<tr>';
            print "<td>" . htmlspecialchars($p->nome_produto) . "</td>";
            print "<td>" . $p->quantidade . "</td>";
            print "<td>" . $p->quantidade_minima . "</td>";
            print "<td>" . $p->falta . "</td>";
            print '</tr>';
        }

        print '</tbody></table></div>';
    }
    // metodo de Custo Total por Produto
    public function custoTotal_PorProduto($id_produto)
    {
        $objProduto = new Produto();
        $custoTotal_Produto = $objProduto->custoTotalPorProduto($id_produto);
        if (!empty($custoTotal_Produto)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum dado de custo encontrado para o produto informado!");
        }
    }
    public function tabelaCustoTotalPorProduto($custoTotal_Produto)
    {
        if (empty($custoTotal_Produto)) return;

        $totalInvestido = 0;
        $totalVendas = 0;
        $totalLucroBruto = 0;

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-hover align-middle text-center table-lg">';

        // 1. TÍTULOS MELHORADOS E REORDENADOS
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Produto</th>';
        print '<th>Largura</th>';
        print '<th>Cor</th>';
        print '<th>Qtd. Vendida</th>';
        print '<th>Custo Médio</th>';
        print '<th>Receita Total (Vendas)</th>'; // Novo Título e Ordem
        print '<th>Custo Total (Investido)</th>'; // Novo Título e Ordem
        print '<th>Lucro Bruto</th>';
        print '<th>Margem (%)</th>';           // Novo Título
        print '</tr>';
        print '</thead><tbody>';

        foreach ($custoTotal_Produto as $p) {
            $investido = $p->total_investido ?? 0;
            $vendas = $p->valor_total_pedidos ?? 0;
            $lucroBruto = $p->lucro_bruto ?? 0;

            // Cálculo da margem
            $margemPerc = ($vendas > 0) ? ($lucroBruto / $vendas) * 100 : 0;

            // 3. LÓGICA DE DESTAQUE VISUAL (CORES)
            $margemClasse = ''; // Classe CSS padrão
            if ($margemPerc >= 30) {
                // Margem boa (ex: 30% ou mais)
                $margemClasse = 'text-success';
            } elseif ($margemPerc < 10 && $margemPerc >= 0) {
                // Margem baixa (ex: abaixo de 10%)
                $margemClasse = 'text-warning';
            } elseif ($margemPerc < 0) {
                // Prejuízo
                $margemClasse = 'text-danger';
            }

            $totalInvestido += $investido;
            $totalVendas += $vendas;
            $totalLucroBruto += $lucroBruto;

            print '<tr>';
            print '<td>' . htmlspecialchars($p->nome_produto) . '</td>';
            print '<td>' . number_format($p->largura, 2, ',', '.') . ' m</td>';
            print '<td>' . htmlspecialchars($p->cor) . '</td>';
            print '<td>' . number_format($p->quantidade_total, 2, ',', '.') . ' m</td>';
            print '<td>R$ ' . number_format($p->custo_unit_medio, 2, ',', '.') . '</td>';

            // 2. COLUNAS REORDENADAS (Receita, Custo, Lucro)
            print '<td>R$ ' . number_format($vendas, 2, ',', '.') . '</td>';
            print '<td>R$ ' . number_format($investido, 2, ',', '.') . '</td>';

            // 3. DESTAQUE VISUAL (Negrito no Lucro e Margem)
            print '<td class="fw-bold">R$ ' . number_format($lucroBruto, 2, ',', '.') . '</td>';
            print '<td class="fw-bold ' . $margemClasse . '">' . number_format($margemPerc, 1, ',', '.') . ' %</td>';

            print '</tr>';
        }

        // --- TOTAIS ---
        $percLucroTotal = ($totalVendas > 0) ? ($totalLucroBruto / $totalVendas) * 100 : 0;

        // Lógica de cor para o total
        $totalMargemClasse = '';
        if ($percLucroTotal >= 30) $totalMargemClasse = 'text-success';
        elseif ($percLucroTotal < 10 && $percLucroTotal >= 0) $totalMargemClasse = 'text-warning';
        elseif ($percLucroTotal < 0) $totalMargemClasse = 'text-danger';


        print '<tr class="fw-bold table-secondary">';
        // Ajustar colspan para a nova contagem de colunas
        print '<td colspan="5">Totais Gerais</td>';

        // Exibir totais na nova ordem
        print '<td>R$ ' . number_format($totalVendas, 2, ',', '.') . '</td>';
        print '<td>R$ ' . number_format($totalInvestido, 2, ',', '.') . '</td>';
        print '<td>R$ ' . number_format($totalLucroBruto, 2, ',', '.') . '</td>';
        print '<td class="' . $totalMargemClasse . '">' . number_format($percLucroTotal, 1, ',', '.') . ' %</td>';
        print '</tr>';

        print '</tbody></table></div>';
    }
    // metodo de Produtos por Fornecedor
    public function produto_Fornecedor($id_fornecedor)
    {
        $objProduto = new Produto();
        $produtos = $objProduto->listarProdutosPorFornecedor($id_fornecedor);
        if (!empty($produtos)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum produto encontrado para este fornecedor!");
        }
    }
    public function tabelaProdutosPorFornecedor($produtos)
    {
        if (empty($produtos)) return;
        // Agrupar produtos por razão social do fornecedor
        $agrupado = [];
        foreach ($produtos as $p) {
            $fornecedor = $p->razao_social;
            // Salvar os dados formatados do produto para esse fornecedor
            $agrupado[$fornecedor][] = '• ' . htmlspecialchars($p->nome_produto);
        }
        //Corpo da tabela
        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-sm align-middle">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Fornecedor</th>';
        print '<th>Produtos</th>';
        print '</tr>';
        print '</thead>';
        print '<tbody>';

        foreach ($agrupado as $fornecedor => $produtosFornecedor) {
            print '<tr>';
            // Coluna do Fornecedor
            print '<td><strong>' . htmlspecialchars($fornecedor) . '</strong></td>';
            // Coluna dos Produtos
            print '<td>';
            print '<div class="d-flex flex-column">'; // container vertical
            foreach ($produtosFornecedor as $produto) {
                print '<div class="border rounded px-2 py-1 mb-2 bg-light text-dark">'
                    . $produto .
                    '</div>';
            }
            print '</div>';
            print '</td>';
            print '</tr>';
        }

        print '</tbody>
            </table>
            </div>';
    }
    // metodo de Produtos com Baixa Margem
    public function produto_Margem($limitePercentual, $id_produto)
    {
        $objProduto = new Produto();
        $produtosMargem = $objProduto->produtosMargem($limitePercentual, $id_produto);
        if (!empty($produtosMargem)) {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
        } else {
            $menu = $this->menu();
            include_once 'View/relatorios.php';
            $this->mostrarMensagemErro("Nenhum produto encontrado com a margem informada!");
        }
    }
    // tabela de produtos com baixa margem
    public function tabelaProdutosMargem($produtosMargem)
    {
        if (empty($produtosMargem)) {
            return;
        }

        print '<div class="table-responsive mt-4">';
        print '<table class="table table-bordered table-striped table-sm align-middle text-center">';
        print '<thead class="table-primary">';
        print '<tr>';
        print '<th>Produto</th>';
        print '<th>Custo de compra(R$)</th>';
        print '<th>Valor de venda (R$)</th>';
        print '<th>Margem (%)</th>';
        print '</tr>';
        print '</thead><tbody>';

        foreach ($produtosMargem as $p) {
            $nome = isset($p['nome_produto']) ? htmlspecialchars($p['nome_produto']) : '';
            $custo = isset($p['custo_compra']) ? number_format($p['custo_compra'], 2, ',', '.') : '0,00';
            $venda = isset($p['valor_venda']) ? number_format($p['valor_venda'], 2, ',', '.') : '0,00';
            $margem = isset($p['margem_percentual']) ? number_format($p['margem_percentual'], 2, ',', '.') . '%' : '0,00%';

            print '<tr>';
            print "<td>$nome</td>";
            print "<td>$custo</td>";
            print "<td>$venda</td>";
            print "<td>$margem</td>";
            print '</tr>';
        }
        print '</tbody></table></div>';
    }


    // NOTIFICAÇOES

    // Método para buscar produtos abaixo do estoque mínimo (Notificaçoes)
    public function buscarProdutosAbaixoMinimo()
    {
        $objProduto = new Produto();
        $produtos = $objProduto->produtosAbaixoDoMinimo();
        if (!is_array($produtos)) {
            $produtos = [];
        }
        // Cabeçalho da seção
        print "
        <li class='dropdown-item text-center fw-bold text-warning bg-light'>
            <i class='fas fa-exclamation-triangle me-1'></i> Produtos com estoque baixo
        </li>
        <li><hr class='dropdown-divider'></li>
        ";
        // Loop dos produtos
        foreach ($produtos as $produto) {
            $id_produto     = $produto['id_produto'];
            $nome_produto   = htmlspecialchars($produto['nome_produto']);
            $estoque_atual  = (float) $produto['quantidade'];
            $estoque_minimo = (float) $produto['quantidade_minima'];

            print "
            <li class='produto-item dropdown-item d-flex justify-content-between align-items-center'
                data-nome='{$nome_produto}'
                data-estoque-atual='{$estoque_atual}'
                data-estoque-minimo='{$estoque_minimo}'>
                <div>
                    <i class='fas fa-box text-secondary me-2'></i> {$nome_produto}
                </div>
                <span class='badge bg-danger'>{$estoque_atual}</span>
                <small class='text-muted ms-1'>(mín.: {$estoque_minimo})</small>
            </li>
        ";
        }
    }
    // notificaoes de pedidos - Aguardando Pagamento e Pendendente
    public function buscarPedidosPendentesOuAguardando()
    {
        $objPedido = new Pedido();
        $resultado = $objPedido->pedidosPendentesOuAguardando();

        $listaPedidos = (is_array($resultado) && !empty($resultado['lista'])) ? $resultado['lista'] : [];
        // Cabeçalho
        print "
        <li class='dropdown-item text-center fw-bold text-warning bg-light'>
            <i class='fas fa-exclamation-triangle me-1'></i> Pedidos em Espera
        </li>
        <li><hr class='dropdown-divider'></li>
        ";

        // Agrupar pedidos por status
        $agrupados = [];
        foreach ($listaPedidos as $pedido) {
            $status = $pedido['status_pedido'];
            $agrupados[$status][] = $pedido;
        }

        // Mostrar apenas status com registros
        foreach ($agrupados as $status => $pedidos) {
            // Subtítulo de status
            print "
            <li class='dropdown-item text-primary fw-bold bg-light'>
                <i class='fas fa-tags me-1'></i> {$status}
            </li>
        ";

            foreach ($pedidos as $pedido) {
                $numero_pedido  = htmlspecialchars($pedido['numero_pedido']);
                $nome_cliente   = htmlspecialchars($pedido['nome_cliente']);

                print "
                <li class='pedido-item dropdown-item d-flex justify-content-between align-items-center'
                    data-numero-pedido='{$numero_pedido}'
                    data-nome-cliente='{$nome_cliente}'
                    data-status='{$status}'>
                    <div>
                        <i class='fas fa-file-invoice text-secondary me-2'></i> Pedido #{$numero_pedido} - {$nome_cliente}
                    </div>
                </li>
            ";
            }
            print "<li><hr class='dropdown-divider'></li>";
        }
    }

    /**
     * Endpoint combinado de notificações: retorna estoque baixo e pedidos em espera
     * em uma única requisição HTTP JSON com dados estruturados para exibição
     * adaptativa (resumo + paginação interna no dropdown sem quebrar o layout).
     */
    public function buscarNotificacoesCombinadas()
    {
        $objProduto = new Produto();
        $produtos = $objProduto->produtosAbaixoDoMinimo();
        if (!is_array($produtos)) {
            $produtos = [];
        }

        $objPedido = new Pedido();
        $resPedidos = $objPedido->pedidosPendentesOuAguardando();
        $listaPedidos = (is_array($resPedidos) && !empty($resPedidos['lista'])) ? $resPedidos['lista'] : [];
        $contagemPedidos = (is_array($resPedidos) && !empty($resPedidos['contagem']))
            ? $resPedidos['contagem']
            : ['Pendente' => 0, 'Aguardando Pagamento' => 0];

        header('Content-Type: application/json; charset=utf-8');
        print json_encode([
            'produtos' => array_map(function ($p) {
                return [
                    'id_produto'        => (int)($p['id_produto'] ?? 0),
                    'nome_produto'      => (string)($p['nome_produto'] ?? ''),
                    'quantidade'        => (float)($p['quantidade'] ?? 0),
                    'quantidade_minima' => (float)($p['quantidade_minima'] ?? 0),
                ];
            }, $produtos),
            'pedidos' => [
                'lista' => array_map(function ($ped) {
                    return [
                        'numero_pedido' => (string)($ped['numero_pedido'] ?? ''),
                        'nome_cliente'  => (string)($ped['nome_cliente'] ?? ''),
                        'status_pedido' => (string)($ped['status_pedido'] ?? ''),
                    ];
                }, $listaPedidos),
                'contagem' => [
                    'Pendente'             => (int)($contagemPedidos['Pendente'] ?? 0),
                    'Aguardando Pagamento' => (int)($contagemPedidos['Aguardando Pagamento'] ?? 0),
                ],
            ],
            'totais' => [
                'produtos' => count($produtos),
                'pedidos'  => count($listaPedidos),
                'geral'    => count($produtos) + count($listaPedidos),
            ],
        ]);
        exit;
    }


    //  AUDITORIA DO SISTEMA

    // =======================================================
    // MÉTODO De Consultas
    // =======================================================

    /**
     * Card 1: Auditorias da semana
     * @param string Auditorias dos ultimos 7 dias
     */

    public function listar_Auditorias()
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarEventosDeAuditoria();
        if ($eventosIndividuais !== false) {
            // Agrupa os eventos individuais em ações lógicas antes de enviar para a view
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao consultar o histórico de auditorias dos ultimos 7 dias!");
        }
    }
    /**
     * Card 2: Auditorias por Usuário.
     * @param int $id_usuario O ID do usuário a ser filtrado.
     */
    public function listar_AuditoriasPorUsuario($id_usuario)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorUsuario($id_usuario);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao consultar o histórico de auditorias para este usuário!");
        }
    }
    /**
     * Card 3: Auditorias por Ação.
     * @param string $acao Ação a ser filtrada ('INSERT', 'UPDATE', 'DELETE').
     */
    public function listar_AuditoriasPorAcao($acao)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorAcao($acao);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao consultar o histórico de auditorias por ação!");
        }
    }
    /**
     * Card 4: Auditorias por Período.
     * @param string $data_inicio Data de início do filtro.
     * @param string $data_fim Data final do filtro.
     */
    public function listar_AuditoriasPorPeriodo($data_inicio, $data_fim)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorPeriodo($data_inicio, $data_fim);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao consultar o histórico de auditorias por período!");
        }
    }
    /**
     * Card 5: Auditorias por Usuário e Ação.
     * @param int $id_usuario ID do usuário.
     * @param string $acao Ação a ser filtrada.
     */
    public function listar_AuditoriasUsuarioAcao($id_usuario, $acao)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorUsuarioAcao($id_usuario, $acao);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao realizar a consulta combinada de usuario e ação!");
        }
    }
    /**
     * Card 6: Auditorias por Tabela e Período.
     * @param string $tabela Nome da tabela.
     * @param string $data_inicio Data de início.
     * @param string $data_fim Data final.
     */
    public function listar_AuditoriasTabelaPeriodo($tabela, $data_inicio, $data_fim)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorTabelaPeriodo($tabela, $data_inicio, $data_fim);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao realizar a consulta combinada!");
        }
    }

    /**
     * Card 7: Auditorias por Usuário e Período.
     * @param int $id_usuario ID do usuário.
     * @param string $data_inicio Data de início.
     * @param string $data_fim Data final.
     */
    public function listar_AuditoriasUsuarioPeriodo($id_usuario, $data_inicio, $data_fim)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorUsuarioPeriodo($id_usuario, $data_inicio, $data_fim);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao realizar a consulta combinada de usuario e periodo!");
        }
    }

    /**
     * Card 8: Auditorias por Usuário, Ação e Período.
     * @param int $id_usuario ID do usuário.
     * @param string $acao Ação a ser filtrada.
     * @param string $data_inicio Data de início.
     * @param string $data_fim Data final.
     */
    public function listar_AuditoriasUsuarioAcaoPeriodo($id_usuario, $acao, $data_inicio, $data_fim)
    {
        $objAuditoria = new Auditoria();
        $eventosIndividuais = $objAuditoria->listarAuditoriasPorUsuarioAcaoPeriodo($id_usuario, $acao, $data_inicio, $data_fim);

        if ($eventosIndividuais !== false) {
            $eventosAgrupados = $this->agruparEventosPorAcaoLogica($eventosIndividuais);
            $dadosParaView = $eventosAgrupados;
            $menu = $this->menu();
            include_once 'View/auditoria.php';
        } else {
            $menu = $this->menu();
            $dadosParaView = [];
            include_once 'View/auditoria.php';
            $this->mostrarMensagemErro("Erro ao realizar a consulta combinada de usuario, ação e periodo!");
        }
    }

    // HELPERS PARA MONTAR A TABELA DINAMICA DE AUDITORIA
    // a montagem e masma para os metodos de consulta de auditoria

    // funcao de mascara para cpf
    private function aplicarMascaraCPF($cpf)
    {
        // Remove caracteres não numéricos
        $cpf = preg_replace('/[^0-9]/', '', $cpf);

        // Garante que o CPF tenha 11 dígitos
        if (strlen($cpf) != 11) {
            return $cpf;
        }

        return preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "$1.$2.$3-$4", $cpf);
    }
    // Modificar o nome da tabela para algo facil
    private function traduzirNomeTabela($nomeTecnico)
    {
        $dicionario = [
            'cliente' => 'Cliente',
            'telefone_cliente' => 'Telefone do Cliente',
            'endereco' => 'Endereço do Cliente',
            'inscricao_estadual' => 'Inscrição Estadual',
            'fornecedor' => 'Fornecedor',
            'telefone_fornecedor' => 'Telefone do Fornecedor',
            'produto' => 'Produto',
            'pedido' => 'Pedido',
            'item_pedido' => 'Item do Pedido',
            'usuario' => 'Usuário',
            'perfil_usuario' => 'Perfil de Usuário',
            'forma_pagamento' => 'Forma de Pagamento',
            'cor' => 'Cor',
            'tipo_produto' => 'Tipo de Produto',
        ];
        return $dicionario[$nomeTecnico] ?? $nomeTecnico;
    }
    //  renomear os campos do banco de dados
    private function traduzirNomeCampo($nomeTecnico)
    {
        $dicionario = [
            'nome_representante' => 'Representante',
            'razao_social' => 'Razão Social',
            'nome_fantasia' => 'Nome Fantasia',
            'cnpj_cliente' => 'CNPJ',
            'cnpj_fornecedor' => 'CNPJ',
            'limite_credito' => 'Limite de Crédito',
            'inscricao_estadual' => 'Inscrição Estadual',
            'tipo' => 'Tipo',
            'numero' => 'Número',
            'cep' => 'CEP',
            'cidade' => 'Cidade',
            'estado' => 'Estado',
            'bairro' => 'Bairro',
            'complemento' => 'Complemento',
            'perfil_usuario' => 'Nome do Perfil',
            'id_perfil' => 'Perfil',
            'nome_usuario' => 'Nome do Usuário',
            'cpf' => 'CPF',
            'telefone' => 'Telefone',
            'nome_produto' => 'Produto',
            'composicao' => 'Composição',
            'largura' => 'Largura',
            'custo_compra' => 'Custo da Compra',
            'valor_venda' => 'Valor de Venda',
            'data_compra' => 'Data da Compra',
            'quantidade' => 'Quantidade',
            'ncm_produto' => 'NCM',
            'quantidade_minima' => 'Qtde. Mínima',
            'img_produto' => 'Imagem',
            'id_cor' => 'Cor do Produto',
            'id_tipo_produto' => 'Tipo de Produto',
            'id_fornecedor' => 'Fornecedor',
            'nome_cor' => 'Cor',
            'nome_tipo' => 'Tipo',
            'numero_pedido' => 'Nº do Pedido',
            'id_cliente' => 'Cliente',
            'id_usuario' => 'Vendedor',
            'data_pedido' => 'Data do Pedido',
            'status_pedido' => 'Status',
            'valor_total' => 'Valor Total',
            'id_forma_pagamento' => 'Forma de Pagamento',
            'valor_frete' => 'Frete',
            'data_finalizacao' => 'Data de Finalização',
            'id_produto' => 'Produto do Item',
            'valor_unitario' => 'Valor Unitário',
            'totalValor_produto' => 'Subtotal do Produto',
            'descricao' => 'Descrição',
            'email' => 'E-mail',
            // Campos especiais das triggers
            'Contexto' => 'Resumo da Ação',
            'item_adicionado' => 'Item Adicionado',
        ];
        return $dicionario[$nomeTecnico] ?? ucfirst(str_replace('_', ' ', $nomeTecnico));
    }
    //  aplicar formatação condicionao para os campos (mascaras e etc...)
    private function formatarValor($campo, $valor)
    {
        if ($valor === null || $valor === '') return '<em>(vazio)</em>';
        switch ($campo) {
            case 'cnpj_cliente':
            case 'cnpj_fornecedor':
                return $this->aplicarMascaraCNPJ($valor);
            case 'cpf':
                return $this->aplicarMascaraCPF($valor);
            case 'telefone':
            case 'numero':
                return $this->aplicarMascaraTelefone($valor);
            case 'cep':
                return $this->aplicarMascaraCEP($valor);
        }
        if (in_array($campo, ['data_compra', 'data_pedido', 'data_finalizacao', 'data_hora']) && !empty($valor)) {
            return date('d/m/Y H:i:s', strtotime($valor));
        }
        if (is_numeric($valor)) {
            $monetarios = ['limite_credito', 'valor_total', 'valor_frete', 'custo_compra', 'valor_venda', 'valor_unitario', 'totalValor_produto'];
            $quantidades = ['quantidade', 'quantidade_minima', 'largura'];
            if (in_array($campo, $monetarios)) return 'R$ ' . number_format(floatval($valor), 2, ',', '.');
            if (in_array($campo, $quantidades)) return number_format(floatval($valor), 2, ',', '.');
            return $valor; // Retorna IDs e outros números puros como estão
        }
        return htmlspecialchars($valor);
    }

    // =======================================================
    // MÉTODO 1: AGRUPADOR DE EVENTOS
    // =======================================================
    private function agruparEventosPorAcaoLogica($eventos)
    {
        if (empty($eventos)) {
            return [];
        }

        $grupos = [];
        $grupoAtual = [];
        $timestampAnterior = 0;
        $usuarioAnterior = null;
        $intervaloMaximo = 2; // Eventos que ocorrem em até 2 segundos do anterior são agrupados

        foreach ($eventos as $evento) {
            $timestampAtual = strtotime($evento['data_hora']);
            $usuarioAtual = $evento['nome_usuario'];

            if (empty($grupoAtual) || ($usuarioAnterior === $usuarioAtual && ($timestampAnterior - $timestampAtual) <= $intervaloMaximo)) {
                $grupoAtual[] = $evento;
            } else {
                $grupos[] = $grupoAtual;
                $grupoAtual = [$evento];
            }

            $timestampAnterior = $timestampAtual;
            $usuarioAnterior = $usuarioAtual;
        }

        if (!empty($grupoAtual)) {
            $grupos[] = $grupoAtual;
        }

        return $grupos;
    }
    // =======================================================
    // MÉTODO 2: IDENTIFICADOR DE EVENTO PRINCIPAL
    // =======================================================
    /**
     * Dentro de um grupo de eventos, identifica qual é o "principal".
     * @param array $grupo O grupo de eventos de uma única ação.
     * @return array O evento principal.
     */
    private function identificarEventoPrincipalDoGrupo($grupo)
    {
        $prioridade = ['pedido', 'cliente', 'fornecedor', 'produto', 'usuario'];

        foreach ($prioridade as $tabela) {
            foreach ($grupo as $evento) {
                if ($evento['tabela'] === $tabela) {
                    return $evento;
                }
            }
        }
        return $grupo[0];
    }
    // =======================================================
    // MÉTODO 3: RENDERIZADOR DA LINHA DO TEMPO
    // =======================================================
    public function renderizarTabelaDeAuditoria($gruposDeEventos)
    {
        if (empty($gruposDeEventos)) {
            return;
        }

        $modals = '';
        $grupoIdCounter = 0;

        // Início da tabela com o cabeçalho ajustado
        $html = <<<HTML
        <div class="table-responsive shadow-sm" style="border-radius: 0.5rem; overflow: hidden;">
            <table class="table table-bordered table-hover table-striped mb-0 align-middle">
                <thead class="table-dark">
                    <tr>
                        <th scope="col" style="width: 12%;">Ação</th>
                        <th scope="col">Registro</th> <th scope="col" style="width: 20%;">Usuário</th>
                        <th scope="col" style="width: 20%;">Data e Hora</th>
                        <th scope="col" style="width: 10%;" class="text-center">Detalhes</th>
                    </tr>
                </thead>
                <tbody>
        HTML;

        $limiteAuditoria = self::LIMITE_PAGINA_CONSULTA;
        $totalGrupos = count($gruposDeEventos);

        foreach ($gruposDeEventos as $indiceGrupo => $grupo) {
            $eventoPrincipal = $this->identificarEventoPrincipalDoGrupo($grupo);
            $infoAcao = $this->obterInfoAcao($eventoPrincipal['acao']);
            $idModal = 'modal_grupo_' . ($grupoIdCounter++);
            $classeLinha = 'tr-' . strtolower($eventoPrincipal['acao']);
            $classeOculta = ($indiceGrupo >= $limiteAuditoria) ? ' d-none sgha-auditoria-extra' : '';

            // ===== LÓGICA PARA REMOVER A REDUNDÂNCIA =====
            $registroPrincipal = htmlspecialchars($eventoPrincipal['nome_registro_principal'] ?? ('ID #' . ($eventoPrincipal['id_registro'] ?? '')), ENT_QUOTES, 'UTF-8');
            $nomeUsuarioSeguro = htmlspecialchars($eventoPrincipal['nome_usuario'] ?? 'Usuário Excluído', ENT_QUOTES, 'UTF-8');
            $area = $this->traduzirNomeTabela($eventoPrincipal['tabela']);

            // Remove o nome da área do título principal, se já estiver lá (Ex: "Pedido: 000001" vira "000001")
            $nomeDoRegistro = str_ireplace($area . ': ', '', $registroPrincipal);

            $html .= <<<HTML
                <tr class="{$classeLinha}{$classeOculta}">
                    <td>
                        <span class="badge {$infoAcao['classe_css']} fs-6">
                            <i class="bi {$infoAcao['icone']} me-1"></i> {$infoAcao['nome']}
                        </span>
                    </td>

                    <td>
                        <div class="fw-bold">{$nomeDoRegistro}</div>
                        <small class="text-muted">{$area}</small>
                    </td>

                    <td>
                        {$nomeUsuarioSeguro}
                    </td>
                    <td>
                        {$this->formatarValor('data_hora',$eventoPrincipal['data_hora'])}
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#{$idModal}">
                            <i class="bi bi-search"></i> Ver
                        </button>
                    </td>
                </tr>
            HTML;

            $modals .= $this->gerarModalDetalhesImersivo($idModal, $grupo);
        }

        $html .= '</tbody></table></div>';
        if ($totalGrupos > $limiteAuditoria) {
            $restantesAud = $totalGrupos - $limiteAuditoria;
            $proximoAud = min($limiteAuditoria, $restantesAud);
            $html .= '<div class="sgha-load-more-bar" data-sgha-auditoria-paginacao="1">'
                . '<div class="sgha-load-more-info">Exibindo <strong class="sgha-load-more-count">' . $limiteAuditoria . '</strong> de <strong>' . $totalGrupos . '</strong> eventos</div>'
                . '<button type="button" class="btn btn-outline-primary btn-sm px-4 sgha-btn-carregar-mais-local" data-lote="' . $limiteAuditoria . '" data-total="' . $totalGrupos . '">'
                . '<i class="bi bi-arrow-down-circle me-1"></i>Carregar mais (+' . $proximoAud . ')</button></div>';
        }
        echo $html . $modals;
    }
    // =======================================================
    // MÉTODO 4: GERADOR DE MODAL
    // =======================================================
    private function gerarModalDetalhesImersivo($idModal, $grupo)
    {
        $eventoPrincipal = $this->identificarEventoPrincipalDoGrupo($grupo);
        $infoAcao = $this->obterInfoAcao($eventoPrincipal['acao']);
        $corpoDoModal = $this->renderizarDetalhesDoGrupo($grupo);
        $registroSeguro = htmlspecialchars($eventoPrincipal['nome_registro_principal'] ?? ('ID #' . ($eventoPrincipal['id_registro'] ?? '')), ENT_QUOTES, 'UTF-8');
        $usuarioSeguro = htmlspecialchars($eventoPrincipal['nome_usuario'] ?? 'Usuário Excluído', ENT_QUOTES, 'UTF-8');

        $modal = <<<HTML
            <div class="modal fade sgha-modal" id="{$idModal}" tabindex="-1" aria-labelledby="{$idModal}_label" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header {$infoAcao['classe_css']} text-white">
                            <h5 class="modal-title" id="{$idModal}_label"><i class="bi {$infoAcao['icone']}"></i> Detalhes da Ação</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>
                        <div class="modal-body p-4">
                            <div class="sgha-detail-card mb-4">
                                <p class="mb-1">
                                    <span class="badge {$infoAcao['classe_css']}">{$infoAcao['nome']}</span>
                                    em <strong>{$registroSeguro}</strong>
                                </p>
                                <p class="small text-muted mb-0">
                                    Realizado por <strong>{$usuarioSeguro}</strong> em {$this->formatarValor('data_hora',$eventoPrincipal['data_hora'])}.
                                </p>
                            </div>
                            {$corpoDoModal}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                        </div>
                    </div>
                </div>
            </div>
        HTML;
        return $modal;
    }
    // =======================================================
    // MÉTODO 5: RENDERIZADOR DOS DETALHES DO GRUPO
    // =======================================================
    private function renderizarDetalhesDoGrupo($grupo)
    {
        // 1. Agrupa os eventos por tabela para consolidar a exibição
        $eventosPorTabela = [];
        foreach ($grupo as $evento) {
            $eventosPorTabela[$evento['tabela']][] = $evento;
        }

        $html = '';
        foreach ($eventosPorTabela as $nomeTabela => $eventos) {
            $html .= '<div class="card mb-3 shadow-sm">';
            $html .= '<div class="card-header"><strong>' . $this->traduzirNomeTabela($nomeTabela) . '</strong></div>';
            $html .= '<div class="card-body">';

            $contador = 0;
            foreach ($eventos as $evento) {
                // Adiciona um separador se houver mais de um evento do mesmo tipo (ex: vários itens de pedido)
                if ($contador > 0) {
                    $html .= '<hr>';
                }

                $detalhes = $evento['detalhes'];
                if (empty($detalhes)) {
                    $html .= '<p class="text-muted fst-italic">Nenhum detalhe técnico foi registrado.</p>';
                } else {
                    $resumo = '';
                    $dados = [];

                    foreach ($detalhes as $detalhe) {
                        if ($detalhe['campo'] === 'Contexto' && !empty($detalhe['descricao'])) {
                            $resumo = '<p class="lead">' . htmlspecialchars($detalhe['descricao']) . '</p>';
                            continue;
                        }
                        $dados[$detalhe['campo']] = [
                            'novo' => $detalhe['valor_novo_legivel'] ?? $detalhe['valor_novo'] ?? '',
                            'antigo' => $detalhe['valor_antigo_legivel'] ?? $detalhe['valor_antigo'] ?? ''
                        ];
                    }

                    $html .= $resumo;

                    if (!empty($dados)) {
                        $html .= '<dl class="row mb-0">';
                        foreach ($dados as $campo => $valores) {
                            $html .= '<dt class="col-sm-4 py-2 text-muted">' . $this->traduzirNomeCampo($campo) . '</dt>';
                            $html .= '<dd class="col-sm-8 py-2">';
                            if ($evento['acao'] === 'Alteração' && $valores['antigo'] !== $valores['novo']) {
                                $html .= '<span class="text-danger"><del>' . $this->formatarValor($campo, $valores['antigo']) . '</del></span> → ';
                                $html .= '<span class="text-success"><strong>' . $this->formatarValor($campo, $valores['novo']) . '</strong></span>';
                            } else {
                                $valor = ($evento['acao'] === 'Cadastro' || $evento['acao'] === 'Alteração') ? $valores['novo'] : $valores['antigo'];
                                $html .= '<strong>' . $this->formatarValor($campo, $valor) . '</strong>';
                            }
                            $html .= '</dd>';
                        }
                        $html .= '</dl>';
                    }
                }
                $contador++;
            }
            $html .= '</div></div>';
        }
        return $html;
    }
    // =======================================================
    // MÉTODO 6: HELPER DE INFORMAÇÕES DA AÇÃO
    // =======================================================
    private function obterInfoAcao($acao)
    {
        $map = [
            'Cadastro'  => ['nome' => 'Cadastro',  'classe_css' => 'bg-success',        'icone' => 'bi-plus-circle-fill'],
            'Alteração' => ['nome' => 'Alteração', 'classe_css' => 'bg-warning text-dark', 'icone' => 'bi-pencil-fill'],
            'Exclusão'  => ['nome' => 'Exclusão',  'classe_css' => 'bg-danger',         'icone' => 'bi-trash-fill'],
        ];
        return $map[$acao] ?? ['nome' => $acao, 'classe_css' => 'bg-secondary', 'icone' => 'bi-question-circle-fill'];
    }

    // Charts do Dashboard: exibe sempre o ano vigente por padrão; anos anteriores são carregados ao selecionar no filtro
    public function dashboardDados()
    {
        $objPedido = new Pedido();

        $anoAtual = (int)date('Y');
        $anosDisponiveis = $objPedido->listarAnosDisponiveisDashboard();
        $anoSelecionado = (!empty($_POST['ano']) && (int)$_POST['ano'] >= 2000 && (int)$_POST['ano'] <= $anoAtual + 1)
            ? (int)$_POST['ano']
            : $anoAtual;

        // 1. KPIs consolidados do ano selecionado
        $kpis = $objPedido->resumoKpisDashboard($anoSelecionado);

        // 2. Pedidos por mês + Faturamento Mensal (agregação anual única)
        $pedidosPorMes = $objPedido->pedidosPorMes($anoSelecionado) ?: [];
        $faturamentoMensal = $pedidosPorMes;

        // 3. Faturamento vs. Lucro Bruto Mensal
        $faturamentoELucro = $objPedido->faturamentoELucroMensal($anoSelecionado);

        // 4. Distribuição por Status dos Pedidos no ano selecionado
        $statusPedidos = $objPedido->distribuicaoStatusPedidos($anoSelecionado);

        // 5. Estoque Atual por Tipo de Produto (posição atual em tempo real)
        $estoquePorTipo = $objPedido->estoquePorTipoProduto(8);

        // 6. Formas de Pagamento Mais Usadas no ano selecionado (Top 6 + Outras)
        $formasBrutas = $objPedido->formasPagamentoMaisUsadas($anoSelecionado) ?: [];
        $formasPagamento = [];
        $somaOutras = 0;
        foreach ($formasBrutas as $idx => $fp) {
            if ($idx < 6) {
                $formasPagamento[] = $fp;
            } else {
                $somaOutras += (int)($fp->quantidade ?? 0);
            }
        }
        if ($somaOutras > 0) {
            $formasPagamento[] = (object)['descricao' => 'Outras', 'quantidade' => $somaOutras];
        }

        // 7. Produtos mais vendidos no ano selecionado (Top 6)
        $produtosMaisVendidos = $objPedido->produtosMaisVendidos(6, $anoSelecionado) ?: [];

        // 8. Evolução Recente de Pedidos (últimos 7 dias no ano vigente, ou últimos 10 dias ativos do ano selecionado)
        $recentesRes = $objPedido->pedidosRecentesDashboard(7, $anoSelecionado);

        // 9. Clientes que mais compraram no ano selecionado (Top 6)
        $clientesQueMaisCompram = $objPedido->clientesQueMaisCompraram($anoSelecionado, null, 6) ?: [];

        $dados = [
            'anoAtual'                  => $anoAtual,
            'anoReferencia'             => $anoSelecionado,
            'anosDisponiveis'           => $anosDisponiveis,
            'kpis'                      => $kpis,
            'faturamentoMensal'         => $faturamentoMensal,
            'faturamentoELucroMensal'   => $faturamentoELucro,
            'statusPedidos'             => $statusPedidos,
            'estoquePorTipo'            => $estoquePorTipo,
            'formasPagamentoMaisUsadas' => $formasPagamento,
            'produtosMaisVendidos'      => $produtosMaisVendidos,
            'pedidosRecentes'           => $recentesRes['dados'],
            'pedidosRecentesHistorico'  => $recentesRes['historico'],
            'clientesQueMaisCompram'    => $clientesQueMaisCompram,
            'pedidosPorMes'             => $pedidosPorMes,
        ];

        header('Content-Type: application/json; charset=utf-8');
        print json_encode($dados);
        exit;
    }
}
