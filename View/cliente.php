<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Clientes</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <!-- Links Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
    <!-- CSS Personalizado -->
    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="assets/css/modal.css">
</head>

<body>
    <?php
    // Renderiza o menu de navegação dentro do body (HTML5 válido)
    if (isset($menu)) {
        print $menu;
    }
    ?>
    <main class="container-xl">
        <div class="sgha-page-hero">
            <h1><i class="bi bi-people-fill me-2 text-primary"></i>Gerenciamento de Clientes</h1>
            <p class="lead">Cadastre novos clientes por CNPJ ou consulte e gerencie registros existentes</p>
        </div>

        <div class="card sgha-action-panel border-0">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-lightning-charge me-2"></i>
                <span>Ações de Clientes</span>
            </div>
            <div class="card-body">
                <div class="row justify-content-center g-3">
                    <div class="col-12 col-sm-6 col-md-4 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consulta_cnpj_cliente">
                            <i class="bi bi-person-plus-fill"></i> Cadastrar Cliente
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consulta_cliente">
                            <i class="bi bi-search"></i> Consultar Cliente
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Verificação de CNPJ do Cliente -->
        <div class="modal fade sgha-modal" id="modal_consulta_cnpj_cliente" tabindex="-1" aria-labelledby="modalCnpjClienteLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <!-- Cabeçalho -->
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalCnpjClienteLabel"><i class="bi bi-building-check"></i> Consultar CNPJ do Cliente</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <!-- Corpo -->
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Informe o CNPJ</legend>
                                <div class="mb-2">
                                    <label for="cnpj_cliente" class="form-label">CNPJ *</label>
                                    <input type="text"
                                        class="form-control cnpj_cliente"
                                        id="cnpj_cliente"
                                        name="cnpj_cliente"
                                        placeholder="00.000.000/0000-00"
                                        required
                                        pattern="\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}"
                                        title="Formato esperado: XX.XXX.XXX/XXXX-XX"
                                        autocomplete="off"
                                        maxlength="18" />
                                    <div class="invalid-feedback">Informe um CNPJ válido.</div>
                                </div>
                            </fieldset>
                            <!-- Rodapé com botões -->
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="verificar_cliente" class="btn btn-success">
                                    <i class="bi bi-check-circle-fill"></i> Verificar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Cliente -->
        <div class="modal fade sgha-modal" id="modal_consulta_cliente" tabindex="-1" aria-labelledby="modalConsultaClienteLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultaClienteLabel"><i class="bi bi-search"></i> Consulta de Clientes</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <div class="row g-3">
                                <!-- Nome Fantasia com busca dinâmica -->
                                <div class="col-md-6">
                                    <label for="nome_fantasia" class="form-label">Nome Fantasia</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="nome_fantasia" name="nome_fantasia"
                                                placeholder="Digite o nome fantasia" autocomplete="off"
                                                data-sgha-autocomplete="cliente_pedido"
                                                data-sgha-target="#resultado_busca_cliente_fantasia"
                                                data-sgha-value-attr="nome" />
                                        </div>
                                        <div id="resultado_busca_cliente_fantasia" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                                <!-- Razão Social com busca dinâmica -->
                                <div class="col-md-6">
                                    <label for="razao_social" class="form-label">Razão Social</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="razao_social" name="razao_social"
                                                placeholder="Digite a razão social" autocomplete="off"
                                                data-sgha-autocomplete="cliente_pedido"
                                                data-sgha-target="#resultado_busca_cliente_razao"
                                                data-sgha-value-attr="razao" />
                                        </div>
                                        <div id="resultado_busca_cliente_razao" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                                <!-- CNPJ Cliente -->
                                <div class="col-md-6">
                                    <label for="cnpj_cliente_consulta" class="form-label">CNPJ</label>
                                    <input type="text" class="form-control cnpj_cliente" id="cnpj_cliente_consulta" name="cnpj_cliente"
                                        placeholder="Digite o CNPJ" autocomplete="off" />
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" id="consultar_cliente" name="consultar_cliente" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php
        // Mantém a última consulta ativa após ações (alterar, excluir, cadastrar) até o usuário fechar a consulta
        if (empty($cliente)) {
            $consultaRestaurada = $this->restaurarConsultaAtiva('cliente');
            if (!empty($consultaRestaurada['cliente'])) {
                $cliente = $consultaRestaurada['cliente'];
            }
        }
        ?>

        <!-- Tabela de Clientes -->
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-xl-11">
                    <!-- tabela de clientes -->
                    <?php
                    if (!empty($cliente)) {
                        $this->tabelaConsultarCliente($cliente);
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
        if (!empty($cliente) && is_array($cliente)) {
            // modal de alteração e exclusão de cliente
            foreach ($cliente as $key => $valor) {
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
                // modal de exclusão de cliente
                $this->modal_ExcluirCliente(
                    $valor->id_cliente,
                    $valor->nome_fantasia
                );
            }
            // modal de detalhes de cliente (chamada única fora do foreach)
            $this->modalDetalhesCliente($cliente);
        }
        ?>
        <!-- modal de cadastro de cliente -->
        <div class="container-fluid">
            <?php
            if (isset($_SESSION['cnpj_cliente'])) {
                $this->modal_CadastroCliente();
                unset($_SESSION['cnpj_cliente']);
            }
            ?>
        </div>
    </main>

    <?php $this->modalCalendario(); ?>

    <footer class="text-center">
        <p>&copy; <?= date('Y') ?> Sistema SGHA. Todos os direitos reservados.</p>
        <p class="small">
            Desenvolvido por
            <a href="https://github.com/Heymesson-AZ" target="_blank" rel="noopener noreferrer" class="sgha-footer-link">
                <i class="fab fa-github me-1"></i>Heymesson Azevêdo
            </a>
            &middot;
            <a href="index.php?sobre" class="sgha-footer-link"><i class="bi bi-info-circle me-1"></i>Sobre o Sistema</a>
        </p>
    </footer>

    <!-- jQuery 3.7.1 -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>

    <!-- jQuery Mask Plugin 1.14.16 -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>

    <!-- Bootstrap 5.3.9 Bundle (inclui Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Utilitários globais de UI e validação -->
    <script src="assets/js/utils.js"></script>
    <!-- Script de gerenciamento de clientes -->
    <script src="assets/js/cliente.js"></script>
    <!-- Busca automática de CEP -->
    <script src="assets/js/buscarCep.js"></script>
    <!-- ajax de notificações -->
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
