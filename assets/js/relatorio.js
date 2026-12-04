// ============================================================================
// SCRIPT DA PÁGINA DE RELATÓRIOS GERENCIAIS
// Utiliza mostrarAlerta(), debounce(), ativarSpinner() e desativarSpinner()
// centralizados em assets/js/utils.js.
// ============================================================================

$(document).ready(function () {
  // Máscara para o campo de limite/margem
  $("#limite_margem").mask("000.00", { reverse: true });

  /**
   * Função genérica otimizada (com debounce e delegação de eventos) para buscas
   * dinâmicas de produto e fornecedor nos cartões de relatório.
   */
  function configurarBuscaDinamica({
    inputId,
    hiddenId,
    resultadoId,
    campoPost,
    itemClass,
    alertaMensagem,
    erroMensagem,
  }) {
    const input = document.getElementById(inputId);
    const hidden = document.getElementById(hiddenId);
    const resultado = document.getElementById(resultadoId);
    if (!input || !hidden || !resultado) return;

    const grupoAbort = `relatorio_${campoPost}_${inputId}`;
    const executarBusca = debounce((termo) => {
      if (!termo) {
        resultado.innerHTML = "";
        return;
      }
      ativarSpinner(input);
      window.SGHA.fetchComCacheEAbort(grupoAbort, "index.php", {
        body: `${campoPost}=${encodeURIComponent(termo)}`,
        ttlMs: 25000,
      })
        .then((data) => {
          resultado.innerHTML = data;
        })
        .catch((err) => {
          if (err && err.name === "AbortError") return;
          mostrarAlerta(erroMensagem);
        })
        .finally(() => desativarSpinner(input));
    }, 250);

    input.addEventListener("input", () => {
      hidden.value = "";
      executarBusca(input.value.trim());
    });

    // Delegação de clique nos resultados retornados via AJAX
    resultado.addEventListener("click", (e) => {
      const item = e.target.closest(`.${itemClass}`);
      if (!item) return;
      input.value = item.dataset.nome;
      hidden.value = item.dataset.id;
      resultado.innerHTML = "";
    });

    // Impede envio com texto digitado sem seleção válida da lista
    const formPai = input.closest("form");
    if (formPai) {
      formPai.addEventListener("submit", (e) => {
        if (input.value.trim() !== "" && !hidden.value) {
          e.preventDefault();
          mostrarAlerta(alertaMensagem, "warning");
        }
      });
    }
  }

  // === Busca de produto (Custo Total) ===
  configurarBuscaDinamica({
    inputId: "produto_custo",
    hiddenId: "id_produto_hidden",
    resultadoId: "resultado_busca_produto",
    campoPost: "produto_custo",
    itemClass: "produto-item",
    alertaMensagem: "Por favor, selecione um produto da lista.",
    erroMensagem: "Erro ao buscar produto.",
  });

  // === Busca de produto (Margem Baixa) ===
  configurarBuscaDinamica({
    inputId: "produto_margem",
    hiddenId: "id_produto_margem_hidden",
    resultadoId: "resultado_busca_produto_margem",
    campoPost: "produto_margem",
    itemClass: "produto-item",
    alertaMensagem: "Por favor, selecione um produto da lista (margem).",
    erroMensagem: "Erro ao buscar produto.",
  });

  // === Busca de produto (Variação de Vendas por Produto) ===
  configurarBuscaDinamica({
    inputId: "produto_venda",
    hiddenId: "id_produto_hidden_venda",
    resultadoId: "resultado_busca_produto_venda",
    campoPost: "produto_venda",
    itemClass: "produto-item",
    alertaMensagem: "Por favor, selecione um produto da lista (venda).",
    erroMensagem: "Erro ao buscar produto.",
  });

  // === Busca de fornecedor ===
  configurarBuscaDinamica({
    inputId: "id_fornecedor_produto",
    hiddenId: "id_fornecedor_hidden",
    resultadoId: "resultado_busca_fornecedor",
    campoPost: "buscar_fornecedor",
    itemClass: "fornecedor-item",
    alertaMensagem: "Por favor, selecione um fornecedor da lista.",
    erroMensagem: "Erro ao buscar fornecedor.",
  });

  // ==========================================================
  // NOVA SEÇÃO: BUSCA DE CLIENTE NO RELATÓRIO DE PEDIDOS POR CLIENTE
  // ==========================================================
  const inputClienteConsulta = document.getElementById("cliente_pedido_consulta");
  const resultadoClienteConsulta = document.getElementById("resultado_busca_cliente_consulta");
  const formConsulta = document.getElementById("formulario_consulta_pedido");

  const buscarClienteDebounced = debounce((termo) => {
    if (!termo) {
      if (resultadoClienteConsulta) resultadoClienteConsulta.innerHTML = "";
      return;
    }
    ativarSpinner(inputClienteConsulta);
    window.SGHA.fetchComCacheEAbort("relatorio_cliente_consulta", "index.php", {
      body: `cliente_pedido=${encodeURIComponent(termo)}`, // Parâmetro que o backend espera
      ttlMs: 25000,
    })
      .then((data) => {
        if (resultadoClienteConsulta) resultadoClienteConsulta.innerHTML = data;
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        mostrarAlerta("Erro ao buscar cliente.");
      })
      .finally(() => desativarSpinner(inputClienteConsulta));
  }, 250);

  // Listener para o campo de digitação
  if (inputClienteConsulta) {
    inputClienteConsulta.addEventListener("input", (e) => {
      const termo = e.target.value.trim();

      // Remove o campo hidden se o usuário apagar o texto
      const hiddenInput = document.getElementById("id_cliente_consulta_hidden");
      if (!termo && hiddenInput) {
        hiddenInput.remove();
      }

      buscarClienteDebounced(termo);
    });
  }

  // Listener para a lista de resultados
  if (resultadoClienteConsulta) {
    resultadoClienteConsulta.addEventListener("click", function (e) {
      const clienteItem = e.target.closest(".cliente-item");
      if (!clienteItem) return;

      // Preenche o campo visível com o nome limpo do cliente (sem metadados do card)
      inputClienteConsulta.value = (clienteItem.dataset.nome || clienteItem.textContent).trim();

      // Cria ou atualiza um campo hidden com o ID do cliente
      let hiddenIdCliente = document.getElementById("id_cliente_consulta_hidden");
      if (!hiddenIdCliente) {
        hiddenIdCliente = createHiddenInput("id_cliente", clienteItem.dataset.id, formConsulta);
        hiddenIdCliente.id = "id_cliente_consulta_hidden";
      } else {
        hiddenIdCliente.value = clienteItem.dataset.id; // Pega o ID do atributo data-id
      }

      // Limpa os resultados
      this.innerHTML = "";
    });
  }

  // Validação opcional para o formulário de consulta
  if (formConsulta) {
    formConsulta.addEventListener("submit", function (e) {
      const hiddenInput = document.getElementById("id_cliente_consulta_hidden");
      // Se o campo de texto tem algo digitado, mas o campo hidden não foi criado/preenchido, impede o envio
      if (inputClienteConsulta && inputClienteConsulta.value.trim() !== "" && (!hiddenInput || !hiddenInput.value)) {
        e.preventDefault();
        mostrarAlerta("Por favor, selecione um cliente válido da lista de sugestões.", "warning");
      }
    });
  }
});
