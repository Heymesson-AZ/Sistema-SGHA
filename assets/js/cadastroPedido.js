// ============================================================================
// SCRIPT DE CADASTRO E CONSULTA DE PEDIDOS
// Utiliza mostrarAlerta(), formatarMoeda(), debounce(), ativarSpinner(),
// desativarSpinner() e createHiddenInput() centralizados em assets/js/utils.js.
// ============================================================================

document.addEventListener("DOMContentLoaded", function () {
    // ===========================
    // VARIÁVEIS GLOBAIS
    // ===========================
    let valorTotal = 0;
    let valorFrete = 0;
    let produtoSelecionado = null;
    const DEBOUNCE_DELAY = 250;

    // ===========================
    // SELETORES DO DOM - MODAL DE CADASTRO DE PEDIDO
    // ===========================
    const inputCliente = document.getElementById("cliente_pedido");
    const resultadoCliente = document.getElementById("resultado_busca_cliente");
    const inputProduto = document.getElementById("produto_pedido");
    const inputQuantidade = document.getElementById("quantidade");
    const resultadoProduto = document.getElementById("resultado_busca_produto");
    const tbody = document.getElementById("tbody_lista_pedido");
    const btnSalvar = document.getElementById("salvar_pedido");
    const btnAdicionar = document.getElementById("adicionar_produto");
    const freteEl = document.getElementById("frete");
    const selectPagamento = document.querySelector("#modal_pedido select[name='id_forma_pagamento']");

    // ===========================
    // SELETORES DO DOM - MODAL DE CONSULTA DE PEDIDO
    // ===========================
    const inputClienteConsulta = document.getElementById("cliente_pedido_consulta");
    const resultadoClienteConsulta = document.getElementById("resultado_busca_cliente_consulta");

    // ===========================
    // BUSCA DINÂMICA (AJAX COM CACHE E ABORTCONTROLLER)
    // ===========================
    function buscarCliente(termo, resultadoElemento, inputElemento) {
        if (!termo) {
            if (resultadoElemento) resultadoElemento.innerHTML = "";
            return;
        }
        ativarSpinner(inputElemento);
        const grupoAbort = `pedido_cliente_${inputElemento?.id || "geral"}`;
        window.SGHA.fetchComCacheEAbort(grupoAbort, "index.php", {
            body: `cliente_pedido=${encodeURIComponent(termo)}`,
            ttlMs: 25000,
        })
            .then((data) => {
                if (resultadoElemento) resultadoElemento.innerHTML = data;
            })
            .catch((err) => {
                if (err && err.name === "AbortError") return;
                mostrarAlerta("Erro ao buscar cliente.");
            })
            .finally(() => desativarSpinner(inputElemento));
    }

    function buscarProduto(termo) {
        if (!termo) {
            if (resultadoProduto) resultadoProduto.innerHTML = "";
            document.getElementById("id_produto_hidden")?.remove();
            produtoSelecionado = null;
            return;
        }
        ativarSpinner(inputProduto);
        window.SGHA.fetchComCacheEAbort("pedido_produto_cadastro", "index.php", {
            body: `produto_pedido=${encodeURIComponent(termo)}`,
            ttlMs: 20000,
        })
            .then((data) => {
                if (resultadoProduto) resultadoProduto.innerHTML = data;
            })
            .catch((err) => {
                if (err && err.name === "AbortError") return;
                mostrarAlerta("Erro ao buscar produto.");
            })
            .finally(() => desativarSpinner(inputProduto));
    }

    const buscarClienteCadastroDebounced = debounce((termo) => buscarCliente(termo, resultadoCliente, inputCliente), DEBOUNCE_DELAY);
    const buscarClienteConsultaDebounced = debounce((termo) => buscarCliente(termo, resultadoClienteConsulta, inputClienteConsulta), DEBOUNCE_DELAY);
    const buscarProdutoDebounced = debounce((termo) => buscarProduto(termo), DEBOUNCE_DELAY);

    // ===========================
    // LISTENERS - MODAL CADASTRO DE PEDIDO
    // ===========================
    if (inputCliente) {
        inputCliente.addEventListener("input", (e) => {
            const termo = e.target.value.trim();
            if (!termo) {
                document.getElementById("id_cliente_hidden")?.remove();
                verificarLimiteCredito();
            }
            buscarClienteCadastroDebounced(termo);
        });
    }

    if (resultadoCliente) {
        resultadoCliente.addEventListener("click", function (e) {
            const clienteItem = e.target.closest(".cliente-item");
            if (!clienteItem) return;
            if (inputCliente) inputCliente.value = (clienteItem.dataset.nome || clienteItem.textContent).trim();
            let hiddenIdCliente = document.getElementById("id_cliente_hidden");
            if (!hiddenIdCliente) {
                hiddenIdCliente = createHiddenInput("id_cliente", clienteItem.dataset.id, inputCliente?.parentElement);
                hiddenIdCliente.id = "id_cliente_hidden";
            } else {
                hiddenIdCliente.value = clienteItem.dataset.id;
            }
            this.innerHTML = "";
            verificarLimiteCredito();
        });
    }

    // ===============================================
    // LISTENERS - MODAL DE CONSULTA DE PEDIDO
    // ===============================================
    if (inputClienteConsulta) {
        inputClienteConsulta.addEventListener("input", (e) => {
            const termo = e.target.value.trim();
            // Limpa o ID se o campo for apagado
            if (!termo) {
                document.getElementById("id_cliente_consulta_hidden")?.remove();
            }
            buscarClienteConsultaDebounced(termo);
        });
    }

    if (resultadoClienteConsulta) {
        resultadoClienteConsulta.addEventListener("click", function (e) {
            const clienteItem = e.target.closest(".cliente-item");
            if (!clienteItem) return;

            // Preenche o input com o nome do cliente
            if (inputClienteConsulta) inputClienteConsulta.value = (clienteItem.dataset.nome || clienteItem.textContent).trim();

            // Procura por um input hidden existente ou cria um novo
            let hiddenIdCliente = document.getElementById("id_cliente_consulta_hidden");
            if (!hiddenIdCliente) {
                const formConsulta = document.getElementById("formulario_consulta_pedido");
                // IMPORTANTE: O 'name' deve ser 'id_cliente' para o formulário de consulta enviar o parâmetro correto
                hiddenIdCliente = createHiddenInput("id_cliente", clienteItem.dataset.id, formConsulta);
                hiddenIdCliente.id = "id_cliente_consulta_hidden";
            } else {
                // Define o valor do ID do cliente
                hiddenIdCliente.value = clienteItem.dataset.id;
            }

            // Limpa os resultados da busca
            this.innerHTML = "";
        });
    }

    // ===========================
    // ATUALIZAÇÕES DE TOTAIS E BOTÕES
    // ===========================
    function atualizarValorTotalComFrete() {
        const total = valorTotal + valorFrete;
        const totalEl = document.getElementById("valor_total");
        if (totalEl) totalEl.value = formatarMoeda(total);
        verificarLimiteCredito();
    }

    function recalcularTotaisAPartirDaTabela() {
        valorTotal = 0;
        if (!tbody) return;
        tbody.querySelectorAll("tr").forEach((tr) => {
            const hiddenTotal = tr.querySelector("input[name='totalValor_produto']");
            if (hiddenTotal) {
                valorTotal += parseFloat(hiddenTotal.value) || 0;
            }
        });
        atualizarValorTotalComFrete();
    }

    function verificarBotaoSalvar() {
        if (!btnSalvar) return;
        const idCliente = document.getElementById("id_cliente_hidden")?.value;
        const idPagamento = selectPagamento?.value;
        const possuiProdutos = (tbody?.querySelectorAll("tr").length || 0) > 0;
        btnSalvar.disabled = !(idCliente && idPagamento && possuiProdutos);
    }

    function verificarLimiteCredito() {
        const idCliente = document.getElementById("id_cliente_hidden")?.value;
        const total = Number(valorTotal.toFixed(2));
        if (!idCliente || total <= 0) {
            verificarBotaoSalvar();
            return;
        }
        fetch("index.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `verificar_limite=1&id_cliente=${idCliente}&valor_total=${total}`,
        })
            .then((res) => res.text())
            .then((resdata) => {
                let limiteExcedido = false;
                if (resdata.trim()) {
                    try {
                        const json = JSON.parse(resdata);
                        if (json.status === false) {
                            limiteExcedido = true;
                            if (btnSalvar) btnSalvar.disabled = true;
                            mostrarAlerta(
                                `⚠️ Limite de crédito excedido!<br><strong>Limite:</strong> R$ ${parseFloat(json.limite_credito).toFixed(2).replace(".", ",")}<br><strong>Pedido:</strong> R$ ${total.toFixed(2).replace(".", ",")}`,
                                "danger",
                                6000
                            );
                        }
                    } catch (e) { /* resposta não JSON ignorada */ }
                }
                if (!limiteExcedido) {
                    verificarBotaoSalvar();
                }
            })
            .catch(() => {
                if (btnSalvar) btnSalvar.disabled = true;
                mostrarAlerta("Erro ao verificar limite de crédito!", "danger");
            });
    }

    if (inputProduto) {
        inputProduto.addEventListener("input", (e) => {
            buscarProdutoDebounced(e.target.value.trim());
        });
    }

    if (resultadoProduto) {
        resultadoProduto.addEventListener("click", function (e) {
            const produtoItem = e.target.closest(".produto-item");
            if (!produtoItem) return;
            const { id, nome, cor, largura, valorvenda, quantidade } = produtoItem.dataset;
            if (inputProduto) {
                let displayText = nome;
                if (cor && cor !== "null") displayText += ` - Cor: ${cor}`;
                if (largura && largura !== "null") displayText += ` - Largura: ${largura}m`;
                if (quantidade && quantidade !== "null") displayText += ` - Estoque: ${quantidade} m`;
                inputProduto.value = displayText;
            }
            let hiddenIdProduto = document.getElementById("id_produto_hidden");
            if (!hiddenIdProduto) {
                hiddenIdProduto = createHiddenInput("", id, inputProduto?.parentElement);
                hiddenIdProduto.id = "id_produto_hidden";
            } else {
                hiddenIdProduto.value = id;
            }
            produtoSelecionado = {
                id,
                nome,
                cor: cor || "",
                largura: largura || "",
                valorVenda: parseFloat(valorvenda) || 0,
                quantidade: parseFloat(quantidade) || 0,
            };
            this.innerHTML = "";
        });
    }

    // ===========================
    // ADICIONAR PRODUTO NA TABELA
    // ===========================
    if (btnAdicionar) {
        btnAdicionar.addEventListener("click", function () {
            const idProduto = document.getElementById("id_produto_hidden")?.value;
            const qtdStr = inputQuantidade?.value.replace(",", ".") || "0";
            const qtd = parseFloat(qtdStr);

            if (!produtoSelecionado || !idProduto || isNaN(qtd) || qtd <= 0) {
                return mostrarAlerta("Selecione um produto e uma quantidade válida!", "warning");
            }
            if (!tbody || tbody.querySelector(`tr[data-id-produto="${idProduto}"]`)) {
                return mostrarAlerta("Produto já adicionado! Altere a quantidade na tabela.", "warning");
            }

            fetch("index.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: `verificar_quantidade=1&id_produto=${idProduto}&quantidade=${qtd}`,
            })
                .then((res) => res.text())
                .then((data) => {
                    if (data.includes("erro_quantidade")) {
                        mostrarAlerta("Quantidade insuficiente em estoque!", "warning");
                        if (inputQuantidade) inputQuantidade.value = "";
                        return;
                    }

                    const valorUnitario = produtoSelecionado.valorVenda;
                    const valorLinha = valorUnitario * qtd;
                    const tr = tbody.insertRow();
                    tr.dataset.idProduto = idProduto;

                    tr.insertCell(0).textContent = produtoSelecionado.nome;
                    tr.insertCell(1).textContent = produtoSelecionado.cor || "-";
                    tr.insertCell(2).textContent = produtoSelecionado.largura || "-";
                    const cellQtd = tr.insertCell(3);
                    const inputQtdNaTabela = document.createElement("input");
                    inputQtdNaTabela.type = "text";
                    inputQtdNaTabela.className = "form-control form-control-sm text-center quantidade-item";
                    inputQtdNaTabela.value = String(qtd).replace(".", ",");
                    inputQtdNaTabela.dataset.valorAnterior = String(qtd).replace(".", ",");
                    cellQtd.appendChild(inputQtdNaTabela);
                    tr.insertCell(4).textContent = formatarMoeda(valorUnitario);
                    tr.insertCell(5).textContent = formatarMoeda(valorLinha);
                    const cellBtn = tr.insertCell(6);
                    const btnRemover = document.createElement("button");
                    btnRemover.type = "button";
                    btnRemover.className = "btn btn-outline-danger btn-sm btn-remover-item";
                    btnRemover.title = "Remover produto";
                    btnRemover.innerHTML = '<i class="bi bi-trash"></i>';
                    cellBtn.appendChild(btnRemover);

                    createHiddenInput("valor_unitario", valorUnitario.toFixed(2), tr);
                    createHiddenInput("totalValor_produto", valorLinha.toFixed(2), tr);

                    recalcularTotaisAPartirDaTabela();

                    if (inputProduto) inputProduto.value = "";
                    if (inputQuantidade) inputQuantidade.value = "";
                    document.getElementById("id_produto_hidden")?.remove();
                    if (resultadoProduto) resultadoProduto.innerHTML = "";
                    produtoSelecionado = null;
                })
                .catch(() => mostrarAlerta("Erro ao verificar estoque!", "danger"));
        });
    }

    // ===========================================
    // CONTROLE DA TABELA DE PRODUTOS (com debounce de estoque)
    // ===========================================
    if (tbody) {
        tbody.addEventListener("focusin", (e) => {
            const input = e.target.closest(".quantidade-item");
            if (input) input.dataset.valorAnterior = input.value;
        });

        // Debounce evita múltiplas requisições de estoque enquanto o usuário digita decimais
        const validarQuantidadeTabela = debounce((input) => {
            const tr = input.closest("tr");
            if (!tr) return;

            const idProduto = tr.dataset.idProduto;
            const novaQtd = parseFloat(input.value.replace(",", "."));
            const valorUnitario = parseFloat(tr.querySelector("input[name='valor_unitario']")?.value) || 0;
            const hiddenTotal = tr.querySelector("input[name='totalValor_produto']");
            const cellTotal = tr.cells[5];

            if (!idProduto || isNaN(novaQtd) || novaQtd <= 0) {
                if (cellTotal) cellTotal.textContent = formatarMoeda(0);
                if (hiddenTotal) hiddenTotal.value = "0.00";
                recalcularTotaisAPartirDaTabela();
                return;
            }

            fetch("index.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: `verificar_quantidade=1&id_produto=${idProduto}&quantidade=${novaQtd}`,
            })
                .then((res) => res.text())
                .then((data) => {
                    if (data.includes("erro_quantidade")) {
                        mostrarAlerta("Estoque insuficiente!", "warning");
                        input.value = "";
                        if (cellTotal) cellTotal.textContent = formatarMoeda(0);
                        if (hiddenTotal) hiddenTotal.value = "0.00";
                        recalcularTotaisAPartirDaTabela();
                        return;
                    }
                    const novoSubtotal = valorUnitario * novaQtd;
                    if (cellTotal) cellTotal.textContent = formatarMoeda(novoSubtotal);
                    if (hiddenTotal) hiddenTotal.value = novoSubtotal.toFixed(2);
                    recalcularTotaisAPartirDaTabela();
                    input.dataset.valorAnterior = input.value;
                })
                .catch(() => {
                    mostrarAlerta("Erro ao verificar estoque!", "danger");
                    input.value = input.dataset.valorAnterior;
                });
        }, 350);

        tbody.addEventListener("input", (e) => {
            const input = e.target.closest(".quantidade-item");
            if (!input) return;
            validarQuantidadeTabela(input);
        });

        tbody.addEventListener("click", (e) => {
            const btn = e.target.closest(".btn-remover-item");
            if (!btn) return;
            btn.closest("tr")?.remove();
            recalcularTotaisAPartirDaTabela();
        });
    }

    // ===========================
    // LISTENERS DIVERSOS
    // ===========================
    if (selectPagamento) {
        selectPagamento.addEventListener("change", verificarBotaoSalvar);
    }
    if (freteEl) {
        freteEl.addEventListener("input", (e) => {
            let somenteNumeros = e.target.value.replace(/\D/g, "");
            let valor = parseFloat(somenteNumeros) / 100;
            valorFrete = isNaN(valor) ? 0 : valor;
            e.target.value = formatarMoeda(valorFrete);
            atualizarValorTotalComFrete();
        });
    }
    document.getElementById("limpar_pedido")?.addEventListener("click", () => {
        if (inputCliente) inputCliente.value = "";
        document.getElementById("id_cliente_hidden")?.remove();
        if (resultadoCliente) resultadoCliente.innerHTML = "";
        if (inputProduto) inputProduto.value = "";
        if (inputQuantidade) inputQuantidade.value = "";
        document.getElementById("id_produto_hidden")?.remove();
        if (resultadoProduto) resultadoProduto.innerHTML = "";
        if (tbody) tbody.innerHTML = "";
        if (freteEl) freteEl.value = "";
        if (selectPagamento) selectPagamento.value = "";
        valorTotal = 0;
        valorFrete = 0;
        produtoSelecionado = null;
        recalcularTotaisAPartirDaTabela();
    });

    // ===========================
    // SALVAR PEDIDO
    // ===========================
    if (btnSalvar) {
        btnSalvar.addEventListener("click", function (e) {
            e.preventDefault();
            if (this.disabled) return;

            const idCliente = document.getElementById("id_cliente_hidden")?.value;
            const idPagamento = selectPagamento?.value;
            if (!idCliente || !idPagamento || (tbody?.querySelectorAll("tr").length || 0) === 0) {
                return mostrarAlerta("Preencha cliente, forma de pagamento e adicione produtos!", "warning");
            }

            const form = document.createElement("form");
            form.method = "POST";
            form.action = "index.php";

            const total = (valorTotal + valorFrete).toFixed(2);
            const frete = valorFrete.toFixed(2);
            const origem = document.getElementById("origem")?.value || "";

            form.innerHTML = `
                <input type="hidden" name="salvar_pedido" value="1">
                <input type="hidden" name="id_cliente" value="${idCliente}">
                <input type="hidden" name="status_pedido" value="Pendente">
                <input type="hidden" name="valor_total" value="${total}">
                <input type="hidden" name="id_forma_pagamento" value="${idPagamento}">
                <input type="hidden" name="origem" value="${origem}">
                <input type="hidden" name="valor_frete" value="${frete}">
            `;

            tbody.querySelectorAll("tr").forEach((tr, i) => {
                const idProduto = tr.dataset.idProduto;
                const quantidade = tr.querySelector("input.quantidade-item")?.value.replace(",", ".") || 0;
                const valorUnitario = tr.querySelector("input[name='valor_unitario']")?.value || 0;
                const totalValorProduto = tr.querySelector("input[name='totalValor_produto']")?.value || 0;

                form.innerHTML += `
                    <input type="hidden" name="itens[${i}][id_produto]" value="${idProduto}">
                    <input type="hidden" name="itens[${i}][quantidade]" value="${quantidade}">
                    <input type="hidden" name="itens[${i}][valor_unitario]" value="${valorUnitario}">
                    <input type="hidden" name="itens[${i}][totalValor_produto]" value="${totalValorProduto}">
                `;
            });
            document.body.appendChild(form);
            form.submit();
            form.remove();
        });
    }
    verificarBotaoSalvar();
});
