<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Usuários</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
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
            <h1><i class="bi bi-person-gear me-2 text-primary"></i>Gerenciamento de Usuários</h1>
            <p class="lead">Utilize as opções abaixo para gerenciar usuários e perfis de acesso</p>
        </div>

        <div class="card sgha-action-panel border-0">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-lightning-charge me-2"></i>
                <span>Ações de Usuários e Perfis</span>
            </div>
            <div class="card-body">
                <div class="row justify-content-center g-3">
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_cpf">
                            <i class="bi bi-person-plus-fill"></i> Cadastrar Usuário
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_perfil">
                            <i class="bi bi-shield-plus"></i> Cadastrar Perfil
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#consultar_perfil">
                            <i class="bi bi-shield-check"></i> Consultar Perfil
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#consultar_usuario">
                            <i class="bi bi-people"></i> Consultar Usuário
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de verificar o CPF do Usuário -->
        <div class="modal fade sgha-modal" id="modal_cpf" tabindex="-1" aria-labelledby="modalCpfLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <!-- Cabeçalho -->
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalCpfLabel"><i class="bi bi-person-vcard"></i> Consultar CPF</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>

                    <!-- Corpo -->
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_consulta_cpf">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Informe o CPF</legend>

                                <div class="mb-2">
                                    <label for="cpf_consulta" class="form-label">CPF *</label>
                                    <input type="text" class="form-control" id="cpf_consulta" name="cpf_consulta"
                                        required autocomplete="off" placeholder="000.000.000-00"
                                        pattern="\d{3}\.\d{3}\.\d{3}-\d{2}"
                                        title="Formato esperado: XXX.XXX.XXX-XX" />
                                </div>
                            </fieldset>
                            <!-- Rodapé com botões -->
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="verificar_cpf" class="btn btn-success">
                                    <i class="bi bi-check-circle-fill"></i> Verificar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de cadastro de perfil de Usuário -->
        <div class="modal fade sgha-modal" id="modal_perfil" tabindex="-1" aria-labelledby="modalPerfilLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalPerfilLabel"><i class="bi bi-shield-plus"></i> Novo Perfil</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_perfil_cadastro">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Dados do Perfil</legend>
                                <div class="mb-2">
                                    <label for="nome_perfil" class="form-label">Nome do Perfil *</label>
                                    <input type="text"
                                        class="form-control"
                                        id="nome_perfil"
                                        name="nome_perfil"
                                        required
                                        autocomplete="off"
                                        placeholder="Digite o nome do perfil"
                                        pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$"
                                        minlength="3"
                                        maxlength="30"
                                        title="O nome do perfil deve conter entre 3 e 30 caracteres, apenas letras e espaços." />
                                </div>
                            </fieldset>
                            <!-- Rodapé com botões -->
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="cadastrar_perfil" class="btn btn-success">
                                    <i class="bi bi-check-circle"></i> Cadastrar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Perfil de Usuário -->
        <div class="modal fade sgha-modal" id="consultar_perfil" tabindex="-1" aria-labelledby="consultarPerfilLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="consultarPerfilLabel"><i class="bi bi-search"></i> Consulta de Perfil</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Formulário de Consulta -->
                        <form action="index.php" method="post">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="nome_perfil_consulta" class="form-label">Nome do Perfil</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="nome_perfil_consulta" name="nome_perfil"
                                                placeholder="Digite o nome do perfil" autocomplete="off"
                                                data-sgha-autocomplete="buscar_perfil_dinamico"
                                                data-sgha-target="#resultado_busca_perfil_consulta" />
                                        </div>
                                        <div id="resultado_busca_perfil_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" name="consultar_perfil" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Usuário -->
        <div class="modal fade sgha-modal" id="consultar_usuario" tabindex="-1" aria-labelledby="consultarUsuarioLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="consultarUsuarioLabel"><i class="bi bi-search"></i> Consulta de Usuário</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Formulário de Consulta -->
                        <form action="index.php" method="post">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="nome_usuario_consulta" class="form-label">Nome do Usuário</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="nome_usuario_consulta" name="nome_usuario_consulta"
                                                placeholder="Digite o nome ou e-mail" autocomplete="off"
                                                data-sgha-autocomplete="buscar_usuario_dinamico"
                                                data-sgha-target="#resultado_busca_usuario_consulta" />
                                        </div>
                                        <div id="resultado_busca_usuario_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <?php $this->select_perfilUsuarioConsulta(); ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" name="consultar_usuario" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Cadastro de Usuário -->
        <div class="container-fluid">
            <?php
            if (isset($_SESSION['cpf_cadastro'])) {
                $this->modal_cadastroUsuario($_SESSION['cpf_cadastro']);
                unset($_SESSION['cpf_cadastro']);
            }
            ?>
        </div>
        <?php
        // Mantém a última consulta ativa (usuários ou perfis) após ações (alterar, trocar senha, excluir, cadastrar)
        if (empty($resultado) && empty($perfil)) {
            $consultaRestaurada = $this->restaurarConsultaAtiva('usuario');
            if (!empty($consultaRestaurada['resultado'])) {
                $resultado = $consultaRestaurada['resultado'];
            }
            if (!empty($consultaRestaurada['perfil'])) {
                $perfil = $consultaRestaurada['perfil'];
            }
        }
        ?>
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-xl-11">
                    <?php
                    if (!empty($resultado)) {
                        $this->tabelaConsultaUsuario($resultado);
                    }
                    ?>
                </div>
            </div>
            <div class="row justify-content-center mt-4">
                <div class="col-12 col-lg-8">
                    <?php
                    if (!empty($perfil)) {
                        $this->tabelaConsultaPerfil($perfil);
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
        // Modal de Alteração, Exclusão e Alterar Senha de Usuário
        if (!empty($resultado) && is_array($resultado)) {
            foreach ($resultado as $key => $valor) {
                $this->modal_AlterarUsuario(
                    $valor->id_usuario,
                    $valor->nome_usuario,
                    $valor->email,
                    $valor->id_perfil,
                    $valor->cpf,
                    $valor->telefone
                );
                $this->modalExcluirUsuario(
                    $valor->id_usuario,
                    $valor->nome_usuario
                );
                $this->modalAlterarSenha(
                    $valor->id_usuario,
                    $valor->nome_usuario
                );
            }
        }
        if (!empty($perfil) && is_array($perfil)) {
            foreach ($perfil as $key => $valor) {
                $this->modalAlterarPerfil(
                    $valor->id_perfil,
                    $valor->perfil_usuario
                );
                $this->modalExcluirPerfil(
                    $valor->id_perfil,
                    $valor->perfil_usuario
                );
            }
        }
        ?>
    </main>

    <?php $this->modalCalendario(); ?>

    <!-- Footer -->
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

    <!-- Utilitários globais de UI e máscaras -->
    <script src="assets/js/utils.js"></script>
    <script src="assets/js/usuario.js"></script>
    <!-- ajax de produtos com baixo estoque-->
    <script src="assets/js/notificacao.js"></script>
    <!-- validação de senha -->
    <script src="assets/js/validacaoSenha.js"></script>
</body>

</html>
