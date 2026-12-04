<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Sobre o Sistema</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Favicon oficial do Sistema SGHA -->
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
    <link rel="stylesheet" href="assets/css/index.css">
    <link rel="stylesheet" href="assets/css/modal.css">
</head>

<body>
    <?php
    if (isset($menu)) {
        print $menu;
    }
    ?>

    <main class="container-xl">
        <!-- 1. Apresentação institucional única (sem repetição de links ou textos) -->
        <section class="sgha-page-hero text-start">
            <div class="row align-items-center g-4">
                <div class="col-12 col-md-auto text-center">
                    <img src="assets/img/logo.jpg" alt="Logo Sistema SGHA" class="sgha-about-logo shadow-sm">
                </div>
                <div class="col-12 col-md text-center text-md-start">
                    <h1 class="mb-1"><i class="bi bi-building-gear me-2 text-primary"></i>Sistema SGHA</h1>
                    <p class="small text-muted fw-semibold mb-2">
                        <i class="bi bi-mortarboard me-1 text-primary"></i>Projeto Integrador — Análise e Desenvolvimento de Sistemas
                    </p>
                    <p class="lead mb-0">
                        Plataforma web para gestão comercial, controle de estoque de tecidos, emissão de pedidos,
                        relatórios gerenciais em PDF e auditoria completa de operações.
                    </p>
                </div>
            </div>
        </section>

        <!-- 2. Módulos do Sistema -->
        <section class="mb-5 text-start">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <h2 class="h4 fw-bold text-dark mb-0">
                    <i class="bi bi-grid-1x2-fill text-primary me-2"></i>Módulos do Sistema
                </h2>
                <span class="text-muted small">Operações completas de cadastro, consulta, edição e exclusão protegida</span>
            </div>

            <div class="row g-4">
                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-box-seam-fill"></i></div>
                        <h3 class="h6 fw-bold mb-2">Tecidos e Estoque</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Cadastro de produtos, tipos, cores e imagens.</li>
                            <li>Verificação prévia de duplicidade no catálogo.</li>
                            <li>Alertas automáticos de estoque mínimo.</li>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-bag-check-fill"></i></div>
                        <h3 class="h6 fw-bold mb-2">Vendas e Pedidos</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Validação de estoque e limite de crédito em tempo real.</li>
                            <li>Fluxo completo: Pendente, Aprovação, Finalização e Cancelamento.</li>
                            <li>Gestão de formas de pagamento e impressão em PDF.</li>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-person-vcard-fill"></i></div>
                        <h3 class="h6 fw-bold mb-2">Clientes</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Validação de CNPJ e preenchimento automático via CEP.</li>
                            <li>Controle individual de limite de crédito e múltiplos contatos.</li>
                            <li>Busca dinâmica por nome fantasia, razão social ou CNPJ.</li>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-truck"></i></div>
                        <h3 class="h6 fw-bold mb-2">Fornecedores</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Cadastro com verificação de CNPJ e telefones dinâmicos.</li>
                            <li>Integração direta ao cadastro de produtos e relatórios.</li>
                            <li>Exclusão bloqueada quando há produtos vinculados.</li>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-people-fill"></i></div>
                        <h3 class="h6 fw-bold mb-2">Usuários e Permissões</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Perfis de acesso configuráveis (RBAC) e validação por CPF.</li>
                            <li>Criptografia de senhas e recuperação autenticada por e-mail.</li>
                            <li>Proteção para manter sempre ao menos um Administrador Master.</li>
                        </ul>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="sgha-about-card">
                        <div class="sgha-about-icon"><i class="bi bi-bar-chart-line-fill"></i></div>
                        <h3 class="h6 fw-bold mb-2">Dashboard, Relatórios e Auditoria</h3>
                        <ul class="small text-muted ps-3 mb-0">
                            <li>Gráficos interativos de faturamento, vendas e pagamentos.</li>
                            <li>Relatórios gerenciais de lucro, margem, custos e pendências.</li>
                            <li>Trilha de auditoria detalhada por usuário, área e período.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- 3. Arquitetura MVC e Stack Tecnológica (sem redundância) -->
        <section class="mb-5 text-start">
            <div class="row g-4 align-items-stretch">
                <div class="col-12 col-lg-7">
                    <div class="sgha-about-card">
                        <h2 class="h5 fw-bold text-dark mb-3">
                            <i class="bi bi-diagram-3-fill text-primary me-2"></i>Arquitetura e Engenharia
                        </h2>
                        <p class="small text-muted mb-3">
                            Estruturado no padrão <strong>MVC (Model-View-Controller)</strong> para manter separação clara de
                            responsabilidades, somado a otimizações de performance e segurança:
                        </p>
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <div class="fw-bold text-primary mb-1"><i class="bi bi-database me-1"></i> Model</div>
                                    <p class="small text-muted mb-0">Persistência em MySQL com PDO Singleton e consultas preparadas.</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <div class="fw-bold text-primary mb-1"><i class="bi bi-window-sidebar me-1"></i> View</div>
                                    <p class="small text-muted mb-0">Interfaces responsivas, modais padronizadas e buscas dinâmicas.</p>
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <div class="fw-bold text-primary mb-1"><i class="bi bi-cpu me-1"></i> Controller</div>
                                    <p class="small text-muted mb-0">Controle de fluxo, permissões, API REST JWT e geração de PDFs.</p>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 small">
                            <span class="sgha-ac-badge sgha-ac-badge--accent"><i class="bi bi-lightning-charge"></i>Paginação sob demanda</span>
                            <span class="sgha-ac-badge sgha-ac-badge--accent"><i class="bi bi-search"></i>Autocompletes com cache &amp; AbortController</span>
                            <span class="sgha-ac-badge sgha-ac-badge--ok"><i class="bi bi-shield-check"></i>Triggers MySQL de Auditoria</span>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-5">
                    <div class="sgha-about-card d-flex flex-column justify-content-between">
                        <div>
                            <h2 class="h5 fw-bold text-dark mb-3">
                                <i class="bi bi-stack text-primary me-2"></i>Stack Tecnológica
                            </h2>
                            <p class="small text-muted mb-3">
                                Tecnologias empregadas no backend, camada de dados, interface e infraestrutura:
                            </p>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="sgha-tech-pill"><i class="fab fa-php text-primary"></i> PHP 8</span>
                                <span class="sgha-tech-pill"><i class="bi bi-database-fill text-primary"></i> MySQL 8 (PDO)</span>
                                <span class="sgha-tech-pill"><i class="fab fa-js text-warning"></i> JavaScript ES6</span>
                                <span class="sgha-tech-pill"><i class="fab fa-html5 text-danger"></i> HTML5 &amp; CSS3</span>
                                <span class="sgha-tech-pill"><i class="fab fa-bootstrap" style="color:#7952b3;"></i> Bootstrap 5</span>
                                <span class="sgha-tech-pill"><i class="bi bi-bar-chart text-success"></i> Google Charts</span>
                                <span class="sgha-tech-pill"><i class="bi bi-file-earmark-pdf text-danger"></i> Dompdf</span>
                                <span class="sgha-tech-pill"><i class="bi bi-shield-lock text-dark"></i> JWT &amp; PHPMailer</span>
                                <span class="sgha-tech-pill"><i class="fab fa-docker text-info"></i> Docker</span>
                            </div>
                        </div>
                        <div class="mt-3 pt-3 border-top small text-muted">
                            <i class="bi bi-file-earmark-code me-1 text-primary"></i>
                            Documentação técnica completa disponível em <code>ARQUITETURA.md</code> no repositório.
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Origem do Projeto e Autor (consolidado em um único card, sem duplicações) -->
        <section class="mb-3 text-start">
            <div class="sgha-about-card">
                <div class="row g-4 align-items-center">
                    <div class="col-12 col-lg-7">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold shadow-sm flex-shrink-0" style="width: 54px; height: 54px; font-size: 1.15rem;">
                                HA
                            </div>
                            <div>
                                <h2 class="h5 fw-bold text-dark mb-0">Heymesson Azevêdo</h2>
                                <span class="small text-muted">Autor e Desenvolvedor Full Stack</span>
                            </div>
                        </div>
                        <p class="small text-muted mb-2">
                            O <strong>Sistema SGHA</strong> foi idealizado e construído de ponta a ponta — da modelagem
                            relacional e regras de negócio à interface, API e containerização — como Projeto Integrador (PI)
                            do curso técnico em Análise e Desenvolvimento de Sistemas.
                        </p>
                        <p class="small text-primary fw-semibold mb-0">
                            Code. Learn. Build. Repeat.
                        </p>
                    </div>

                    <div class="col-12 col-lg-5">
                        <div class="d-grid gap-2">
                            <a href="https://github.com/Heymesson-AZ/Sistema-SGHA" target="_blank" rel="noopener noreferrer" class="btn btn-dark">
                                <i class="fab fa-github me-1"></i> Repositório Sistema-SGHA
                            </a>
                            <a href="https://github.com/Heymesson-AZ" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary">
                                <i class="bi bi-person-badge me-1"></i> Perfil github.com/Heymesson-AZ
                            </a>
                            <a href="https://www.linkedin.com/in/heymesson-dev" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary">
                                <i class="fab fa-linkedin me-1"></i> LinkedIn /heymesson-dev
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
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

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/utils.js"></script>
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
