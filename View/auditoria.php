<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Auditoria</title>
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
            <h1><i class="bi bi-shield-check me-2 text-primary"></i>Relatórios de Auditoria</h1>
            <p class="lead">Acompanhe todas as ações registradas no sistema por usuário, tipo de operação ou período</p>
        </div>

        <!-- Barra de filtro instantâneo para localizar cartões de auditoria -->
        <div class="sgha-filter-bar">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 rounded-start-pill"><i class="bi bi-search text-primary"></i></span>
                <input type="search" class="form-control border-start-0 rounded-end-pill" data-filter-cards="#gridAuditoria" placeholder="Filtrar opções de auditoria (ex: período, usuário, ação)..." aria-label="Filtrar opções de auditoria" />
            </div>
        </div>
        <br>
        <div class="row g-4 justify-content-center" id="gridAuditoria">

            <div class="col-12 col-sm-6 col-lg-4 col-xl-3" data-filter-item>
                <div class="card sgha-report-card h-100">
                    <div class="card-body">
                        <div class="card-form-content">
                            <h6 class="card-title"><i class="bi bi-list-check text-primary"></i> Auditorias Gerais</h6>
                            <p class="card-text">Consulta todas as auditorias registradas nos últimos 7 dias.</p>
                        </div>
                        <form method="POST" action="index.php" class="mt-auto">
                            <button type="submit" class="btn btn-primary w-100" name="auditorias_gerais">
                                <i class="bi bi-list-check me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-person-check text-primary"></i> Auditorias por Usuário</h6>
                                <p class="card-text">Consulta todas as auditorias por um usuário específico.</p>
                                <div class="mb-3">
                                    <?php $this->selectUsuario(); ?>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_por_usuario">
                                <i class="bi bi-person-check me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-shield-check text-primary"></i> Auditorias por Ação</h6>
                                <p class="card-text">Filtra auditorias pelo tipo de ação (cadastro, alteração, etc.).</p>
                                <div class="mb-3">
                                    <label for="acao_auditoria_1" class="form-label">Ação:</label>
                                    <select name="acao_auditoria" id="acao_auditoria_1" class="form-select" required>
                                        <option value="" disabled selected>Selecione uma ação</option>
                                        <option value="Cadastro">Cadastro</option>
                                        <option value="Alteração">Alteração</option>
                                        <option value="Exclusão">Exclusão</option>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_por_acao">
                                <i class="bi bi-shield-check me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-calendar-range text-primary"></i> Auditorias por Período</h6>
                                <p class="card-text">Filtra auditorias entre duas datas específicas.</p>
                                <div class="mb-2">
                                    <label for="data_inicio_auditoria" class="form-label">De:</label>
                                    <input type="date" name="data_inicio_auditoria" id="data_inicio_auditoria" class="form-control" required />
                                </div>
                                <div class="mb-3">
                                    <label for="data_fim_auditoria" class="form-label">Até:</label>
                                    <input type="date" name="data_fim_auditoria" id="data_fim_auditoria" class="form-control" required />
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_por_periodo">
                                <i class="bi bi-calendar-range me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-table text-primary"></i> Área + Período</h6>
                                <p class="card-text">Filtra por área e período.</p>
                                <div class="mb-2">
                                    <label for="tabela_periodo" class="form-label">Área:</label>
                                    <input type="text" name="tabela_periodo" id="tabela_periodo" class="form-control" list="lista_areas_auditoria" placeholder="Selecione ou digite a área" autocomplete="off" required />
                                    <datalist id="lista_areas_auditoria">
                                        <option value="cliente"></option>
                                        <option value="produto"></option>
                                        <option value="pedido"></option>
                                        <option value="fornecedor"></option>
                                        <option value="usuario"></option>
                                        <option value="perfil_usuario"></option>
                                        <option value="forma_pagamento"></option>
                                        <option value="cor"></option>
                                        <option value="tipo_produto"></option>
                                    </datalist>
                                </div>
                                <div class="mb-2">
                                    <label for="data_inicio_periodo" class="form-label">De:</label>
                                    <input type="date" name="data_inicio_periodo" id="data_inicio_periodo" class="form-control" required />
                                </div>
                                <div class="mb-3">
                                    <label for="data_fim_periodo" class="form-label">Até:</label>
                                    <input type="date" name="data_fim_periodo" id="data_fim_periodo" class="form-control" required />
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_tabela_periodo">
                                <i class="bi bi-table me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-person-badge text-primary"></i> Usuário + Período</h6>
                                <p class="card-text">Filtra por usuário e período.</p>
                                <div class="mb-2">
                                    <?php $this->selectUsuario(); ?>
                                </div>
                                <div class="mb-2">
                                    <label for="data_inicio_usuario" class="form-label">De:</label>
                                    <input type="date" name="data_inicio_usuario" id="data_inicio_usuario" class="form-control" required />
                                </div>
                                <div class="mb-3">
                                    <label for="data_fim_usuario" class="form-label">Até:</label>
                                    <input type="date" name="data_fim_usuario" id="data_fim_usuario" class="form-control" required />
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_usuario_periodo">
                                <i class="bi bi-person-calendar me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-person-lines-fill text-primary"></i> Usuário + Ação</h6>
                                <p class="card-text">Filtra por usuário e tipo de ação.</p>
                                <div class="mb-2">
                                    <?php $this->selectUsuario(); ?>
                                </div>
                                <div class="mb-3">
                                    <label for="acao_auditoria_2" class="form-label">Ação:</label>
                                    <select name="acao_usuario" id="acao_auditoria_2" class="form-select" required>
                                        <option value="" disabled selected>Selecione</option>
                                        <option value="Cadastro">Cadastro</option>
                                        <option value="Alteração">Alteração</option>
                                        <option value="Exclusão">Exclusão</option>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_usuario_acao">
                                <i class="bi bi-person-lines-fill me-1"></i> Gerar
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
                                <h6 class="card-title"><i class="bi bi-filter-circle-fill text-primary"></i> Filtro Completo</h6>
                                <p class="card-text">Filtra por usuário, ação e período.</p>
                                <div class="mb-2">
                                    <?php $this->selectUsuario(); ?>
                                </div>
                                <div class="mb-3">
                                    <label for="acao_auditoria_3" class="form-label">Ação:</label>
                                    <select name="acao_usuario_periodo" id="acao_auditoria_3" class="form-select" required>
                                        <option value="" disabled selected>Selecione</option>
                                        <option value="Cadastro">Cadastro</option>
                                        <option value="Alteração">Alteração</option>
                                        <option value="Exclusão">Exclusão</option>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label for="data_inicio_total" class="form-label">De:</label>
                                    <input type="date" name="data_inicio_total" id="data_inicio_total" class="form-control" required />
                                </div>
                                <div class="mb-3">
                                    <label for="data_fim_total" class="form-label">Até:</label>
                                    <input type="date" name="data_fim_total" id="data_fim_total" class="form-control" required />
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-auto" name="auditorias_usuario_acao_periodo">
                                <i class="bi bi-filter-circle-fill me-1"></i> Gerar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <div class="row justify-content-center mt-5">
            <div class="col-12">
                <?php
                // Se a variável com os dados existir e não estiver vazia, renderiza a tabela
                if (isset($dadosParaView) && !empty($dadosParaView)) {
                    $this->renderizarTabelaDeAuditoria($dadosParaView);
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
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
