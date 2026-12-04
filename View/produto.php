<!DOCTYPE html>
<html lang="pt-br">

<head>
    <title>Sistema SGHA - Produtos</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/img/favicon.png">
    <link rel="apple-touch-icon" href="assets/img/favicon.png">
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
            <h1><i class="bi bi-box-seam-fill me-2 text-primary"></i>Gerenciamento de Produtos e Estoque</h1>
            <p class="lead">Gerencie produtos, fornecedores, cores e tipos de produto em um só lugar</p>
        </div>

        <div class="card sgha-action-panel border-0">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-lightning-charge me-2"></i>
                <span>Ações de Cadastro e Consulta</span>
            </div>
            <div class="card-body">
                <?php if ($this->temPermissao(['Administrador', 'Administrador Master'])): ?>
                <div class="row justify-content-center g-3 mb-3">
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_verificar_produto">
                            <i class="bi bi-box-seam-fill"></i> Cadastrar Produto
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_cnpj">
                            <i class="bi bi-truck"></i> Cadastrar Fornecedor
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_cor">
                            <i class="bi bi-palette-fill"></i> Cadastrar Cor
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-primary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_tipo_produto">
                            <i class="bi bi-tags-fill"></i> Cadastrar Tipo
                        </button>
                    </div>
                </div>
                <?php endif; ?>

                <div class="row justify-content-center g-3">
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consultar_produto">
                            <i class="bi bi-search"></i> Consultar Produto
                        </button>
                    </div>
                    <?php if ($this->temPermissao(['Administrador', 'Administrador Master'])): ?>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consulta_fornecedor">
                            <i class="bi bi-building-check"></i> Consultar Fornecedor
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consultar_cor">
                            <i class="bi bi-palette"></i> Consultar Cor
                        </button>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3 d-grid">
                        <button class="btn btn-secondary sgha-action-btn" data-bs-toggle="modal" data-bs-target="#modal_consultar_tipo_produto">
                            <i class="bi bi-tag"></i> Consultar Tipo
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Modal de Verificação de Produto -->
        <div class="modal fade sgha-modal" id="modal_verificar_produto" tabindex="-1" aria-labelledby="modalVerificarProdutoLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalVerificarProdutoLabel"><i class="bi bi-box-seam"></i> Verificar Produto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_verificar_produto">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Informe os dados do Produto</legend>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="nome_produto" class="form-label">Nome do Produto *</label>
                                            <input type="text" class="form-control" id="nome_produto" name="nome_produto" placeholder="Digite o nome do produto" required autocomplete="off" />
                                        </div>
                                        <div class="mb-3">
                                            <label for="largura" class="form-label">Largura (m) *</label>
                                            <input type="text" class="form-control" id="largura" name="largura" placeholder="Informe a largura" required autocomplete="off" />
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="tipo_produto_verificar" class="form-label">Tipo do Produto *</label>
                                            <div class="sgha-autocomplete-wrap">
                                                <input type="hidden" id="id_tipo_hidden_verificar" name="id_tipo_produto" value="" />
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control" id="tipo_produto_verificar" placeholder="Ex: Tecido, Plástico" autocomplete="off" required />
                                                    <button type="button" class="btn btn-outline-primary btn-abrir-cadastro-rapido" data-bs-toggle="modal" data-bs-target="#modal_tipo_produto" title="Cadastrar novo tipo"><i class="bi bi-plus-lg"></i></button>
                                                </div>
                                                <div id="resultado_busca_tipo_verificar" class="list-group sgha-autocomplete-list"></div>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label for="cor" class="form-label">Cor *</label>
                                            <div class="sgha-autocomplete-wrap">
                                                <input type="hidden" id="id_cor_hidden" name="id_cor" value="" />
                                                <div class="input-group">
                                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                    <input type="text" class="form-control" id="cor" placeholder="Digite a cor" autocomplete="off" required />
                                                    <button type="button" class="btn btn-outline-primary btn-abrir-cadastro-rapido" data-bs-toggle="modal" data-bs-target="#modal_cor" title="Cadastrar nova cor"><i class="bi bi-plus-lg"></i></button>
                                                </div>
                                                <div id="resultado_busca_cor" class="list-group sgha-autocomplete-list"></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="id_fornecedor_produto_verificar" class="form-label">Fornecedor</label>
                                        <div class="sgha-autocomplete-wrap">
                                            <input type="hidden" id="id_fornecedor_hidden_verificar" name="id_fornecedor" value="" />
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="id_fornecedor_produto_verificar" placeholder="Digite o fornecedor" autocomplete="off" required />
                                            </div>
                                            <div id="resultado_busca_fornecedor_verificar" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="verificar_produto" class="btn btn-success">
                                    <i class="bi bi-check-circle-fill"></i> Verificar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Produto -->
        <div class="modal fade sgha-modal" id="modal_consultar_produto" tabindex="-1" aria-labelledby="modalConsultaProdutoLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultaProdutoLabel"><i class="bi bi-search"></i> Consulta de Produto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="nome_produto_consulta" class="form-label">Nome do Produto</label>
                                        <div class="sgha-autocomplete-wrap">
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="nome_produto_consulta" name="nome_produto"
                                                    placeholder="Nome do produto" autocomplete="off"
                                                    data-sgha-autocomplete="produto_consulta"
                                                    data-sgha-target="#resultado_busca_produto_nome_consulta" />
                                            </div>
                                            <div id="resultado_busca_produto_nome_consulta" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="tipo_produto_consulta" class="form-label">Tipo do Produto</label>
                                        <div class="sgha-autocomplete-wrap">
                                            <input type="hidden" id="id_tipo_hidden_consulta" name="id_tipo_produto" value="" />
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="tipo_produto_consulta" placeholder="Ex: Tecido, Plástico" autocomplete="off" />
                                            </div>
                                            <div id="resultado_busca_tipo_consulta" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="cor_consulta" class="form-label">Cor</label>
                                        <div class="sgha-autocomplete-wrap">
                                            <input type="hidden" id="id_cor_hidden_consulta" name="id_cor" value="" />
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="cor_consulta" placeholder="Digite a cor" autocomplete="off" />
                                            </div>
                                            <div id="resultado_busca_cor_consulta" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="id_fornecedor_produto" class="form-label">Fornecedor</label>
                                        <div class="sgha-autocomplete-wrap">
                                            <input type="hidden" id="id_fornecedor_hidden" name="id_fornecedor" value="" />
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                                <input type="text" class="form-control" id="id_fornecedor_produto" placeholder="Digite o fornecedor" autocomplete="off" />
                                            </div>
                                            <div id="resultado_busca_fornecedor" class="list-group sgha-autocomplete-list"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" id="consultar_produto" name="consultar_produto" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Cadastro de tipo Produto -->
        <div class="modal fade sgha-modal" id="modal_tipo_produto" tabindex="-1" aria-labelledby="modalTipoProdutoLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalTipoProdutoLabel"><i class="bi bi-tags-fill"></i> Novo Tipo de Produto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_tipo_produto_cadastro">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Dados do Tipo de Produto</legend>
                                <div class="mb-2">
                                    <label for="nome_tipo" class="form-label">Nome do Tipo de Produto *</label>
                                    <input type="text"
                                        class="form-control"
                                        id="nome_tipo"
                                        name="nome_tipo"
                                        required
                                        autocomplete="off"
                                        placeholder="Digite o nome do tipo de produto"
                                        pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$"
                                        minlength="3"
                                        maxlength="30"
                                        title="O nome do tipo de produto deve conter entre 3 e 30 caracteres, apenas letras e espaços." />
                                </div>
                            </fieldset>
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="cadastrar_tipo_produto" class="btn btn-success">
                                    <i class="bi bi-check-circle"></i> Cadastrar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Cadastro de Cor -->
        <div class="modal fade sgha-modal" id="modal_cor" tabindex="-1" aria-labelledby="modalCorLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalCorLabel"><i class="bi bi-palette-fill"></i> Nova Cor</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_cor_cadastro">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Dados da Cor</legend>
                                <div class="mb-2">
                                    <label for="nome_cor" class="form-label">Nome da Cor *</label>
                                    <input type="text"
                                        class="form-control"
                                        id="nome_cor"
                                        name="nome_cor"
                                        required
                                        autocomplete="off"
                                        placeholder="Digite o nome da cor"
                                        pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]{3,30}$"
                                        minlength="3"
                                        maxlength="30"
                                        title="O nome da cor deve conter entre 3 e 30 caracteres, apenas letras e espaços." />
                                </div>
                            </fieldset>
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="cadastrar_cor_produto" class="btn btn-success">
                                    <i class="bi bi-check-circle"></i> Cadastrar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Tipo de Produto -->
        <div class="modal fade sgha-modal" id="modal_consultar_tipo_produto" tabindex="-1" aria-labelledby="modalConsultarTipoProdutoLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultarTipoProdutoLabel"><i class="bi bi-search"></i> Consulta de Tipo de Produto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="nome_tipo_produto" class="form-label">Nome do Tipo de Produto</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="nome_tipo_produto" name="nome_tipo_produto"
                                                placeholder="Digite o nome do tipo de produto" autocomplete="off"
                                                pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]+$" title="Somente letras e espaços são permitidos"
                                                data-sgha-autocomplete="tipo_produto"
                                                data-sgha-target="#resultado_busca_tipo_modal_consulta" />
                                        </div>
                                        <div id="resultado_busca_tipo_modal_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                    <div class="invalid-feedback">Informe o nome do tipo de produto.</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" name="consultar_tipo_produto" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Cor -->
        <div class="modal fade sgha-modal" id="modal_consultar_cor" tabindex="-1" aria-labelledby="modalConsultarCorLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultarCorLabel"><i class="bi bi-search"></i> Consulta de Cor</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="nome_cor_consulta" class="form-label">Nome da Cor</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="nome_cor_consulta" name="nome_cor"
                                                placeholder="Digite o nome da cor" autocomplete="off"
                                                pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s]+$" title="Somente letras e espaços são permitidos"
                                                data-sgha-autocomplete="cor_produto"
                                                data-sgha-target="#resultado_busca_cor_modal_consulta" />
                                        </div>
                                        <div id="resultado_busca_cor_modal_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                    <div class="invalid-feedback">Informe o nome da cor.</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" name="consultar_cor_produto" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de Fornecedor -->
        <div class="modal fade sgha-modal" id="modal_consulta_fornecedor" tabindex="-1" aria-labelledby="modalConsultaFornecedorLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalConsultaFornecedorLabel"><i class="bi bi-search"></i> Consulta de Fornecedor</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label for="razao_social_consulta" class="form-label">Razão Social</label>
                                    <div class="sgha-autocomplete-wrap">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="razao_social_consulta" name="razao_social"
                                                placeholder="Digite a razão social ou CNPJ" autocomplete="off"
                                                data-sgha-autocomplete="buscar_fornecedor"
                                                data-sgha-target="#resultado_busca_fornecedor_modal_consulta" />
                                        </div>
                                        <div id="resultado_busca_fornecedor_modal_consulta" class="list-group sgha-autocomplete-list"></div>
                                    </div>
                                    <div class="invalid-feedback">Informe a razão social.</div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    <i class="bi bi-x-circle me-1"></i> Fechar
                                </button>
                                <button type="submit" id="consultar_fornecedor" name="consultar_fornecedor" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Consultar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Consulta de CNPJ -->
        <div class="modal fade sgha-modal" id="modal_cnpj" tabindex="-1" aria-labelledby="modalCnpjLabel" aria-hidden="true">
            <div class="modal-dialog modal-default modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header sgha-modal-header--primary">
                        <h5 class="modal-title" id="modalCnpjLabel"><i class="bi bi-truck"></i> Consultar CNPJ do Fornecedor</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <form action="index.php" method="POST" id="formulario_consulta_cnpj">
                            <fieldset class="border p-3 mb-3">
                                <legend class="float-none w-auto px-2">Informe o CNPJ</legend>
                                <div class="mb-2">
                                    <label for="cnpj_consulta" class="form-label">CNPJ *</label>
                                    <input type="text" class="form-control cnpj" id="cnpj_consulta" name="cnpj_consulta" placeholder="00.000.000/0000-00" required autocomplete="off" pattern="\d{2}\.\d{3}\.\d{3}/\d{4}-\d{2}" title="Formato esperado: XX.XXX.XXX/XXXX-XX" />
                                    <div class="invalid-feedback">Informe um CNPJ válido.</div>
                                </div>
                            </fieldset>
                            <div class="modal-footer">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-counterclockwise"></i> Limpar
                                </button>
                                <button type="submit" name="verificar_cnpj" class="btn btn-success">
                                    <i class="bi bi-check-circle-fill"></i> Verificar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            <?php
            if (isset($_SESSION['cnpj_cadastro'])) {
                $this->modal_CadastroFornecedor($_SESSION['cnpj_cadastro']);
                unset($_SESSION['cnpj_cadastro']);
            }
            ?>
        </div>
        <div class="container-fluid">
            <?php
            if (isset($_SESSION['produto_cadastro'])) {
                $this->modal_CadastroProduto($_SESSION['produto_cadastro']);
                unset($_SESSION['produto_cadastro']);
            }
            ?>
        </div>
        <?php
        // Mantém a última consulta ativa (fornecedor, produto, cor ou tipo) após ações na página
        if (empty($fornecedor) && empty($produto) && empty($cores) && empty($tiposProduto)) {
            $consultaRestaurada = $this->restaurarConsultaAtiva('produto');
            if (!empty($consultaRestaurada['fornecedor'])) {
                $fornecedor = $consultaRestaurada['fornecedor'];
            }
            if (!empty($consultaRestaurada['produto'])) {
                $produto = $consultaRestaurada['produto'];
            }
            if (!empty($consultaRestaurada['cores'])) {
                $cores = $consultaRestaurada['cores'];
            }
            if (!empty($consultaRestaurada['tiposProduto'])) {
                $tiposProduto = $consultaRestaurada['tiposProduto'];
            }
        }
        ?>
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12">
                    <?php
                    if (!empty($fornecedor)) {
                        $this->tabelaConsultarFornecedor($fornecedor);
                    }
                    ?>
                </div>
            </div>
        </div>
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-xl-11">
                    <?php if (isset($produto)) {
                        $this->tabelaConsultarProduto($produto);
                    }
                    ?>
                </div>
            </div>
        </div>
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-8">
                    <?php if (isset($cores)) {
                        $this->tabelaConsultaCor($cores);
                    }
                    ?>
                </div>
            </div>
        </div>
        <div class="container-fluid px-0 sgha-results-section">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-8">
                    <?php if (isset($tiposProduto)) {
                        $this->tabelaConsultaTipoProduto($tiposProduto);
                    }
                    ?>
                </div>
            </div>
        </div>
        <?php
        // fornecedor
        if (!empty($fornecedor) && is_array($fornecedor)) {
            foreach ($fornecedor as $key => $valor) {
                $this->modal_AlterarFornecedor(
                    $valor->id_fornecedor,
                    $valor->razao_social,
                    $valor->cnpj_fornecedor,
                    $valor->email,
                    $valor->telefones,
                );
                $this->modalExcluirFornecedor(
                    $valor->id_fornecedor,
                    $valor->razao_social
                );
            }
            $this->modalDetalhesFornecedor($fornecedor);
        }
        // produto
        if (!empty($produto) && is_array($produto)) {
            foreach ($produto as $key => $valor) {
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
                    $valor->id_fornecedor,
                );
                $this->modalExcluirProduto(
                    $valor->id_produto,
                    $valor->nome_produto
                );
            }
            $this->modalDetalhesProduto($produto);
        }

        if (!empty($cores) && is_array($cores)) {
            foreach ($cores as $key => $valor) {
                $this->modalAlterarCor(
                    $valor->id_cor,
                    $valor->nome_cor
                );
                $this->modalExcluirCor(
                    $valor->id_cor,
                    $valor->nome_cor
                );
            }
        }

        if (!empty($tiposProduto) && is_array($tiposProduto)) {
            foreach ($tiposProduto as $key => $valor) {
                $this->modalAlterarTipoProduto(
                    $valor->id_tipo_produto,
                    $valor->nome_tipo
                );
                $this->modalExcluirTipoProduto(
                    $valor->id_tipo_produto,
                    $valor->nome_tipo
                );
            }
        }
        ?>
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
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

    <script src="assets/js/utils.js"></script>
    <script src="assets/js/produto.js"></script>
    <script src="assets/js/fornecedor.js"></script>
    <script src="assets/js/notificacao.js"></script>
</body>

</html>
