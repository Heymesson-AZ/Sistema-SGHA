<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Início</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="assets/css/modal.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>

<body>
    <?php
    if (isset($menu)) {
        print $menu;
    }
    ?>
    <main class="container-xl text-center">
        <div class="sgha-page-hero">
            <h1><i class="bi bi-speedometer2 me-2 text-primary"></i>Sistema de Gerenciamento SGHA</h1>
            <p class="lead">Utilize as opções acima para navegar pelo sistema ou execute ações rápidas abaixo</p>
        </div>

        <section class="mb-4">
            <div class="card sgha-action-panel border-0">
                <div class="card-header bg-gradient-primary text-white d-flex align-items-center">
                    <i class="bi bi-lightning-charge me-2"></i>
                    <h6 class="mb-0">Ações Rápidas</h6>
                </div>
                <div class="card-body">
                    <div class="row g-3 justify-content-center">
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3 d-grid">
                            <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_pedido">
                                <i class="bi bi-cart-plus-fill"></i> Novo Pedido
                            </button>
                        </div>
                        <div class="col-12 col-sm-6 col-md-4 col-lg-3 d-grid">
                            <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consulta_pedido">
                                <i class="bi bi-search"></i> Consultar Pedidos
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <?php
        // Mantém a consulta ativa de pedidos na tela inicial após executar ações (alterar, aprovar, finalizar, cancelar, excluir)
        if (empty($pedidos)) {
            $consultaRestaurada = $this->restaurarConsultaAtiva('principal');
            if (!empty($consultaRestaurada['pedidos'])) {
                $pedidos = $consultaRestaurada['pedidos'];
            }
        }
        ?>

        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12">
                    <?php
                    // Renderiza a tabela de consulta de pedidos, se houver dados
                    if (!empty($pedidos)) {
                        $this->tabelaConsultar_Pedido($pedidos);
                    }
                    ?>
                </div>
            </div>
        </div>

        <?php if ($this->temPermissao(['Administrador', 'Administrador Master'])) : ?>
            <!-- Barra de período do Dashboard: inicia sempre no ano vigente e permite consultar anos anteriores -->
            <section class="container-fluid px-0 pb-3">
                <div class="sgha-dashboard-toolbar">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                            <i class="bi bi-bar-chart-steps text-primary"></i>
                            <span>Painel Analítico</span>
                        </h5>
                        <span class="badge rounded-pill bg-light text-secondary border fw-semibold" id="badgePeriodoDashboard">
                            Ano Vigente (<?= date('Y') ?>)
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <label for="filtroAnoDashboard" class="small fw-semibold text-muted mb-0 text-nowrap">
                            <i class="bi bi-calendar3 me-1"></i>Período:
                        </label>
                        <select id="filtroAnoDashboard" class="form-select form-select-sm sgha-year-select" aria-label="Selecionar ano do dashboard">
                            <option value="<?= date('Y') ?>" selected><?= date('Y') ?> (Vigente)</option>
                        </select>
                        <button type="button" id="btnAtualizarDashboard" class="btn btn-sm btn-outline-primary" title="Atualizar dados do painel">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                </div>
            </section>

            <!-- Indicadores rápidos (KPIs) do período -->
            <section class="container-fluid px-0 pb-2">
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="sgha-kpi-card">
                            <div class="sgha-kpi-icon sgha-kpi-icon--primary"><i class="bi bi-currency-dollar"></i></div>
                            <div>
                                <span class="sgha-kpi-label">Faturamento <span class="sgha-ano-ref"></span></span>
                                <div class="sgha-kpi-value" id="kpiFaturamento">—</div>
                                <div class="sgha-kpi-sub" id="kpiTicketMedio">Ticket médio: —</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="sgha-kpi-card">
                            <div class="sgha-kpi-icon sgha-kpi-icon--teal"><i class="bi bi-graph-up-arrow"></i></div>
                            <div>
                                <span class="sgha-kpi-label">Lucro Bruto <span class="sgha-ano-ref"></span></span>
                                <div class="sgha-kpi-value" id="kpiLucro">—</div>
                                <div class="sgha-kpi-sub" id="kpiMargem">Margem média: —</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="sgha-kpi-card">
                            <div class="sgha-kpi-icon sgha-kpi-icon--slate"><i class="bi bi-bag-check-fill"></i></div>
                            <div>
                                <span class="sgha-kpi-label">Pedidos <span class="sgha-ano-ref"></span></span>
                                <div class="sgha-kpi-value" id="kpiPedidos">—</div>
                                <div class="sgha-kpi-sub" id="kpiFinalizados">Finalizados: —</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <div class="sgha-kpi-card">
                            <div class="sgha-kpi-icon sgha-kpi-icon--warn"><i class="bi bi-bell-fill"></i></div>
                            <div>
                                <span class="sgha-kpi-label">Alertas Ativos</span>
                                <div class="sgha-kpi-value" id="kpiAlertas">—</div>
                                <div class="sgha-kpi-sub" id="kpiAlertasDetalhe">Pedidos / Estoque</div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="container-fluid px-0 py-3">
                <div class="row g-4">
                    <div class="col-12 col-lg-8">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-primary text-white d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-bar-chart-line me-2"></i>
                                    <h6 class="mb-0">Faturamento vs. Lucro Bruto Mensal <span class="sgha-ano-ref"></span></h6>
                                </div>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoLucroMensal" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-4">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-info text-white d-flex align-items-center">
                                <i class="bi bi-pie-chart-fill me-2"></i>
                                <h6 class="mb-0">Status dos Pedidos <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoStatusPedidos" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-dark text-white d-flex align-items-center">
                                <i class="bi bi-calendar-week me-2"></i>
                                <h6 class="mb-0">Pedidos por Mês <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoPedidosPorMes" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-primary text-white d-flex align-items-center">
                                <i class="bi bi-cash-coin me-2"></i>
                                <h6 class="mb-0">Faturamento Mensal <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoFaturamentoMensal" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-secondary text-white d-flex align-items-center">
                                <i class="bi bi-people-fill me-2"></i>
                                <h6 class="mb-0">Clientes que Mais Compraram <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoClientesQueMaisCompraram" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-success text-white d-flex align-items-center">
                                <i class="bi bi-box-seam-fill me-2"></i>
                                <h6 class="mb-0">Produtos Mais Vendidos (m) <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoProdutosMaisVendidos" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-warning text-white d-flex align-items-center">
                                <i class="bi bi-credit-card-fill me-2"></i>
                                <h6 class="mb-0">Formas de Pagamento Mais Usadas <span class="sgha-ano-ref"></span></h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoFormasPagamento" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-success text-white d-flex align-items-center">
                                <i class="bi bi-layers-fill me-2"></i>
                                <h6 class="mb-0">Estoque Atual por Tipo de Produto (m)</h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoEstoquePorTipo" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-gradient-info text-white d-flex align-items-center">
                                <i class="bi bi-clock-history me-2"></i>
                                <h6 class="mb-0" id="tituloPedidosRecentes">Evolução Recente de Pedidos</h6>
                            </div>
                            <div class="card-body p-3">
                                <div id="graficoPedidosRecentes" style="height: 360px;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- Modal de Cadastro de Novo Pedido -->
        <div class="modal fade sgha-modal" id="modal_pedido" tabindex="-1" aria-labelledby="modalPedidoLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered sgha-modal-pedido-dialog">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalPedidoLabel"><i class="bi bi-cart-plus"></i> Novo Pedido</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <input type="hidden" name="origem" value="principal" id="origem">
                            <?php $podeEditarFrete = $this->temPermissao(['Administrador', 'Administrador Master']); ?>
                            <!-- Linha Superior: Cliente + Dados do Pedido lado a lado para liberar largura total aos Produtos -->
                            <div class="row g-3 mb-3">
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
                                        <div class="row g-3 align-items-end mb-3">
                                            <div class="col-md-8 col-lg-9 sgha-autocomplete-wrap">
                                                <label for="produto_pedido" class="form-label">Buscar Produto</label>
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control" id="produto_pedido" name="produto_pedido" placeholder="Digite o nome ou cor do produto" autocomplete="off">
                                                </div>
                                                <div id="resultado_busca_produto" class="list-group sgha-autocomplete-list"></div>
                                            </div>
                                            <div class="col-md-4 col-lg-3">
                                                <label for="quantidade" class="form-label">Quantidade</label>
                                                <div class="input-group">
                                                    <input type="text" class="form-control" id="quantidade" name="quantidade" min="1" autocomplete="off">
                                                    <button type="button" class="btn btn-outline-primary" id="adicionar_produto" title="Adicionar produto"><i class="bi bi-plus"></i></button>
                                                </div>
                                            </div>
                                        </div>
                                        <label class="form-label fw-semibold d-block mb-2" for="produto_pedido">Produtos do Pedido</label>
                                        <div class="table-responsive sgha-pedido-table-wrap">
                                            <table class="table table-bordered table-striped table-sm align-middle text-center sgha-pedido-table">
                                                <thead class="table-light">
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
                            <div class="modal-footer">
                                <button type="button" id="limpar_pedido" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i> Limpar</button>
                                <button type="button" class="btn btn-success" id="salvar_pedido" disabled><i class="bi bi-check-circle me-1"></i> Cadastrar Pedido </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Pedidos -->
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
                            <input type="hidden" name="origem" value="principal">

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
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1"></i>Fechar</button>
                                <button type="submit" class="btn btn-primary" id="buscar_pedidos" name="buscar_pedidos">
                                    <i class="bi bi-search me-1"></i> Buscar Pedidos
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php $this->modalCalendario(); ?>
    </main>

    <?php
    // Verifica se a variável $pedidos existe e não está vazia para evitar erros
    if (!empty($pedidos) && is_array($pedidos)) {
        $origem = 'principal';

        // Modais que recebem o array completo de pedidos
        $this->modalDetalhesPedido($pedidos);
        $this->modalAlterarPedido($pedidos, $origem);
        // Gera os modais de ação
        foreach ($pedidos as $pedido) {
            $this->modalExcluirPedido($origem, $pedido['id_pedido'], $pedido['numero_pedido'], $pedido['nome_fantasia']);
            $this->modalAprovarPedido($origem, $pedido['id_pedido'], $pedido['numero_pedido'], $pedido['nome_fantasia']);
            $this->modalFinalizarPedido($origem, $pedido['id_pedido'], $pedido['numero_pedido'], $pedido['nome_fantasia']);
            $this->modalCancelarPedido($origem, $pedido['id_pedido'], $pedido['numero_pedido'], $pedido['nome_fantasia']);
        }
    }
    ?>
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

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

    <script src="assets/js/utils.js"></script>
    <script src="assets/js/cadastroPedido.js"></script>
    <script src="assets/js/alteracaoPedido.js"></script>
    <script src="assets/js/notificacao.js"></script>
    <script src="https://www.gstatic.com/charts/loader.js"></script>
    <script src="assets/js/charts.js"></script>
</body>

</html>
