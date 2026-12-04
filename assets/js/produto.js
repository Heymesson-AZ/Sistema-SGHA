// ============================================================================
// SCRIPT DA PÁGINA DE PRODUTOS E FORNECEDORES
// Utiliza debounce(), mostrarAlerta(), ativarSpinner() e desativarSpinner()
// centralizados em assets/js/utils.js para evitar duplicação de código.
// ============================================================================

$(document).ready(function () {
  // Variável para guardar o estado do formulário principal de verificação
  let estadoFormVerificar = {};

  // ===========================
  // MÁSCARAS DE CAMPOS (Mantido como estava)
  // ===========================
  $(".cnpj").mask("00.000.000/0000-00", { reverse: true });
  $(".dinheiro").mask("R$ 000.000.000,00", { reverse: true });

  /**
   * Permite digitação de números decimais (vírgula ou ponto) normalizando ao sair do campo.
   * Usa delegação de eventos para funcionar também em modais carregadas via "Carregar mais".
   * @param {string} selector Seletor CSS dos inputs numéricos.
   */
  function aplicarMascaraDecimal(selector) {
    $(document).on("input", selector, function () {
      this.value = this.value.replace(/[^0-9.,]/g, "");
      let partes = this.value.split(/[,\.]/);
      if (partes.length > 2) {
        this.value = partes[0] + "." + partes.slice(1).join("");
      }
    });
    $(document).on("blur", selector, function () {
      let valor = this.value.replace(",", ".");
      if (valor && !isNaN(valor)) {
        this.value = parseFloat(valor).toString();
      } else {
        this.value = "";
      }
    });
  }
  aplicarMascaraDecimal("input[name='largura'], input[name='quantidade'], input[name='quantidade_minima'], input[name='adicionar_quantidade']");

  // ===========================
  // VALIDAÇÃO DE CNPJ (Mantido como estava)
  // ===========================
  $(".cnpj").on("blur", function () {
    const cnpj = $(this).val();
    this.setCustomValidity(validarCNPJ(cnpj) ? "" : "CNPJ inválido");
  });

  /**
   * Valida os dígitos verificadores de um CNPJ brasileiro.
   * @param {string} cnpj CNPJ formatado ou apenas dígitos.
   * @returns {boolean}
   */
  function validarCNPJ(cnpj) {
    cnpj = cnpj.replace(/[^\d]+/g, "");
    if (cnpj.length !== 14 || /^(\d)\1+$/.test(cnpj)) return false;
    let tamanho = cnpj.length - 2;
    let numeros = cnpj.substring(0, tamanho);
    let digitos = cnpj.substring(tamanho);
    let soma = 0;
    let pos = tamanho - 7;
    for (let i = tamanho; i >= 1; i--) {
      soma += numeros.charAt(tamanho - i) * pos--;
      if (pos < 2) pos = 9;
    }
    let resultado = soma % 11 < 2 ? 0 : 11 - (soma % 11);
    if (resultado !== parseInt(digitos.charAt(0), 10)) return false;
    tamanho += 1;
    numeros = cnpj.substring(0, tamanho);
    soma = 0;
    pos = tamanho - 7;
    for (let i = tamanho; i >= 1; i--) {
      soma += numeros.charAt(tamanho - i) * pos--;
      if (pos < 2) pos = 9;
    }
    resultado = soma % 11 < 2 ? 0 : 11 - (soma % 11);
    return resultado === parseInt(digitos.charAt(1), 10);
  }

  // ===========================
  // VALIDAÇÃO DE IMAGENS (Mantido como estava + alerta visual amigável)
  // ===========================
  $("input[type='file'][accept^='image/']").on("change", function () {
    const file = this.files[0];
    limparErroVisual(this);
    if (!file) return;
    const tiposPermitidos = ["image/jpeg", "image/png", "image/gif"];
    const maxTamanho = 500 * 1024;
    const maxLargura = 1200;
    const maxAltura = 1200;
    if (!tiposPermitidos.includes(file.type)) {
      marcarErro(this, "Somente JPEG, PNG ou GIF são aceitos.");
      this.value = "";
      return;
    }
    if (file.size > maxTamanho) {
      marcarErro(this, "Tamanho máximo permitido é 500KB.");
      this.value = "";
      return;
    }
    const reader = new FileReader();
    reader.onload = (e) => {
      const img = new Image();
      img.onload = () => {
        if (img.width > maxLargura || img.height > maxAltura) {
          marcarErro(this, `Imagem deve ter no máximo ${maxLargura}x${maxAltura}px.`);
          this.value = "";
        } else {
          atualizarPreview(this, e.target.result);
        }
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  });

  function marcarErro(input, mensagem) {
    input.classList.add("is-invalid");
    input.title = mensagem;
    mostrarAlerta(mensagem, "warning");
  }

  function limparErroVisual(input) {
    input.classList.remove("is-invalid");
    input.title = "";
  }

  function atualizarPreview(input, base64) {
    let previewDiv, legendaLabel;
    if (input.id === "img_produto") {
      previewDiv = $("#preview_imagem_cadastro")[0];
      legendaLabel = $("#legenda_imagem_cadastro")[0];
    } else {
      const id = input.id.replace("img_produto", "");
      previewDiv = $(`#preview_imagem${id}`)[0];
      legendaLabel = $(`#legenda_imagem${id}`)[0];
    }
    if (previewDiv && legendaLabel) {
      previewDiv.innerHTML = `<img src="${base64}" class="img-thumbnail" style="max-width:80px; height:auto;">`;
      legendaLabel.textContent = "Imagem Selecionada:";
    }
  }

  // ==========================================================
  // FUNÇÃO GENÉRICA DE BUSCA OTIMIZADA (COM CACHE E ABORTCONTROLLER)
  // ==========================================================
  function inicializarBusca(input, hidden, resultado, bodyKey, itemClass, alertMsg) {
    if (!input || !hidden || !resultado) return;
    const grupoAbort = `busca_${bodyKey}_${input.id}`;

    const buscar = (termo) => {
      if (!termo) {
        resultado.innerHTML = "";
        return;
      }
      ativarSpinner(input);
      window.SGHA.fetchComCacheEAbort(grupoAbort, "index.php", {
        body: `${bodyKey}=${encodeURIComponent(termo)}`,
        ttlMs: 25000,
      })
        .then((data) => {
          resultado.innerHTML = data;
        })
        .catch((err) => {
          if (err && err.name === "AbortError") return;
          mostrarAlerta(`Erro ao buscar ${bodyKey}.`);
        })
        .finally(() => desativarSpinner(input));
    };

    // **NOVO**: Debounce responsivo de 250ms protegido por cache e AbortController
    const debouncedBuscar = debounce(buscar, 250);

    // Evento de digitação agora usa a versão com debounce
    input.addEventListener("input", () => {
      hidden.value = ""; // Limpa o ID selecionado ao digitar
      debouncedBuscar(input.value.trim());
    });

    // **NOVO**: Delegação de Eventos para os resultados
    resultado.addEventListener("click", function (event) {
      const item = event.target.closest(`.${itemClass}`);
      if (item) {
        input.value = item.dataset.nome;
        hidden.value = item.dataset.id;
        resultado.innerHTML = ""; // Limpa os resultados após a seleção
      }
    });

    // Validação no submit do formulário (mantida)
    const formPai = input.closest("form");
    if (formPai) {
      formPai.addEventListener("submit", function (e) {
        if (input.value.trim() !== "" && !hidden.value && input.required) {
          e.preventDefault();
          mostrarAlerta(alertMsg, "warning");
        }
      });
    }
  }

  // =======================================================
  // CADASTRO RÁPIDO COM GERENCIAMENTO DE ESTADO (Mantido como estava)
  // =======================================================
  function configurarSubmitAjaxParaModal(formId, modalId, targetInputId, targetHiddenId) {
    const form = document.getElementById(formId);
    if (!form) return;

    let clickedSubmitButton = null;
    form.querySelectorAll('button[type="submit"]').forEach((button) => {
      button.addEventListener("click", function () {
        clickedSubmitButton = this;
      });
    });

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      const formData = new FormData(form);
      formData.append("origem", "javascript");
      if (clickedSubmitButton && clickedSubmitButton.name) {
        formData.append(clickedSubmitButton.name, clickedSubmitButton.value || "1");
      }
      const submitButtonParaSpinner = clickedSubmitButton || form.querySelector('button[type="submit"]');

      ativarSpinner(submitButtonParaSpinner, "Cadastrando...");
      fetch("index.php", { method: "POST", body: formData })
        .then((response) => (response.ok ? response.json() : Promise.reject()))
        .then((data) => {
          if (data.success) {
            // Invalida cache de autocomplete para que o item recém-criado apareça imediatamente nas buscas
            if (window.SGHA && typeof window.SGHA.limparCacheRequisicoes === "function") {
              window.SGHA.limparCacheRequisicoes();
            }
            mostrarAlerta(data.message, "success");
            const modalCadastroNode = document.querySelector(modalId);
            if (modalCadastroNode) {
              const modalCadastro = bootstrap.Modal.getInstance(modalCadastroNode);
              if (modalCadastro) modalCadastro.hide();
            }
            form.reset();

            // Atualiza o estado salvo com o novo item
            if (data.newItem) {
              const targetInput = document.getElementById(targetInputId);
              const targetHiddenInput = document.getElementById(targetHiddenId);
              if (targetInput && targetHiddenInput) {
                estadoFormVerificar[targetInput.name] = data.newItem.name;
                estadoFormVerificar[targetHiddenInput.name] = data.newItem.id;
              }
            }

            const modalVerificar = bootstrap.Modal.getOrCreateInstance(document.getElementById("modal_verificar_produto"));
            modalVerificar.show();
          } else {
            mostrarAlerta(data.message || "Ocorreu um erro.", "danger");
          }
        })
        .catch(() => mostrarAlerta("Falha de comunicação. Tente novamente.", "danger"))
        .finally(() => {
          desativarSpinner(submitButtonParaSpinner);
          clickedSubmitButton = null;
        });
    });
  }

  // ===========================
  // INICIALIZAÇÃO E EVENTOS (Mantido como estava)
  // ===========================

  // -- Fornecedor --
  const initFornecedor = (inputId, hiddenId, resultId) => {
    const input = document.getElementById(inputId);
    if (input) {
      inicializarBusca(
        input,
        document.getElementById(hiddenId),
        document.getElementById(resultId),
        "buscar_fornecedor",
        "fornecedor-item",
        "Selecione um fornecedor da lista."
      );
    }
  };
  initFornecedor("id_fornecedor_produto", "id_fornecedor_hidden", "resultado_busca_fornecedor");
  initFornecedor("id_fornecedor_produto_verificar", "id_fornecedor_hidden_verificar", "resultado_busca_fornecedor_verificar");
  initFornecedor("id_fornecedor_produto_cadastro", "id_fornecedor_hidden_cadastro", "resultado_busca_fornecedor_cadastro");
  document.querySelectorAll(".fornecedor-input").forEach((input) => {
    const id = input.id.replace("id_fornecedor_produto", "");
    inicializarBusca(
      input,
      document.getElementById(`id_fornecedor_hidden${id}`),
      document.getElementById(`resultado_busca_fornecedor${id}`),
      "buscar_fornecedor",
      "fornecedor-item",
      "Selecione um fornecedor da lista."
    );
  });

  // -- Cor --
  const initCor = (inputId, hiddenId, resultId) => {
    const input = document.getElementById(inputId);
    if (input) {
      inicializarBusca(
        input,
        document.getElementById(hiddenId),
        document.getElementById(resultId),
        "cor_produto",
        "cor-item",
        "Selecione uma cor da lista."
      );
    }
  };
  initCor("cor", "id_cor_hidden", "resultado_busca_cor");
  initCor("cor_cadastro", "id_cor_hidden_cadastro", "resultado_busca_cor_cadastro");
  initCor("cor_consulta", "id_cor_hidden_consulta", "resultado_busca_cor_consulta");

  // -- Tipo de Produto --
  const initTipo = (inputId, hiddenId, resultId) => {
    const input = document.getElementById(inputId);
    if (input) {
      inicializarBusca(
        input,
        document.getElementById(hiddenId),
        document.getElementById(resultId),
        "tipo_produto",
        "tipo-item",
        "Selecione um tipo da lista."
      );
    }
  };
  initTipo("tipo_produto_verificar", "id_tipo_hidden_verificar", "resultado_busca_tipo_verificar");
  initTipo("tipo_produto_cadastro", "id_tipo_hidden_cadastro", "resultado_busca_tipo_cadastro");
  initTipo("tipo_produto_consulta", "id_tipo_hidden_consulta", "resultado_busca_tipo_consulta");

  // -- Cadastros Rápidos (com preenchimento automático) --
  configurarSubmitAjaxParaModal("formulario_cor_cadastro", "#modal_cor", "cor", "id_cor_hidden");
  configurarSubmitAjaxParaModal("formulario_tipo_produto_cadastro", "#modal_tipo_produto", "tipo_produto_verificar", "id_tipo_hidden_verificar");

  // Salva o estado do formulário antes de abrir o cadastro rápido
  document.querySelectorAll(".btn-abrir-cadastro-rapido").forEach((button) => {
    button.addEventListener("click", () => {
      const formVerificar = document.getElementById("formulario_verificar_produto");
      if (!formVerificar) return;
      const formData = new FormData(formVerificar);
      estadoFormVerificar = {}; // Limpa o estado anterior
      for (const [key, value] of formData.entries()) {
        estadoFormVerificar[key] = value;
      }
    });
  });

  // Restaura o estado do formulário ao reabri-lo
  const verificarModalEl = document.getElementById("modal_verificar_produto");
  if (verificarModalEl) {
    verificarModalEl.addEventListener("show.bs.modal", function () {
      if (Object.keys(estadoFormVerificar).length > 0) {
        const form = document.getElementById("formulario_verificar_produto");
        for (const key in estadoFormVerificar) {
          const input = form.querySelector(`[name="${key}"]`);
          if (input) {
            input.value = estadoFormVerificar[key];
          }
        }
        estadoFormVerificar = {}; // Limpa o estado depois de usar
      }
    });
  }

  // ==========================================================================
  // MARGENS EM TEMPO REAL, SOMA AUTOMÁTICA DE QUANTIDADE E CALCULADORA EMBUTIDA
  // ==========================================================================

  /**
   * Converte textos numéricos/monetários brasileiros ou decimais (ex.: "R$ 1.250,50", "35.50", "12,5") em Number.
   */
  function parseNumeroBR(valor) {
    if (valor === null || valor === undefined) return 0;
    const limpo = String(valor).replace(/[^\d,.-]/g, "").trim();
    if (!limpo) return 0;
    let normalizado = limpo;
    if (limpo.includes(",")) {
      normalizado = limpo.replace(/\./g, "").replace(",", ".");
    }
    const num = parseFloat(normalizado);
    return Number.isFinite(num) ? num : 0;
  }

  /**
   * Formata número no padrão brasileiro com 2 casas decimais.
   */
  function formatarNumeroBR(valor) {
    const num = Number.isFinite(valor) ? valor : 0;
    return num.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  /**
   * Formata moeda brasileira (R$ X.XXX,XX).
   */
  function formatarMoedaBR(valor) {
    const num = Number.isFinite(valor) ? valor : 0;
    const sinal = num < 0 ? "-" : "";
    return `${sinal}R$ ${formatarNumeroBR(Math.abs(num))}`;
  }

  /**
   * Atualiza o painel de margens em tempo real e a prévia da soma de estoque da modal.
   */
  function atualizarAnaliseProdutoModal(modalEl) {
    if (!modalEl) return;

    const inputCusto = modalEl.querySelector('input[name="custo_compra"]');
    const inputVenda = modalEl.querySelector('input[name="valor_venda"]');
    const inputQtd   = modalEl.querySelector('input[name="quantidade"]');
    const inputAdd   = modalEl.querySelector('input[name="adicionar_quantidade"]');

    const custo = Math.max(0, parseNumeroBR(inputCusto ? inputCusto.value : 0));
    const venda = Math.max(0, parseNumeroBR(inputVenda ? inputVenda.value : 0));
    const qtdAtual = Math.max(0, parseNumeroBR(inputQtd ? inputQtd.value : 0));
    const qtdAdd   = Math.max(0, parseNumeroBR(inputAdd ? inputAdd.value : 0));
    const estoqueTotal = qtdAtual + qtdAdd;

    // 1. Atualiza prévia visual da soma automática de quantidade (modal de alteração)
    const previewEstoque = modalEl.querySelector("[data-preview-estoque]");
    if (previewEstoque) {
      if (qtdAdd > 0) {
        previewEstoque.className = "form-text small text-success fw-semibold sgha-preview-estoque";
        previewEstoque.innerHTML =
          `<i class="bi bi-plus-circle-fill me-1"></i>Novo estoque ao salvar: <strong>${formatarNumeroBR(estoqueTotal)} m</strong> ` +
          `<span class="text-muted fw-normal">(${formatarNumeroBR(qtdAtual)} + ${formatarNumeroBR(qtdAdd)})</span>`;
      } else {
        previewEstoque.className = "form-text small text-muted sgha-preview-estoque";
        previewEstoque.textContent = "Digite o que chegou para somar automaticamente ao estoque.";
      }
    }

    // 2. Atualiza painel de margens em tempo real
    const panel = modalEl.querySelector("[data-sgha-margin-panel]");
    if (!panel) return;

    const elLucroUnit  = panel.querySelector("[data-margin-lucro-unit]");
    const elMargemPct  = panel.querySelector("[data-margin-percent]");
    const elMarkupPct  = panel.querySelector("[data-margin-markup]");
    const elLucroTotal = panel.querySelector("[data-margin-lucro-total]");
    const elQtdRef     = panel.querySelector("[data-margin-qtd-ref]");
    const elStatus     = panel.querySelector("[data-margin-status]");

    const lucroUnit   = venda - custo;
    const margemVenda = venda > 0 ? (lucroUnit / venda) * 100 : 0;
    const markup      = custo > 0 ? (lucroUnit / custo) * 100 : 0;
    const lucroTotal  = lucroUnit * estoqueTotal;

    if (elLucroUnit)  elLucroUnit.textContent  = formatarMoedaBR(lucroUnit);
    if (elMargemPct)  elMargemPct.textContent  = `${formatarNumeroBR(margemVenda)}%`;
    if (elMarkupPct)  elMarkupPct.textContent  = `${formatarNumeroBR(markup)}%`;
    if (elLucroTotal) elLucroTotal.textContent = formatarMoedaBR(lucroTotal);
    if (elQtdRef)     elQtdRef.textContent     = `Estoque: ${formatarNumeroBR(estoqueTotal)} m`;

    // Define cor semântica nos valores e no badge de status
    const classesCor = ["text-danger", "text-warning", "text-primary", "text-success", "text-secondary"];
    [elLucroUnit, elMargemPct, elMarkupPct, elLucroTotal].forEach((el) => {
      if (el) el.classList.remove(...classesCor);
    });

    let corValor = "text-secondary";
    let badgeClass = "bg-secondary bg-opacity-10 text-secondary";
    let statusTexto = "Informe custo e venda";

    if (custo > 0 || venda > 0) {
      if (lucroUnit < 0) {
        corValor = "text-danger";
        badgeClass = "bg-danger bg-opacity-10 text-danger border border-danger-subtle";
        statusTexto = "Prejuízo";
      } else if (lucroUnit === 0) {
        corValor = "text-warning";
        badgeClass = "bg-warning bg-opacity-10 text-dark border border-warning-subtle";
        statusTexto = "Sem lucro (empate)";
      } else if (margemVenda < 15) {
        corValor = "text-warning";
        badgeClass = "bg-warning bg-opacity-10 text-dark border border-warning-subtle";
        statusTexto = "Margem baixa";
      } else if (margemVenda < 30) {
        corValor = "text-primary";
        badgeClass = "bg-primary bg-opacity-10 text-primary border border-primary-subtle";
        statusTexto = "Margem equilibrada";
      } else {
        corValor = "text-success";
        badgeClass = "bg-success bg-opacity-10 text-success border border-success-subtle";
        statusTexto = "Boa margem";
      }
    }

    [elLucroUnit, elMargemPct, elMarkupPct, elLucroTotal].forEach((el) => {
      if (el) el.classList.add(corValor);
    });
    if (elStatus) {
      elStatus.className = `badge rounded-pill sgha-margin-status ${badgeClass}`;
      elStatus.textContent = statusTexto;
    }
  }

  // Recalcula ao digitar em qualquer campo financeiro/estoque dentro das modais de produto
  document.addEventListener("input", function (event) {
    const target = event.target;
    if (!target || !target.name) return;
    if (["custo_compra", "valor_venda", "quantidade", "adicionar_quantidade"].includes(target.name)) {
      atualizarAnaliseProdutoModal(target.closest(".modal"));
    }
  });

  // Recalcula ao resetar o formulário (botão Limpar)
  document.addEventListener("reset", function (event) {
    const modalEl = event.target && event.target.closest ? event.target.closest(".modal") : null;
    if (modalEl && modalEl.querySelector("[data-sgha-margin-panel]")) {
      setTimeout(() => atualizarAnaliseProdutoModal(modalEl), 20);
    }
  });

  // Ao abrir qualquer modal de cadastro/alteração (inclusive carregadas via AJAX), garante máscaras e calcula margens
  $(document).on("shown.bs.modal", ".modal", function () {
    const modalEl = this;
    if (!modalEl.querySelector("[data-sgha-margin-panel]")) return;

    // Garante máscara monetária em modais carregadas dinamicamente
    $(modalEl).find(".dinheiro").each(function () {
      const $el = $(this);
      if (!$el.data("mask")) {
        $el.mask("R$ 000.000.000,00", { reverse: true });
      }
    });
    atualizarAnaliseProdutoModal(modalEl);
  });

  // ==========================================================================
  // CALCULADORA RÁPIDA EMBUTIDA NAS MODAIS DE PRODUTO
  // ==========================================================================
  const estadoCalculadoras = new WeakMap();

  function obterEstadoCalc(calcEl) {
    if (!estadoCalculadoras.has(calcEl)) {
      estadoCalculadoras.set(calcEl, {
        atual: "0",
        anterior: null,
        operador: null,
        reiniciarEntrada: false,
        expressao: "",
      });
    }
    return estadoCalculadoras.get(calcEl);
  }

  function formatarDisplayCalc(valorStr) {
    if (valorStr === "Erro") return "Erro";
    return String(valorStr).replace(".", ",");
  }

  function simbolosOp(op) {
    const mapa = { "+": "+", "-": "−", "*": "×", "/": "÷" };
    return mapa[op] || op;
  }

  function renderizarCalc(calcEl) {
    const st = obterEstadoCalc(calcEl);
    const elExpr = calcEl.querySelector("[data-calc-expr]");
    const elDisp = calcEl.querySelector("[data-calc-display]");
    if (elExpr) elExpr.innerHTML = st.expressao ? st.expressao : "&nbsp;";
    if (elDisp) elDisp.textContent = formatarDisplayCalc(st.atual);
  }

  function calcularOperacao(a, b, op) {
    switch (op) {
      case "+": return a + b;
      case "-": return a - b;
      case "*": return a * b;
      case "/": return b === 0 ? NaN : a / b;
      default: return b;
    }
  }

  function arredondarCalc(n) {
    if (!Number.isFinite(n)) return "Erro";
    return String(Math.round(n * 10000) / 10000);
  }

  function processarTeclaCalc(calcEl, key) {
    const st = obterEstadoCalc(calcEl);

    if (key === "C") {
      st.atual = "0";
      st.anterior = null;
      st.operador = null;
      st.reiniciarEntrada = false;
      st.expressao = "";
      renderizarCalc(calcEl);
      return;
    }

    if (st.atual === "Erro") {
      st.atual = "0";
      st.anterior = null;
      st.operador = null;
      st.expressao = "";
    }

    if (key === "BACK") {
      if (st.reiniciarEntrada) {
        st.atual = "0";
        st.reiniciarEntrada = false;
      } else {
        st.atual = st.atual.length > 1 ? st.atual.slice(0, -1) : "0";
        if (st.atual === "-") st.atual = "0";
      }
      renderizarCalc(calcEl);
      return;
    }

    if (/^\d$/.test(key)) {
      if (st.reiniciarEntrada || st.atual === "0") {
        st.atual = key;
        st.reiniciarEntrada = false;
      } else if (st.atual.length < 14) {
        st.atual += key;
      }
      renderizarCalc(calcEl);
      return;
    }

    if (key === ",") {
      if (st.reiniciarEntrada) {
        st.atual = "0.";
        st.reiniciarEntrada = false;
      } else if (!st.atual.includes(".")) {
        st.atual += ".";
      }
      renderizarCalc(calcEl);
      return;
    }

    if (key === "%") {
      const atualNum = parseFloat(st.atual) || 0;
      if (st.anterior !== null && (st.operador === "+" || st.operador === "-")) {
        // Ex.: 40 + 35 % -> calcula 35% de 40 = 14
        st.atual = arredondarCalc((st.anterior * atualNum) / 100);
      } else {
        st.atual = arredondarCalc(atualNum / 100);
      }
      st.reiniciarEntrada = false;
      renderizarCalc(calcEl);
      return;
    }

    if (["+", "-", "*", "/"].includes(key)) {
      const atualNum = parseFloat(st.atual) || 0;
      if (st.operador && !st.reiniciarEntrada && st.anterior !== null) {
        const res = calcularOperacao(st.anterior, atualNum, st.operador);
        const resStr = arredondarCalc(res);
        st.atual = resStr;
        st.anterior = resStr === "Erro" ? null : parseFloat(resStr);
      } else {
        st.anterior = atualNum;
      }
      st.operador = st.atual === "Erro" ? null : key;
      st.reiniciarEntrada = true;
      st.expressao = st.anterior !== null ? `${formatarDisplayCalc(st.anterior)} ${simbolosOp(key)}` : "";
      renderizarCalc(calcEl);
      return;
    }

    if (key === "=") {
      if (st.operador && st.anterior !== null) {
        const atualNum = parseFloat(st.atual) || 0;
        const res = calcularOperacao(st.anterior, atualNum, st.operador);
        st.expressao = `${formatarDisplayCalc(st.anterior)} ${simbolosOp(st.operador)} ${formatarDisplayCalc(atualNum)} =`;
        st.atual = arredondarCalc(res);
        st.anterior = null;
        st.operador = null;
        st.reiniciarEntrada = true;
        renderizarCalc(calcEl);
      }
    }
  }

  // Abre/fecha a calculadora da modal
  document.addEventListener("click", function (event) {
    const btnToggle = event.target.closest(".sgha-toggle-calc");
    if (btnToggle) {
      const targetId = btnToggle.dataset.calcTarget;
      const calcEl = targetId ? document.getElementById(targetId) : null;
      if (!calcEl) return;
      const abrindo = calcEl.classList.contains("d-none");
      calcEl.classList.toggle("d-none", !abrindo);
      btnToggle.setAttribute("aria-expanded", abrindo ? "true" : "false");
      btnToggle.classList.toggle("btn-primary", abrindo);
      btnToggle.classList.toggle("btn-outline-primary", !abrindo);
      return;
    }

    // Teclas da calculadora
    const btnKey = event.target.closest("[data-calc-key]");
    if (btnKey) {
      const calcEl = btnKey.closest("[data-sgha-calc]");
      if (calcEl) processarTeclaCalc(calcEl, btnKey.dataset.calcKey);
      return;
    }

    // Aplicação direta do resultado da calculadora no campo escolhido do produto
    const btnApply = event.target.closest("[data-calc-apply]");
    if (btnApply) {
      const calcEl = btnApply.closest("[data-sgha-calc]");
      const modalEl = btnApply.closest(".modal");
      if (!calcEl || !modalEl) return;

      const st = obterEstadoCalc(calcEl);
      const valorNum = parseFloat(st.atual);
      if (!Number.isFinite(valorNum) || valorNum < 0) {
        mostrarAlerta("Calcule um valor positivo válido antes de aplicar ao campo.", "warning");
        return;
      }

      const nomeCampo = btnApply.dataset.calcApply;
      const inputAlvo = modalEl.querySelector(`input[name="${nomeCampo}"]`);
      if (!inputAlvo) return;

      if (nomeCampo === "custo_compra" || nomeCampo === "valor_venda") {
        inputAlvo.value = formatarMoedaBR(valorNum);
      } else {
        inputAlvo.value = (Math.round(valorNum * 100) / 100).toString();
      }

      inputAlvo.dispatchEvent(new Event("input", { bubbles: true }));
      atualizarAnaliseProdutoModal(modalEl);

      // Destaque visual rápido no campo preenchido
      inputAlvo.classList.add("sgha-field-flash");
      setTimeout(() => inputAlvo.classList.remove("sgha-field-flash"), 900);
    }
  });
});
