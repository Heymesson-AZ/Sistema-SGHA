<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Pedidos</title>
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
    if (isset($menu)) {
        print $menu;
    }
    ?>
    <main class="container-xl text-center">
        <div class="sgha-page-hero">
            <h1><i class="bi bi-bag-check-fill me-2 text-primary"></i>Gerenciamento de Pedidos</h1>
            <p class="lead">Cadastre, consulte pedidos e gerencie as formas de pagamento disponíveis</p>
        </div>

        <!-- BOTÕES DE NAVEGAÇÃO ALTERADOS -->
        <div class="card sgha-action-panel border-0">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-lightning-charge me-2"></i>
                <span>Ações de Pedidos e Pagamentos</span>
            </div>
            <div class="card-body">
                <div class="row justify-content-center g-3">
                    <!-- Botões de Pedido -->
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_pedido">
                            <i class="bi bi-cart-plus-fill"></i> Novo Pedido
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consulta_pedido">
                            <i class="bi bi-search"></i> Consultar Pedidos
                        </button>
                    </div>
                    <!-- Botões de Forma de Pagamento (separados) -->
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_cadastrar_pagamento">
                            <i class="bi bi-credit-card-2-front-fill"></i> Cadastrar Pagamento
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consultar_forma_pagamento">
                            <i class="bi bi-credit-card"></i> Consultar Pagamento
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de cadastro do pedido -->
        <div class="modal fade sgha-modal" id="modal_pedido" tabindex="-1" aria-labelledby="modalPedidoLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered sgha-modal-pedido-dialog">
                <div class="modal-content">
                    <!-- Cabeçalho -->
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalPedidoLabel">
                            <i class="bi bi-cart-plus"></i> Novo Pedido
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <!-- Corpo -->
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <input type="hidden" name="origem" value="pedido" id="origem">
                            <?php $podeEditarFrete = $this->temPermissao(['Administrador', 'Administrador Master']); ?>
                            <!-- Linha Superior: Cliente + Dados do Pedido lado a lado para liberar largura total aos Produtos -->
                            <div class="row g-3 mb-3">
                                <!-- Cliente -->
                                <div class="col-lg-5">
                                    <fieldset class="border rounded p-3 h-100">
                                        <legend class="float-none w-auto px-3 fw-semibold text-primary">Cliente</legend>
                                        <div class="sgha-autocomplete-wrap">
                                            <label for="cliente_pedido" class="form-label">Buscar Cliente</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="cliente_pedido" name="cliente_pedido" placeholder="Nome fantasia, razão social ou CNPJ" autocomplete="off">
                                            </div>
                                            <div id="resultado_busca_cliente" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </fieldset>
                                </div>
                                <!-- Dados do Pedido -->
                                <div class="col-lg-7">
                                    <fieldset class="border rounded p-3 h-100">
                                        <legend class="float-none w-auto px-3 fw-semibold text-primary">Dados do Pedido</legend>
                                        <div class="row g-3">
                                            <?php if ($podeEditarFrete) : ?>
                                                <div class="col-sm-4">
                                                    <label for="frete" class="form-label">Frete</label>
                                                    <input type="text" class="form-control frete" id="frete" name="frete" placeholder="R$ 0,00" autocomplete="off">
                                                </div>
                                            <?php endif; ?>
                                            <div class="<?= $podeEditarFrete ? 'col-sm-4' : 'col-sm-6' ?>">
                                                <label for="valor_total" class="form-label">Valor Total do Pedido</label>
                                                <input type="text" class="form-control" id="valor_total" name="valor_total" placeholder="R$ 0,00" readonly>
                                            </div>
                                            <div class="<?= $podeEditarFrete ? 'col-sm-4' : 'col-sm-6' ?>">
                                                <?php $this->selectConsultaForma_Pagamento(); ?>
                                            </div>
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                            <!-- Linha Inferior em Largura Total: Produtos e Tabela Completa sem Rolagem Horizontal -->
                            <div class="row g-3">
                                <div class="col-12">
                                    <fieldset class="border rounded p-3">
                                        <legend class="float-none w-auto px-3 fw-semibold text-primary">Produtos</legend>
                                        <!-- Busca de Produto -->
                                        <div class="row g-3 align-items-end mb-3">
                                            <div class="col-md-8 col-lg-9 sgha-autocomplete-wrap">
                                                <label for="produto_pedido" class="form-label">Buscar Produto</label>
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control" id="produto_pedido" name="produto_pedido" placeholder="Digite o nome ou cor do Produto" autocomplete="off">
                                                </div>
                                                <div id="resultado_busca_produto" class="list-group sgha-autocomplete-list"></div>
                                            </div>
                                            <div class="col-md-4 col-lg-3">
                                                <label for="quantidade" class="form-label">Quantidade</label>
                                                <div class="input-group">
                                                    <!-- MUDANÇA: type="text" para melhor controle de vírgula -->
                                                    <input type="text" class="form-control" id="quantidade" name="quantidade" min="1" autocomplete="off">
                                                    <button type="button" class="btn btn-outline-primary" id="adicionar_produto" title="Adicionar produto">
                                                        <i class="bi bi-plus"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- Lista de Produtos -->
                                        <label class="form-label fw-semibold d-block mb-2">Produtos do Pedido</label>
                                        <div class="table-responsive sgha-pedido-table-wrap">
                                            <table class="table table-bordered table-striped table-sm align-middle text-center sgha-pedido-table">
                                                <thead class="table-light">
                                                    <!-- AJUSTE: Cabeçalho completo e proporcionado para exibição integral sem barra de rolagem -->
                                                    <tr>
                                                        <th class="text-start">Produto</th>
                                                        <th>Cor</th>
                                                        <th>Largura (m)</th>
                                                        <th>Quantidade (m)</th>
                                                        <th>Valor Unitário (R$)</th>
                                                        <th>Valor Total (R$)</th>
                                                        <th>Ação</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="tbody_lista_pedido"></tbody>
                                            </table>
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                            <!-- Rodapé -->
                            <div class="modal-footer">
                                <button type="button" id="limpar_pedido" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Limpar
                                </button>
                                <button type="button" class="btn btn-success" id="salvar_pedido" disabled>
                                    <i class="bi bi-check-circle me-1"></i> Cadastrar Pedido
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de consulta de pedidos -->
        <div class="modal fade sgha-modal" id="modal_consulta_pedido" tabindex="-1" aria-labelledby="modalConsultaPedidoLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultaPedidoLabel">
                            <i class="bi bi-search"></i> Consultar Pedidos
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>

                    <div class="modal-body">
                        <form id="formulario_consulta_pedido" action="index.php" method="POST">
                            <input type="hidden" name="origem" value="pedido">
                            <div class="row g-3">
                                <!-- Número do Pedido com busca dinâmica -->
                                <div class="col-md-4">
                                    <label for="numero_pedido" class="form-label">Número do Pedido</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-hash"></i></span>
                                            <input type="text" class="form-control" id="numero_pedido" name="numero_pedido"
                                                placeholder="Número ou cliente" autocomplete="off"
                                                data-sgha-autocomplete="buscar_numero_pedido_dinamico"
                                                data-sgha-target="#resultado_busca_numero_pedido">
                                        </div>
                                        <div id="resultado_busca_numero_pedido" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>

                                <!-- Data do Pedido -->
                                <div class="col-md-4">
                                    <label for="data_pedido" class="form-label">Data do Pedido</label>
                                    <input type="date" class="form-control" id="data_pedido" name="data_pedido">
                                </div>

                                <!-- Status do Pedido -->
                                <div class="col-md-4">
                                    <label for="status_pedido" class="form-label">Status do Pedido</label>
                                    <select id="status_pedido" name="status_pedido" class="form-select">
                                        <option value="" selected>Selecione o status</option>
                                        <option value="Pendente">Pendente</option>
                                        <option value="Aguardando Pagamento">Aguardando Pagamento</option>
                                        <option value="Finalizado">Finalizado</option>
                                        <option value="Cancelado">Cancelado</option>
                                    </select>
                                </div>

                                <!-- Cliente -->
                                <div class="col-md-8">
                                    <label for="cliente_pedido_consulta" class="form-label">Buscar Cliente</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="cliente_pedido_consulta" name="cliente_nome_consulta" placeholder="Nome fantasia, razão social ou CNPJ" autocomplete="off">
                                        </div>
                                        <div id="resultado_busca_cliente_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>

                                <!-- Forma de Pagamento -->
                                <div class="col-md-4">
                                    <?php $this->selectConsultaForma_Pagamento($id_forma_pagamento = null); ?>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" class="btn btn-primary" id="buscar_pedidos" name="buscar_pedidos">
                                    <i class="bi bi-search me-1"></i> Buscar Pedidos
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Cadastro da Forma de Pagamento -->
        <div class="modal fade sgha-modal" id="modal_cadastrar_pagamento" tabindex="-1" aria-labelledby="modalPagamentoLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <!-- Cabeçalho da modal -->
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalPagamentoLabel"><i class="bi bi-credit-card-2-front"></i> Nova Forma de Pagamento</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <!-- Corpo da modal -->
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <!-- Bloco de dados -->
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Dados da Forma de Pagamento</legend>
                                <div class="mb-2">
                                    <label for="forma_pagamento_cadastro" class="form-label">Descrição da Forma de Pagamento *</label>
                                    <input type="text"
                                        class="form-control"
                                        id="forma_pagamento_cadastro"
                                        name="descricao_cadastro"
                                        required
                                        autocomplete="off"
                                        placeholder="Digite a forma de pagamento"
                                        pattern="^[A-Za-zÀ-ÖØ-öø-ÿ0-9\s]{3,40}$"
                                        minlength="3"
                                        maxlength="40"
                                        title="A descrição deve conter entre 3 e 40 caracteres e pode incluir letras, números e espaços." />
                                </div>
                            </fieldset>
                            <!-- Rodapé com botões -->
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="cadastrar_forma_pagamento" class="btn btn-success">
                                    <i class="bi bi-check-circle"></i> Cadastrar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Consulta da forma de pagamento -->
        <div class="modal fade sgha-modal" id="modal_consultar_forma_pagamento" tabindex="-1" aria-labelledby="modalConsultaFormaPagamentoLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultaFormaPagamentoLabel"><i class="bi bi-search"></i> Consulta de Forma de Pagamento</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="post">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="forma_pagamento_consulta" class="form-label">Forma de Pagamento</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="forma_pagamento_consulta" name="descricao_consulta"
                                                placeholder="Digite a forma de pagamento" autocomplete="off"
                                                data-sgha-autocomplete="buscar_forma_pagamento_dinamico"
                                                data-sgha-target="#resultado_busca_forma_pagamento_consulta" />
                                        </div>
                                        <div id="resultado_busca_forma_pagamento_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                    <div class="invalid-feedback">Informe a forma de pagamento.</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" id="consultar_forma_pagamento" name="consultar_forma_pagamento" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php $this->modalCalendario(); ?>

        <?php
        // Mantém a última consulta ativa (pedidos ou formas de pagamento) após executar ações na página
        if (empty($pedidos) && empty($formas_pagamento)) {
            $consultaRestaurada = $this->restaurarConsultaAtiva('pedido');
            if (!empty($consultaRestaurada['pedidos'])) {
                $pedidos = $consultaRestaurada['pedidos'];
            }
            if (!empty($consultaRestaurada['formas_pagamento'])) {
                $formas_pagamento = $consultaRestaurada['formas_pagamento'];
            }
        }
        ?>

        <!-- Tabela de forma de pagamento -->
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-8">
                    <?php
                    if (!empty($formas_pagamento)) {
                        $this->tabelaConsultarForma_Pagamento($formas_pagamento);
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
        if (!empty($formas_pagamento) && is_array($formas_pagamento)) {
            foreach ($formas_pagamento as $valor) {
                // modal alterar forma de pagamento
                $this->modalAlterarForma_Pagamento(
                    $valor->id_forma_pagamento,
                    $valor->descricao
                );
                // modal excluir forma de pagamento
                $this->modalExcluirForma_Pagamento(
                    $valor->id_forma_pagamento,
                    $valor->descricao
                );
            }
        }
        ?>
        <!-- Tabela da consulta de pedidos -->
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <!-- tabela de Pedidos -->
                <div class="col-12">
                    <?php
                    $origem = 'pedido';
                    if (!empty($pedidos) && is_array($pedidos)) {
                        // Origem da requisição
                        $this->tabelaConsultar_Pedido($pedidos);
                        // Detalhes do Pedido e Modal de Alteração
                        $this->modalDetalhesPedido($pedidos);
                        $this->modalAlterarPedido($pedidos, $origem);
                        // Modais de ação de Pedido (array associativo retornado por consultarPedido)
                        foreach ($pedidos as $valor) {
                            $id_pedido = $valor['id_pedido'];
                            $numero_pedido = $valor['numero_pedido'];
                            $nome_fantasia = $valor['nome_fantasia'];
                            $this->modalExcluirPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia);
                            $this->modalAprovarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia);
                            $this->modalFinalizarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia);
                            $this->modalCancelarPedido($origem, $id_pedido, $numero_pedido, $nome_fantasia);
                        }
                    }
                    ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Rodapé -->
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

    <!-- Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
    <!-- utilitários globais -->
    <script src="assets/js/utils.js"></script>
    <!-- cadastro -->
    <script src="assets/js/cadastroPedido.js"></script>
    <!-- alteração -->
    <script src="assets/js/alteracaoPedido.js"></script>
    <!-- ajax de produtos com baixo estoque-->
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
