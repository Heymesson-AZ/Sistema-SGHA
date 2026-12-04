<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Relatórios</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">

    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="assets/css/modal.css">
    <link rel="stylesheet" href="assets/css/relatorio.css">
</head>

<body>
    <?php
    if (isset($menu)) {
        print $menu;
    }
    ?>

    <main class="container">
        <div class="sgha-page-hero">
            <h1><i class="bi bi-bar-chart-line-fill me-2 text-primary"></i>Relatórios Gerenciais</h1>
            <p class="lead">Gere análises detalhadas de faturamento, estoque, margem, vendas e clientes</p>
        </div>

        <!-- Barra de filtro instantâneo para localizar relatórios rapidamente -->
        <div class="sgha-filter-bar">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill"><i class="bi bi-search text-primary"></i></span>
                <input type="search" class="form-control border-start-0 rounded-end-pill" data-filter-cards="#gridRelatorios" placeholder="Filtrar relatórios (ex: faturamento, estoque, margem, cliente)..." aria-label="Filtrar relatórios" />
            </div>
        </div>
        <br>
        <div class="row g-4 justify-content-center" id="gridRelatorios">

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-currency-dollar text-primary"></i> Faturamento Detalhado</h6>
                                <p class="card-text">Mostra o faturamento por mês ou mês específico com estatísticas.</p>
                                <div class="mb-2">
                                    <label for="ano_faturamento" class="form-label">Ano:</label>
                                    <input type="number" id="ano_faturamento" name="ano_faturamento" class="form-control" value="<?= date('Y') ?>" min="2000" max="<?= date('Y') ?>" required />
                                </div>
                                <div class="mb-3">
                                    <label for="mes_faturamento" class="form-label">Mês (opcional):</label>
                                    <select id="mes_faturamento" name="mes_faturamento" class="form-select">
                                        <option value="">Todos os Meses</option>
                                        <?php
                                        $meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
                                        foreach ($meses as $i => $nome) {
                                            print "<option value='" . ($i + 1) . "'>$nome</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="faturamento_mensal" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="consulta_Ano_Faturamento">
                                <i class="bi bi-currency-dollar me-1"></i> Gerar
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-calendar-event text-primary"></i> Pedidos por Mês</h6>
                                <p class="card-text">Mostra a quantidade de pedidos realizados por mês no ano escolhido.</p>
                                <div class="mb-2">
                                    <label for="ano_referencia" class="form-label">Ano:</label>
                                    <input type="number" id="ano_referencia" name="ano_referencia" class="form-control" value="<?= date('Y') ?>" min="2000" max="<?= date('Y') ?>" required />
                                </div>
                                <div class="mb-3">
                                    <label for="mes_referencia" class="form-label">Mês (opcional):</label>
                                    <select id="mes_referencia" name="mes_referencia" class="form-select">
                                        <option value="">Todos os Meses</option>
                                        <?php
                                        foreach ($meses as $i => $nome) {
                                            print "<option value='" . ($i + 1) . "'>$nome</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="pedidos_por_mes" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="consulta_qtd_mes"><i class="bi bi-calendar-event me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-bar-chart-line text-primary"></i> Produtos Mais Vendidos</h6>
                                <p class="card-text">Exibe os produtos mais vendidos.</p>
                                <div class="mb-3">
                                    <label for="limite" class="form-label">Limite de Produtos:</label>
                                    <input type="number" id="limite" name="limite" class="form-control" value="1" min="1" max="50" required />
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="produtos_mais_vendidos" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="produtos_mais_vendidos"><i class="bi bi-bar-chart-line me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-credit-card text-primary"></i> Formas de Pagamento</h6>
                                <p class="card-text">Pedidos por forma de pagamento.</p>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="formas_pagamento" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="qtd_pedido_formaPagamento"><i class="bi bi-credit-card me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-trophy text-primary"></i> Clientes que Mais Compraram</h6>
                                <p class="card-text">Lista os clientes com maior volume de compras.</p>
                                <div class="mb-2">
                                    <label for="ano_clientes_compraram" class="form-label">Ano:</label>
                                    <input type="number" id="ano_clientes_compraram" name="ano_referencia" class="form-control" value="<?= date('Y') ?>" min="2000" max="<?= date('Y') ?>" required />
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Mês:</label>
                                    <select name="mes_referencia" class="form-select">
                                        <option value="">Todos os Meses</option>
                                        <?php foreach ($meses as $i => $nome) {
                                            print "<option value='" . ($i + 1) . "'>$nome</option>";
                                        } ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Limite:</label>
                                    <input type="number" name="limite_mais_compraram" class="form-control" min="1" max="10" value="1" placeholder="Ex: 10" required>
                                </div>
                            </div>
                            <button type="submit" name="cliente_mais_compraram" class="btn btn-primary w-100 mt-auto"><i class="bi bi-currency-dollar me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-clock-history text-primary"></i> Pedidos Recentes</h6>
                                <p class="card-text">Consulta pedidos dos últimos X dias.</p>
                                <div class="mb-3">
                                    <label class="form-label">Quantidade de Dias:</label>
                                    <input type="number" name="dias_recentes" class="form-control" min="1" value="7" max="30" placeholder="Ex: 7" required>
                                </div>
                            </div>
                            <button type="submit" name="pedidos_recentes" class="btn btn-primary w-100 mt-auto"><i class="bi bi-calendar-event me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-graph-up-arrow text-primary"></i> Variação de Vendas por Produto</h6>
                                <p class="card-text">Compara vendas mês a mês de um produto.</p>
                                <div class="mb-2">
                                    <label for="produto_venda" class="form-label">Buscar Produto</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <input type="hidden" id="id_produto_hidden_venda" value="" name="id_produto" />
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="produto_venda" placeholder="Digite o nome do produto" autocomplete="off" required />
                                        </div>
                                        <div id="resultado_busca_produto_venda" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Ano:</label>
                                    <input type="number" name="ano_faturamento" class="form-control" value="<?= date('Y') ?>" min="2000" max="<?= date('Y') ?>" required />
                                </div>
                            </div>
                            <button type="submit" name="relatorio_variacao" class="btn btn-primary w-100 mt-auto"><i class="bi bi-bar-chart-line me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-piggy-bank text-primary"></i> Lucro Mensal</h6>
                                <p class="card-text">Mostra o lucro consolidado por mês.</p>
                                <div class="mb-2">
                                    <label class="form-label">Ano:</label>
                                    <input type="number" name="ano_faturamento" class="form-control" value="<?= date('Y') ?>" min="2000" max="<?= date('Y') ?>" required />
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Mês:</label>
                                    <select name="mes_lucro" class="form-select">
                                        <option value="">Todos os Meses</option>
                                        <?php foreach ($meses as $i => $nome) {
                                            print "<option value='" . ($i + 1) . "'>$nome</option>";
                                        } ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" name="relatorio_lucro" class="btn btn-primary w-100 mt-auto"><i class="bi bi-currency-dollar me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" id="formulario_consulta_pedido" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-people-fill text-primary"></i> Total de Pedidos por Cliente</h6>
                                <p class="card-text">Quantidade de pedidos e valor total por cliente.</p>
                                <div class="mb-3">
                                    <label for="cliente_pedido_consulta" class="form-label">Buscar Cliente</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="cliente_pedido_consulta" placeholder="Nome fantasia, razão social ou CNPJ" autocomplete="off">
                                        </div>
                                        <div id="resultado_busca_cliente_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="pedidos_por_cliente"><i class="bi bi-people-fill me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-diagram-3-fill text-primary"></i> Pedidos por Status</h6>
                                <p class="card-text">Total por status atual ou em intervalo.</p>
                                <div class="mb-2">
                                    <label for="status" class="form-label">Status:</label>
                                    <select id="status" name="status" class="form-select">
                                        <option value="">Todos</option>
                                        <option value="Aguardando Pagamento">Aguardando Pagamento</option>
                                        <option value="Finalizado">Finalizado</option>
                                        <option value="Pendente">Pendente</option>
                                        <option value="Cancelado">Cancelado</option>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label for="data_inicio" class="form-label">De:</label>
                                    <input type="date" id="data_inicio" name="data_inicio" class="form-control" />
                                </div>
                                <div class="mb-3">
                                    <label for="data_fim" class="form-label">Até:</label>
                                    <input type="date" id="data_fim" name="data_fim" class="form-control" />
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="pedidos_por_status" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="pedidos_por_status"><i class="bi bi-diagram-3-fill me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-cash-stack text-primary"></i> Pedidos com Maior Valor</h6>
                                <p class="card-text">Exibe os pedidos com maior valor total em pedidos finalizados.</p>
                                <div class="mb-3">
                                    <label for="limite_valor" class="form-label">Limite:</label>
                                    <input type="number" id="limite_valor" name="limite_valor" class="form-control" value="10" min="1" required />
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="pedidos_maior_valor" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="pedidos_maior_valor"><i class="bi bi-cash-stack me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-box-seam text-primary"></i> Produtos Nunca Vendidos</h6>
                                <p class="card-text">Exibe produtos que nunca foram incluídos em pedidos finalizados.</p>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="produtos_nunca_vendidos"><i class="bi bi-box-seam me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-exclamation-triangle text-warning"></i> Produtos com Baixo Estoque</h6>
                                <p class="card-text">Lista produtos com estoque abaixo do limite de estoque definido ou da quantidade mínima.</p>
                                <div class="mb-3">
                                    <label for="estoque_limite" class="form-label">Limite de Estoque:</label>
                                    <input type="number" id="estoque_limite" name="estoque_limite" class="form-control" placeholder="Opcional" />
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="buscar_baixo_estoque"><i class="bi bi-exclamation-triangle me-1"></i> Gerar</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-cash-coin text-primary"></i> Custo Total por Produto</h6>
                                <p class="card-text">Mostra o custo total investido em cada produto em pedidos finalizados.</p>
                                <div class="mb-3">
                                    <label for="produto_custo" class="form-label">Buscar Produto (Opcional)</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <input type="hidden" id="id_produto_hidden" name="id_produto" value="" />
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="produto_custo" placeholder="Digite o nome do produto" autocomplete="off" />
                                        </div>
                                        <div id="resultado_busca_produto" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="buscar_custo_produto">
                                <i class="bi bi-cash-coin me-1"></i> Gerar
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-truck text-primary"></i> Produtos por Fornecedor</h6>
                                <p class="card-text">Lista todos os produtos de um fornecedor selecionado.</p>
                                <div class="mb-3">
                                    <label for="id_fornecedor_produto" class="form-label">Buscar Fornecedor</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <input type="hidden" id="id_fornecedor_hidden" name="id_fornecedor" value="" />
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="id_fornecedor_produto" placeholder="Digite o nome do fornecedor" autocomplete="off" />
                                        </div>
                                        <div id="resultado_busca_fornecedor" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="tipo_relatorio" value="produtos_por_fornecedor" />
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="produtos_fornecedor_buscar">
                                <i class="bi bi-truck me-1"></i> Gerar
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <form method="POST" action="index.php" class="d-flex flex-column h-100">
                            <div class="card-form-content">
                                <h6 class="card-title"><i class="bi bi-graph-down text-primary"></i> Margem dos Produtos</h6>
                                <p class="card-text">Busca a margem dos produtos ou filtra por um produto específico.</p>
                                <div class="mb-2">
                                    <label for="produto_margem" class="form-label">Buscar Produto (Opcional)</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <input type="hidden" id="id_produto_margem_hidden" name="id_produto" value="" />
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="produto_margem" placeholder="Digite o nome do produto" autocomplete="off" />
                                        </div>
                                        <div id="resultado_busca_produto_margem" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="limite_margem" class="form-label">Margem Mínima (%):</label>
                                    <input type="text" id="limite_margem" name="limite_margem" class="form-control" step="0.01" placeholder="Ex: 10.00">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="buscar_margem_produto">
                                <i class="bi bi-graph-down me-1"></i> Gerar
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        </div>

        <div class="row justify-content-center mt-5">
            <div class="col-12">
                <?php
                // Tabela de faturamento mensal
                if (isset($meses_faturamento)) {
                    $this->tabelaFaturamentoMensal($meses_faturamento, $mes_filtro);
                }
                // Tabela de pedidos por mês
                if (isset($dadosPedidos)) {
                    $this->tabelaPedidosPorMes($dadosPedidos, $mes_referencia);
                }
                // Tabela de produtos mais vendidos
                if (isset($produtosMaisVendidos)) {
                    $this->tabelaProdutosMaisVendidos($produtosMaisVendidos);
                }
                // tabela de pedidos por forma de pagamento
                if (isset($qtd_pedidos_forma_pagamento)) {
                    $this->tabelaFormasPagamentoMaisUsadas($qtd_pedidos_forma_pagamento);
                }
                // Tabela de resumos de pedidos por cliente
                if (isset($resumoPedidosCliente)) {
                    $this->tabelaResumoPedidosPorCliente($resumoPedidosCliente);
                }
                // Tabela de pedidos por status
                if (isset($pedidosPorStatus)) {
                    $this->tabelaPedidosPorStatus($pedidosPorStatus);
                }
                // Tabela de pedidos com maior valor
                if (isset($pedidosMaiorValor)) {
                    $this->tabelaPedidosMaiorValor($pedidosMaiorValor);
                }
                // Tabela de produtos nunca vendidos
                if (isset($produtosNaoVendidos)) {
                    $this->tabelaProdutosNaoVendidos($produtosNaoVendidos);
                }
                // tabela de Produtos com estoque baixo
                if (isset($estoqueBaixoProduto)) {
                    $this->tabelaProdutosBaixoEstoque($estoqueBaixoProduto);
                }
                // tabela de total de custos por produto
                if (isset($custoTotal_Produto)) {
                    $this->tabelaCustoTotalPorProduto($custoTotal_Produto);
                }
                // Tabela de produtos por fornecedor
                if (isset($produtos)) {
                    $this->tabelaProdutosPorFornecedor($produtos);
                }
                // Tabela de produto com margem baixa
                if (isset($produtosMargem)) {
                    $this->tabelaProdutosMargem($produtosMargem);
                }
                // Tabela de clientes que mais compraram com base no mes e/ ou ano
                if (isset($clientes_mais_compram)) {
                    $this->tabelaClientesMaisCompraram($clientes_mais_compram);
                }
                if (isset($pedidosRecentes)) {
                    $this->tabelaPedidosRecentes($pedidosRecentes);
                }
                if (isset($variacao_vendas)) {
                    $this->tabelaVariacaoVendasProduto($variacao_vendas);
                }
                if (isset($dadosLucroMensal)) {
                    $this->tabelaLucroMensal($dadosLucroMensal);
                }
                ?>
            </div>
        </div>
    </main>

    <?php $this->modalCalendario(); ?>

    <footer class="text-center">
        <p class="mb-1">&copy; <?= date('Y') ?> Sistema SGHA. Todos os direitos reservados.</p>
        <p class="mb-0 small">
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
    <script src="assets/js/relatorio.js"></script>
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
