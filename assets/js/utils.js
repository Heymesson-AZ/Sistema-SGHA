// ============================================================================
// UTILITÁRIOS GLOBAIS E INTERATIVIDADE DO SISTEMA SGHA
// Centraliza funções reutilizadas em múltiplos módulos para evitar duplicação
// de código e padronizar feedback visual, máscaras, busca e usabilidade.
// ============================================================================

(function (window, document) {
  "use strict";

  /**
   * Garante a existência do contêiner empilhável para alertas flutuantes (toasts).
   * Evita que múltiplos alertas se sobreponham na tela.
   * @returns {HTMLElement}
   */
  function obterContainerAlertas() {
    let container = document.querySelector(".sgha-toast-container");
    if (!container) {
      container = document.createElement("div");
      container.className = "sgha-toast-container";
      container.setAttribute("aria-live", "polite");
      container.setAttribute("aria-atomic", "true");
      document.body.appendChild(container);
    }
    return container;
  }

  /**
   * Exibe um alerta flutuante (toast) padronizado no canto superior direito.
   * @param {string} mensagem Mensagem HTML ou texto a ser exibido.
   * @param {string} [tipo="danger"] Variante Bootstrap (primary, success, warning, danger, info).
   * @param {number} [duracao=3500] Tempo em milissegundos até o fechamento automático.
   */
  function mostrarAlerta(mensagem, tipo = "danger", duracao = 3500) {
    const icones = {
      success: "bi-check-circle-fill",
      danger: "bi-x-circle-fill",
      warning: "bi-exclamation-triangle-fill",
      info: "bi-info-circle-fill",
      primary: "bi-bell-fill",
    };
    const icone = icones[tipo] || "bi-info-circle-fill";
    const container = obterContainerAlertas();

    const alerta = document.createElement("div");
    alerta.className = `alert alert-${tipo} alert-dismissible fade show border-0 d-flex align-items-start gap-2`;
    alerta.setAttribute("role", "alert");
    alerta.innerHTML = `
      <i class="bi ${icone} fs-5 flex-shrink-0 mt-1"></i>
      <div class="flex-grow-1">${mensagem}</div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    `;

    container.appendChild(alerta);

    // Fecha suavemente após a duração configurada
    setTimeout(() => {
      alerta.classList.remove("show");
      setTimeout(() => alerta.remove(), 220);
    }, duracao);
  }

  /**
   * Formata um número para moeda brasileira (R$ 0,00).
   * @param {number|string} valor Valor numérico a formatar.
   * @returns {string}
   */
  function formatarMoeda(valor) {
    const numero = Number(valor);
    const seguro = Number.isFinite(numero) ? numero : 0;
    return "R$ " + seguro.toFixed(2).replace(".", ",");
  }

  /**
   * Utilitário Debounce: atrasa a execução de uma função até que o usuário
   * pare de disparar eventos consecutivos (ex.: digitação ou redimensionamento).
   * @param {Function} func Função alvo.
   * @param {number} [delay=400] Tempo de espera em milissegundos.
   * @returns {Function}
   */
  function debounce(func, delay = 400) {
    let timeoutId;
    return function (...args) {
      clearTimeout(timeoutId);
      timeoutId = setTimeout(() => {
        func.apply(this, args);
      }, delay);
    };
  }

  /**
   * Ativa o estado visual de carregamento em um botão ou campo de entrada.
   * Em inputs de texto, aplica animação sutil sem apagar o que o usuário digitou.
   * @param {HTMLElement|null} elemento Botão ou input alvo.
   * @param {string} [texto="Buscando..."] Texto exibido em botões durante o carregamento.
   */
  function ativarSpinner(elemento, texto = "Buscando...") {
    if (!elemento) return;
    try {
      if (elemento.tagName === "BUTTON") {
        elemento.disabled = true;
        if (!elemento.dataset.originalText) {
          elemento.dataset.originalText = elemento.innerHTML;
        }
        elemento.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>${texto}`;
      } else {
        elemento.classList.add("sgha-input-loading");
      }
    } catch (e) {
      /* ignora falhas silenciosamente caso o elemento seja removido */
    }
  }

  /**
   * Restaura o estado normal de um botão ou campo após o carregamento.
   * @param {HTMLElement|null} elemento Botão ou input alvo.
   */
  function desativarSpinner(elemento) {
    if (!elemento) return;
    try {
      if (elemento.tagName === "BUTTON") {
        elemento.disabled = false;
        if (elemento.dataset.originalText) {
          elemento.innerHTML = elemento.dataset.originalText;
          delete elemento.dataset.originalText;
        }
      } else {
        elemento.classList.remove("sgha-input-loading");
      }
    } catch (e) {
      /* ignora falhas silenciosamente */
    }
  }

  /**
   * Cria um campo oculto (<input type="hidden">) e opcionalmente o insere em um elemento pai.
   * @param {string} name Atributo name do input.
   * @param {string|number} value Valor do input.
   * @param {HTMLElement|null} [parent=null] Elemento pai opcional para inserção imediata.
   * @returns {HTMLInputElement}
   */
  function createHiddenInput(name, value, parent = null) {
    const input = document.createElement("input");
    input.type = "hidden";
    input.name = name;
    input.value = value;
    if (parent) {
      parent.appendChild(input);
    }
    return input;
  }

  /**
   * Alterna a visibilidade da senha (texto / oculto) e o ícone do olho.
   * Funciona tanto na tela de login (sem argumentos) quanto nas modais de usuário
   * (passando sufixo/ID e booleano de confirmação).
   * @param {string|number} [idUsuario] Sufixo ou ID do usuário (omitir na tela de login).
   * @param {boolean} [isConfirm=false] Indica se o campo é o de confirmação de senha.
   */
  function toggleSenha(idUsuario, isConfirm = false) {
    let inputId = "senha";
    let iconId = "toggleSenhaIcon";

    if (typeof idUsuario !== "undefined" && idUsuario !== null && idUsuario !== "") {
      inputId = isConfirm ? "confSenha" + idUsuario : "senha" + idUsuario;
      iconId = isConfirm ? "toggleConfSenhaIcon" + idUsuario : "toggleSenhaIcon" + idUsuario;
    }

    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!input || !icon) return;

    if (input.type === "password") {
      input.type = "text";
      icon.classList.remove("fa-eye");
      icon.classList.add("fa-eye-slash");
    } else {
      input.type = "password";
      icon.classList.remove("fa-eye-slash");
      icon.classList.add("fa-eye");
    }
  }

  /**
   * Alterna a visibilidade de qualquer campo de senha por ID explícito do input e do ícone.
   * @param {string} inputId ID do input de senha.
   * @param {string} iconId  ID do ícone FontAwesome.
   */
  function toggleSenhaCampo(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!input || !icon) return;

    if (input.type === "password") {
      input.type = "text";
      icon.classList.remove("fa-eye");
      icon.classList.add("fa-eye-slash");
    } else {
      input.type = "password";
      icon.classList.remove("fa-eye-slash");
      icon.classList.add("fa-eye");
    }
  }

  /**
   * Exibe uma mensagem temporária inline dentro de um contêiner jQuery
   * (utilizada pelos gerenciadores dinâmicos de telefones).
   * @param {jQuery} $container Elemento jQuery onde o alerta será inserido.
   * @param {string} msg Texto da mensagem.
   * @param {string} [tipo="danger"] Classe de cor Bootstrap.
   */
  function mostrarMensagemInline($container, msg, tipo = "danger") {
    if (typeof window.jQuery === "undefined" || !$container) return;
    $container.find(".alert-temporaria").remove();
    const alerta = window.jQuery(`
      <div class="alert alert-${tipo} alert-temporaria py-2 px-3 small"
           style="margin-top:6px; display:none;">
        ${msg}
      </div>
    `);
    $container.append(alerta);
    alerta.fadeIn(250);
    setTimeout(() => alerta.fadeOut(250, () => alerta.remove()), 3000);
  }

  /**
   * Aplica a máscara correta de telefone (celular ou fixo/comercial) conforme o tipo selecionado.
   * @param {jQuery} $linha Elemento jQuery da linha (.telefone-item).
   */
  function aplicarMascaraTelefonePorTipo($linha) {
    if (typeof window.jQuery === "undefined" || !$linha) return;
    const $input = $linha.find(".telefone");
    const tipo = $linha.find(".telefone-tipo").val();

    if (typeof $input.unmask === "function") {
      $input.unmask().off(".mask");
      if (tipo === "celular") {
        $input.mask("(00) 0 0000-0000");
      } else if (tipo === "fixo" || tipo === "comercial") {
        $input.mask("(00) 0000-0000");
      }
    }
  }

  /**
   * Inicializa um gerenciador dinâmico de telefones (adicionar, remover, validar duplicados e máscaras).
   * Substitui o código duplicado antes repetido nos scripts de Cliente e Fornecedor.
   *
   * @param {Object} config
   * @param {string} config.containerSelector Seletor CSS do(s) container(es) de telefones.
   * @param {boolean} [config.modoAlteracao=false] Ajusta comportamento da primeira linha em edição.
   */
  function inicializarGerenciadorTelefones({ containerSelector, modoAlteracao = false }) {
    if (typeof window.jQuery === "undefined") return;
    const $ = window.jQuery;

    function atualizarTelefones($container) {
      const itens = $container.find(".telefone-item");
      const numItens = itens.length;
      const $primeiraLinha = itens.first();
      const primeiroValor = ($primeiraLinha.find(".telefone").val() || "").trim();

      // A primeira linha (de entrada) só é obrigatória se for a única linha disponível
      if (modoAlteracao) {
        if (numItens <= 1 && primeiroValor === "") {
          $primeiraLinha.find(".telefone-tipo, .telefone").prop("required", true);
        } else {
          $primeiraLinha.find(".telefone-tipo, .telefone").prop("required", false);
        }
      } else {
        $primeiraLinha.find(".telefone-tipo, .telefone").prop("required", numItens <= 1);
      }

      // Configura visibilidade dos botões e obrigatoriedade de cada linha
      itens.each(function (i) {
        const $linhaAtual = $(this);
        const $btnAdd = $linhaAtual.find(".add-telefone");
        const $btnRem = $linhaAtual.find(".remover-telefone");

        if (i === 0) {
          $btnAdd.show();
          if (modoAlteracao) {
            if (numItens <= 1 && ($linhaAtual.find(".telefone").val() || "").trim() === "") {
              $btnRem.hide();
            } else {
              $btnRem.show();
            }
          } else {
            $btnRem.hide();
          }
        } else {
          $btnAdd.hide();
          $btnRem.show();
          // Garante que os telefones já adicionados sejam obrigatórios
          $linhaAtual.find(".telefone-tipo, .telefone").prop("required", true);
        }
      });

      // Caso especial (alteração): se houver apenas uma linha preenchida vinda do banco, mantém obrigatória
      if (modoAlteracao && numItens === 1 && primeiroValor !== "") {
        $primeiraLinha.find(".telefone-tipo, .telefone").prop("required", true);
      }
    }

    // Trocar máscara ao mudar tipo
    $(document).on("change", `${containerSelector} .telefone-tipo`, function () {
      aplicarMascaraTelefonePorTipo($(this).closest(".telefone-item"));
    });

    // Adicionar novo telefone validando preenchimento e duplicidade
    $(document).on("click", `${containerSelector} .add-telefone`, function () {
      const $container = $(this).closest(containerSelector);
      const $primeira = $container.find(".telefone-item").first();
      const tipo = $primeira.find(".telefone-tipo").val();
      const numero = ($primeira.find(".telefone").val() || "").trim();

      if (!tipo) {
        mostrarMensagemInline($primeira, "Selecione o tipo de telefone.");
        return;
      }
      if (!numero) {
        mostrarMensagemInline($primeira, "Digite um número para adicionar.");
        return;
      }

      const numeroNormalizado = numero.replace(/\D/g, "");
      const duplicado = $container
        .find(".telefone")
        .not($primeira.find(".telefone"))
        .toArray()
        .some((i) => $(i).val().replace(/\D/g, "") === numeroNormalizado);

      if (duplicado) {
        mostrarMensagemInline($primeira, "Número já adicionado.");
        return;
      }

      // Usa timestamp para garantir índice único nos atributos name e id
      const index = Date.now();
      const clone = $primeira.clone(true, true);

      clone.find(".telefone-tipo").val(tipo);
      clone.find(".telefone").val(numero);

      clone.find("select, input").each(function () {
        if (this.name) {
          this.name = this.name.replace(/\[\d+\]/, `[${index}]`);
        }
        if (this.id) {
          this.id = this.id + "_" + index;
        }
      });

      $container.append(clone);
      aplicarMascaraTelefonePorTipo(clone);

      $primeira.find(".telefone-tipo").val("");
      $primeira.find(".telefone").val("");
      if (typeof $primeira.find(".telefone").unmask === "function") {
        $primeira.find(".telefone").unmask();
      }

      atualizarTelefones($container);
    });

    // Remover telefone (em modo alteração, se for o último apenas limpa os campos)
    $(document).on("click", `${containerSelector} .remover-telefone`, function () {
      const $container = $(this).closest(containerSelector);
      if ($container.find(".telefone-item").length > 1) {
        $(this).closest(".telefone-item").remove();
      } else if (modoAlteracao) {
        const $linha = $(this).closest(".telefone-item");
        $linha.find(".telefone-tipo").val("");
        $linha.find(".telefone").val("");
        if (typeof $linha.find(".telefone").unmask === "function") {
          $linha.find(".telefone").unmask();
        }
      }
      atualizarTelefones($container);
    });

    // Inicializa todos os containers já presentes no DOM
    $(containerSelector).each(function () {
      const $container = $(this);
      atualizarTelefones($container);
      $container.find(".telefone-item").each(function () {
        aplicarMascaraTelefonePorTipo($(this));
      });
    });
  }

  // ============================================================================
  // GERENCIADOR DE REQUISIÇÕES AJAX COM CACHE EM MEMÓRIA E ABORTCONTROLLER
  // Cancela buscas obsoletas em andamento (evita race conditions e sobrecarga)
  // e responde instantaneamente (< 1ms) para consultas repetidas dentro do TTL.
  // ============================================================================
  const cacheRequisicoes = new Map();
  const controladoresAtivos = new Map();

  /**
   * Executa uma requisição fetch com cancelamento automático (AbortController)
   * e cache em memória com tempo de expiração (TTL).
   *
   * @param {string} grupo Identificador lógico do campo/grupo para cancelar chamadas anteriores.
   * @param {string} url URL de destino.
   * @param {Object} [opcoes]
   * @param {string} [opcoes.method="POST"] Método HTTP.
   * @param {Object} [opcoes.headers] Cabeçalhos HTTP.
   * @param {string|FormData|null} [opcoes.body=null] Corpo da requisição.
   * @param {string} [opcoes.responseType="text"] Tipo esperado: "text" ou "json".
   * @param {number} [opcoes.ttlMs=20000] Tempo de validade do cache em milissegundos (0 desativa cache).
   * @returns {Promise<any>} Retorna os dados da resposta (ou rejeita com AbortError se cancelada).
   */
  async function fetchComCacheEAbort(grupo, url, opcoes = {}) {
    const {
      method = "POST",
      headers = method === "POST" ? { "Content-Type": "application/x-www-form-urlencoded" } : undefined,
      body = null,
      responseType = "text",
      ttlMs = 20000,
    } = opcoes;

    const chaveCache = `${method}|${url}|${typeof body === "string" ? body : ""}`;

    // 1. Verifica cache em memória antes de disparar rede
    if (ttlMs > 0 && cacheRequisicoes.has(chaveCache)) {
      const entrada = cacheRequisicoes.get(chaveCache);
      if (Date.now() < entrada.expiraEm) {
        return entrada.dados;
      }
      cacheRequisicoes.delete(chaveCache);
    }

    // 2. Cancela requisição anterior do mesmo grupo que ainda esteja em andamento
    if (grupo && controladoresAtivos.has(grupo)) {
      controladoresAtivos.get(grupo).abort();
    }

    const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
    if (grupo && controller) {
      controladoresAtivos.set(grupo, controller);
    }

    try {
      const fetchInit = { method, signal: controller ? controller.signal : undefined };
      if (headers) fetchInit.headers = headers;
      if (body !== null) fetchInit.body = body;

      const response = await fetch(url, fetchInit);
      if (!response.ok) {
        throw new Error(`Erro HTTP ${response.status}`);
      }

      const dados = responseType === "json" ? await response.json() : await response.text();

      // 3. Armazena no cache com limite máximo de 120 entradas para controle de memória
      if (ttlMs > 0) {
        if (cacheRequisicoes.size >= 120) {
          const primeiraChave = cacheRequisicoes.keys().next().value;
          cacheRequisicoes.delete(primeiraChave);
        }
        cacheRequisicoes.set(chaveCache, { dados, expiraEm: Date.now() + ttlMs });
      }

      return dados;
    } finally {
      if (grupo && controladoresAtivos.get(grupo) === controller) {
        controladoresAtivos.delete(grupo);
      }
    }
  }

  /**
   * Limpa o cache em memória de requisições (útil após cadastrar/alterar novos registros).
   * @param {string} [prefixo=""] Se informado, limpa apenas chaves que contenham o termo.
   */
  function limparCacheRequisicoes(prefixo = "") {
    if (!prefixo) {
      cacheRequisicoes.clear();
      return;
    }
    for (const chave of cacheRequisicoes.keys()) {
      if (chave.includes(prefixo)) {
        cacheRequisicoes.delete(chave);
      }
    }
  }

  /**
   * Remove acentos e normaliza texto para comparações de filtro instantâneo.
   * @param {string} texto
   * @returns {string}
   */
  function normalizarTexto(texto) {
    return (texto || "")
      .toString()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .trim();
  }

  /**
   * Inicializa automaticamente buscas dinâmicas (autocomplete) em qualquer campo
   * marcado com o atributo `data-sgha-autocomplete="parametro_post"`.
   *
   * Atributos suportados no <input>:
   * - data-sgha-autocomplete : nome do parâmetro enviado via POST para index.php
   * - data-sgha-target       : seletor CSS do container de resultados (ex.: #resultado_busca_x)
   * - data-sgha-value-attr   : nome do data-* lido ao selecionar um item (padrão: "nome")
   * - data-sgha-hidden       : seletor opcional de campo oculto para gravar data-id
   * - data-sgha-min          : mínimo de caracteres para disparar a consulta (padrão: 1)
   *
   * Conta com debounce, AbortController, cache TTL, estado de carregamento e
   * navegação por teclado (Setas, Enter e Escape).
   */
  function inicializarAutocompletesDeclarativos() {
    const campos = document.querySelectorAll("input[data-sgha-autocomplete]");

    campos.forEach((input) => {
      if (input.dataset.sghaAcBound === "1") return;
      input.dataset.sghaAcBound = "1";

      const paramName = input.getAttribute("data-sgha-autocomplete");
      const targetSelector = input.getAttribute("data-sgha-target");
      const valueAttr = input.getAttribute("data-sgha-value-attr") || "nome";
      const hiddenSelector = input.getAttribute("data-sgha-hidden") || "";
      const minChars = parseInt(input.getAttribute("data-sgha-min") || "1", 10);

      const resultadoBox = targetSelector ? document.querySelector(targetSelector) : null;
      const hiddenInput = hiddenSelector ? document.querySelector(hiddenSelector) : null;
      if (!paramName || !resultadoBox) return;

      const grupoAbort = `ac_${paramName}_${input.id || Math.random().toString(36).slice(2, 8)}`;
      let indiceAtivo = -1;

      const obterItens = () =>
        Array.from(resultadoBox.querySelectorAll(".list-group-item-action"));

      const atualizarDestaqueTeclado = (novoIndice) => {
        const itens = obterItens();
        itens.forEach((el) => el.classList.remove("active"));
        if (!itens.length) {
          indiceAtivo = -1;
          return;
        }
        indiceAtivo = ((novoIndice % itens.length) + itens.length) % itens.length;
        const selecionado = itens[indiceAtivo];
        selecionado.classList.add("active");
        if (typeof selecionado.scrollIntoView === "function") {
          selecionado.scrollIntoView({ block: "nearest" });
        }
      };

      const selecionarItem = (item) => {
        if (!item) return;
        const valorSelecionado =
          (item.dataset && item.dataset[valueAttr]) ||
          (item.dataset && item.dataset.nome) ||
          item.textContent.trim();

        input.value = valorSelecionado;
        if (hiddenInput && item.dataset && item.dataset.id !== undefined) {
          hiddenInput.value = item.dataset.id;
        }
        resultadoBox.innerHTML = "";
        indiceAtivo = -1;
        input.dispatchEvent(new Event("change", { bubbles: true }));
      };

      const executarBusca = debounce((termo) => {
        input.classList.add("sgha-input-loading");
        fetchComCacheEAbort(grupoAbort, "index.php", {
          body: `${encodeURIComponent(paramName)}=${encodeURIComponent(termo)}`,
          responseType: "text",
          ttlMs: 15000,
        })
          .then((html) => {
            resultadoBox.innerHTML = html;
            indiceAtivo = -1;
          })
          .catch((error) => {
            if (error && error.name === "AbortError") return;
            console.error(`Erro na busca dinâmica (${paramName}):`, error);
            resultadoBox.innerHTML =
              "<span class='list-group-item sgha-ac-empty'><i class='bi bi-exclamation-circle'></i>Não foi possível consultar no momento.</span>";
          })
          .finally(() => {
            input.classList.remove("sgha-input-loading");
          });
      }, 220);

      input.addEventListener("input", () => {
        const termo = input.value.trim();
        if (hiddenInput) hiddenInput.value = "";
        if (termo.length < minChars) {
          resultadoBox.innerHTML = "";
          indiceAtivo = -1;
          return;
        }
        executarBusca(termo);
      });

      // Navegação por teclado (setas para cima/baixo, Enter para confirmar, Esc para fechar)
      input.addEventListener("keydown", (event) => {
        const itens = obterItens();
        if (!itens.length) return;

        if (event.key === "ArrowDown") {
          event.preventDefault();
          atualizarDestaqueTeclado(indiceAtivo + 1);
        } else if (event.key === "ArrowUp") {
          event.preventDefault();
          atualizarDestaqueTeclado(indiceAtivo - 1);
        } else if (event.key === "Enter" && indiceAtivo >= 0 && itens[indiceAtivo]) {
          event.preventDefault();
          selecionarItem(itens[indiceAtivo]);
        } else if (event.key === "Escape") {
          resultadoBox.innerHTML = "";
          indiceAtivo = -1;
        }
      });

      // Seleção por clique nos resultados retornados via AJAX
      resultadoBox.addEventListener("click", (event) => {
        const item = event.target.closest(".list-group-item-action");
        if (!item) return;
        selecionarItem(item);
      });
    });
  }

  /**
   * Inicializa os botões "Carregar mais" das consultas gerais (AJAX via LIMIT/OFFSET
   * e exibição progressiva local para tabelas de auditoria).
   */
  function inicializarBotaoCarregarMais() {
    // 1. Carregamento progressivo via AJAX (SQL LIMIT/OFFSET no backend)
    document.addEventListener("click", async function (event) {
      const botao = event.target.closest(".sgha-btn-carregar-mais");
      if (!botao || botao.disabled) return;

      const tipo = botao.dataset.tipo || "";
      const tbodyId = botao.dataset.tbody || "";
      const offset = parseInt(botao.dataset.offset || "0", 10);
      const limite = parseInt(botao.dataset.limite || "20", 10);
      const origem = botao.dataset.origem || "";
      const filtros = botao.dataset.filtros || "{}";
      const tbody = document.getElementById(tbodyId);
      if (!tipo || !tbody) return;

      const textoOriginal = botao.innerHTML;
      ativarSpinner(botao, "Carregando...");

      try {
        const params = new URLSearchParams();
        params.append("carregar_mais_consulta", "1");
        params.append("tipo", tipo);
        params.append("offset", String(offset));
        params.append("limite", String(limite));
        params.append("origem", origem);
        params.append("filtros", filtros);

        const response = await fetch("index.php", {
          method: "POST",
          headers: { "Content-Type": "application/x-www-form-urlencoded" },
          body: params.toString(),
        });
        if (!response.ok) {
          throw new Error(`Erro HTTP ${response.status}`);
        }
        const data = await response.json();
        if (!data || !data.ok) {
          throw new Error(data?.mensagem || "Falha ao carregar mais registros.");
        }

        if (data.rowsHtml) {
          tbody.insertAdjacentHTML("beforeend", data.rowsHtml);
        }

        let containerModais = document.getElementById("sgha-modais-dinamicas");
        if (!containerModais) {
          containerModais = document.createElement("div");
          containerModais.id = "sgha-modais-dinamicas";
          document.body.appendChild(containerModais);
        }
        if (data.modalsHtml) {
          containerModais.insertAdjacentHTML("beforeend", data.modalsHtml);
        }

        // Atualiza contador visual e estado do botão
        const barra = botao.closest(".sgha-load-more-bar");
        const countEl = barra?.querySelector(".sgha-load-more-count");
        if (countEl) {
          countEl.textContent = String(data.novoOffset);
        }

        botao.dataset.offset = String(data.novoOffset);
        botao.dataset.total = String(data.total);

        if (data.temMais) {
          const restantes = Math.max(0, data.total - data.novoOffset);
          const proximo = Math.min(limite, restantes);
          desativarSpinner(botao);
          botao.innerHTML = `<i class="bi bi-arrow-down-circle me-1"></i>Carregar mais (+${proximo})`;
        } else {
          botao.remove();
        }

        // Inicializa tooltips nos novos elementos e notifica scripts de modais dinâmicas
        if (typeof window.bootstrap !== "undefined" && window.bootstrap.Tooltip) {
          tbody.querySelectorAll("button[title], [data-bs-toggle='tooltip']").forEach((el) => {
            if (!window.bootstrap.Tooltip.getInstance(el)) {
              new window.bootstrap.Tooltip(el, { trigger: "hover" });
            }
          });
        }

        window.dispatchEvent(
          new CustomEvent("sgha:novosRegistrosCarregados", {
            detail: { tipo, container: containerModais },
          })
        );
      } catch (err) {
        console.error("Erro ao carregar mais registros:", err);
        desativarSpinner(botao);
        botao.innerHTML = textoOriginal;
        mostrarAlerta("Não foi possível carregar mais registros no momento.", "warning");
      }
    });

    // 2. Carregamento progressivo local (ex.: grupos da linha do tempo de auditoria)
    document.addEventListener("click", function (event) {
      const botaoLocal = event.target.closest(".sgha-btn-carregar-mais-local");
      if (!botaoLocal) return;

      const lote = parseInt(botaoLocal.dataset.lote || "20", 10);
      const total = parseInt(botaoLocal.dataset.total || "0", 10);
      const ocultas = Array.from(document.querySelectorAll("tr.sgha-auditoria-extra.d-none"));
      ocultas.slice(0, lote).forEach((tr) => tr.classList.remove("d-none"));

      const restantes = Math.max(0, ocultas.length - lote);
      const exibidos = total - restantes;
      const barra = botaoLocal.closest(".sgha-load-more-bar");
      const countEl = barra?.querySelector(".sgha-load-more-count");
      if (countEl) countEl.textContent = String(exibidos);

      if (restantes > 0) {
        const proximo = Math.min(lote, restantes);
        botaoLocal.innerHTML = `<i class="bi bi-arrow-down-circle me-1"></i>Carregar mais (+${proximo})`;
      } else {
        botaoLocal.remove();
      }
    });
  }

  /**
   * Inicializa melhorias globais de interatividade em todas as páginas:
   * - Foco automático no primeiro campo visível ao abrir qualquer modal
   * - Fechamento de listas de autocomplete ao clicar fora ou pressionar ESC
   * - Filtro instantâneo para grades de cartões (Relatórios e Auditoria)
   * - Tooltips automáticos em botões de ação de tabelas
   * - Autocompletes declarativos em campos de consulta e cadastro
   */
  function inicializarInteratividadeGlobal() {
    // 1. Foco automático no primeiro campo editável ao abrir uma modal
    document.addEventListener("shown.bs.modal", function (event) {
      const modal = event.target;
      if (!modal || modal.id === "mensagemModal" || modal.id === "modalCalendario") return;
      const primeiroCampo = modal.querySelector(
        "input:not([type='hidden']):not([readonly]):not([disabled]), select:not([disabled]), textarea:not([readonly]):not([disabled])"
      );
      if (primeiroCampo) {
        setTimeout(() => primeiroCampo.focus(), 60);
      }
    });

    // 2. Fecha dropdowns de busca dinâmica (autocomplete) ao clicar fora
    document.addEventListener("click", function (event) {
      if (
        event.target.closest('[id^="resultado_busca_"]') ||
        event.target.closest(".sgha-autocomplete-wrap") ||
        event.target.closest(".input-group")
      ) {
        return;
      }
      document.querySelectorAll('[id^="resultado_busca_"], .sgha-autocomplete-list').forEach((lista) => {
        if (lista.innerHTML.trim() !== "") {
          lista.innerHTML = "";
        }
      });
    });

    // 3. Fecha dropdowns de busca dinâmica ao pressionar Escape
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape") {
        document.querySelectorAll('[id^="resultado_busca_"], .sgha-autocomplete-list').forEach((lista) => {
          lista.innerHTML = "";
        });
      }
    });

    // 4. Filtro instantâneo de cartões (páginas de Relatórios e Auditoria)
    document.querySelectorAll("[data-filter-cards]").forEach((input) => {
      const seletorAlvo = input.getAttribute("data-filter-cards");
      const grid = document.querySelector(seletorAlvo);
      if (!grid) return;

      const itens = Array.from(grid.querySelectorAll("[data-filter-item]"));
      const estadoVazio = document.createElement("div");
      estadoVazio.className = "col-12 text-center py-4 d-none";
      estadoVazio.innerHTML = `
        <div class="alert alert-light border shadow-sm d-inline-block px-4 py-3 mb-0">
          <i class="bi bi-search text-muted me-2"></i>
          Nenhuma opção encontrada para o termo pesquisado.
        </div>
      `;
      grid.appendChild(estadoVazio);

      input.addEventListener("input", () => {
        const termo = normalizarTexto(input.value);
        let visiveis = 0;

        itens.forEach((item) => {
          const textoCard = normalizarTexto(item.textContent);
          const corresponde = !termo || textoCard.includes(termo);
          item.classList.toggle("d-none", !corresponde);
          if (corresponde) visiveis++;
        });

        estadoVazio.classList.toggle("d-none", visiveis > 0);
      });
    });

    // 5. Inicializa tooltips Bootstrap nos botões com atributo title dentro de tabelas
    if (typeof window.bootstrap !== "undefined" && window.bootstrap.Tooltip) {
      document.querySelectorAll("table button[title], [data-bs-toggle='tooltip']").forEach((el) => {
        if (!window.bootstrap.Tooltip.getInstance(el)) {
          new window.bootstrap.Tooltip(el, { trigger: "hover" });
        }
      });
    }

    // 6. Inicializa campos com autocomplete declarativo (data-sgha-autocomplete)
    inicializarAutocompletesDeclarativos();

    // 7. Inicializa botões "Carregar mais" das consultas gerais
    inicializarBotaoCarregarMais();
  }

  // Namespace principal Sistema SGHA (mantém alias SG3S para retrocompatibilidade)
  const sghaApi = {
    mostrarAlerta,
    formatarMoeda,
    debounce,
    ativarSpinner,
    desativarSpinner,
    createHiddenInput,
    toggleSenha,
    toggleSenhaCampo,
    mostrarMensagemInline,
    aplicarMascaraTelefonePorTipo,
    inicializarGerenciadorTelefones,
    inicializarAutocompletesDeclarativos,
    inicializarBotaoCarregarMais,
    normalizarTexto,
    fetchComCacheEAbort,
    limparCacheRequisicoes,
  };

  window.SGHA = sghaApi;
  window.SG3S = sghaApi;

  window.mostrarAlerta = mostrarAlerta;
  window.formatarMoeda = formatarMoeda;
  window.debounce = debounce;
  window.ativarSpinner = ativarSpinner;
  window.desativarSpinner = desativarSpinner;
  window.createHiddenInput = createHiddenInput;
  window.toggleSenha = toggleSenha;
  window.toggleSenhaCampo = toggleSenhaCampo;

  document.addEventListener("DOMContentLoaded", inicializarInteratividadeGlobal);
})(window, document);
