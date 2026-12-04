// ============================================================================
// SCRIPT DE NOTIFICAÇÕES ADAPTATIVAS EM TEMPO REAL — SISTEMA SGHA
// - 1 única requisição JSON combinada (buscarNotificacoesCombinadas)
// - Layout adaptativo à quantidade de pedidos/produtos: exibe resumo compacto,
//   abas de filtro (Todos / Pedidos / Estoque) e paginação incremental interna
//   ("Mostrar mais") para nunca gerar listas gigantes ou quebrar o layout.
// ============================================================================

document.addEventListener("DOMContentLoaded", () => {
  const contador = document.getElementById("contadorNotificacoes");
  const listaNotificacoes = document.getElementById("listaNotificacoes");
  const sino = document.querySelector(".nav-item.dropdown .fa-bell");
  if (!contador || !listaNotificacoes) return;

  const ITENS_INICIAIS_POR_SECAO = 5;
  const INCREMENTO_CARREGAR = 10;

  let ultimoTotal = 0;
  let abaAtiva = "pedidos"; // 'pedidos' | 'estoque'
  let limitePedidos = ITENS_INICIAIS_POR_SECAO;
  let limiteProdutos = ITENS_INICIAIS_POR_SECAO;
  let ultimoEstado = {
    produtos: [],
    pedidos: { lista: [], contagem: { Pendente: 0, "Aguardando Pagamento": 0 } },
  };

  // Escapa texto para evitar injeção HTML nos itens dinâmicos
  function escaparHtml(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  // Impede que cliques nos controles internos (abas e "Mostrar mais") fechem o dropdown
  listaNotificacoes.addEventListener("click", (event) => {
    const btnAba = event.target.closest("[data-notif-tab]");
    if (btnAba) {
      event.preventDefault();
      event.stopPropagation();
      abaAtiva = btnAba.getAttribute("data-notif-tab") || "pedidos";
      renderizarDropdown();
      return;
    }

    const btnMais = event.target.closest("[data-notif-more]");
    if (btnMais) {
      event.preventDefault();
      event.stopPropagation();
      const tipo = btnMais.getAttribute("data-notif-more");
      if (tipo === "pedidos") {
        limitePedidos += INCREMENTO_CARREGAR;
      } else if (tipo === "produtos") {
        limiteProdutos += INCREMENTO_CARREGAR;
      } else if (tipo === "recolher-pedidos") {
        limitePedidos = ITENS_INICIAIS_POR_SECAO;
      } else if (tipo === "recolher-produtos") {
        limiteProdutos = ITENS_INICIAIS_POR_SECAO;
      }
      renderizarDropdown();
      return;
    }

    // Não fecha ao clicar em cabeçalhos ou área de resumo
    if (!event.target.closest("a[href]")) {
      event.stopPropagation();
    }
  });

  // Renderiza o dropdown adaptando-se ao volume de registros
  function renderizarDropdown() {
    const produtos = Array.isArray(ultimoEstado.produtos) ? ultimoEstado.produtos : [];
    const pedidosLista = Array.isArray(ultimoEstado.pedidos?.lista) ? ultimoEstado.pedidos.lista : [];
    const contagem = ultimoEstado.pedidos?.contagem || { Pendente: 0, "Aguardando Pagamento": 0 };

    const totalProdutos = produtos.length;
    const totalPedidos = pedidosLista.length;
    const totalGeral = totalProdutos + totalPedidos;

    // Garante que a aba ativa exiba conteúdo quando a outra estiver vazia
    if (abaAtiva === "pedidos" && totalPedidos === 0 && totalProdutos > 0) {
      abaAtiva = "estoque";
    } else if (abaAtiva === "estoque" && totalProdutos === 0 && totalPedidos > 0) {
      abaAtiva = "pedidos";
    }

    // Atualiza o badge do sino (compacto com 99+ para não quebrar a navbar)
    contador.textContent = totalGeral > 99 ? "99+" : String(totalGeral);
    contador.style.display = totalGeral > 0 ? "inline-block" : "none";

    // Cabeçalho fixo + resumo rápido
    let html = `
      <li class="sgha-notif-header">
        <div class="d-flex align-items-center justify-content-between gap-2">
          <span class="fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-bell-fill text-primary"></i> Notificações
          </span>
          <span class="badge rounded-pill bg-primary">${totalGeral}</span>
        </div>
    `;

    if (totalGeral > 0) {
      // Chips de resumo compacto (mostram o panorama sem precisar rolar dezenas de itens)
      html += `
        <div class="sgha-notif-summary mt-2">
          ${contagem["Pendente"] > 0 ? `<span class="sgha-notif-chip sgha-notif-chip--warn"><i class="bi bi-clock"></i>${contagem["Pendente"]} pend.</span>` : ""}
          ${contagem["Aguardando Pagamento"] > 0 ? `<span class="sgha-notif-chip sgha-notif-chip--info"><i class="bi bi-hourglass-split"></i>${contagem["Aguardando Pagamento"]} aguard.</span>` : ""}
          ${totalProdutos > 0 ? `<span class="sgha-notif-chip sgha-notif-chip--danger"><i class="bi bi-box-seam"></i>${totalProdutos} estoque</span>` : ""}
        </div>
        <div class="sgha-notif-tabs mt-2" role="tablist">
          <button type="button" class="sgha-notif-tab ${abaAtiva === "pedidos" ? "active" : ""}" data-notif-tab="pedidos">
            <i class="bi bi-receipt"></i> Pedidos <span>${totalPedidos}</span>
          </button>
          <button type="button" class="sgha-notif-tab ${abaAtiva === "estoque" ? "active" : ""}" data-notif-tab="estoque">
            <i class="bi bi-box-seam"></i> Estoque <span>${totalProdutos}</span>
          </button>
        </div>
      `;
    }
    html += `</li>`;

    if (totalGeral === 0) {
      html += `
        <li class="text-center text-muted py-4 px-3">
          <i class="bi bi-check-circle-fill fs-3 text-success d-block mb-1"></i>
          <div class="fw-semibold text-dark small">Tudo em dia!</div>
          <small class="text-muted">Nenhuma pendência no momento.</small>
        </li>
      `;
      listaNotificacoes.innerHTML = html;
      return;
    }

    // Corpo com rolagem limitada (nunca cresce além da viewport)
    html += `<li class="sgha-notif-scroll">`;

    const mostrarPedidos = abaAtiva === "pedidos" && totalPedidos > 0;
    const mostrarProdutos = abaAtiva === "estoque" && totalProdutos > 0;

    if (mostrarPedidos) {
      const visiveis = pedidosLista.slice(0, limitePedidos);
      const restantes = totalPedidos - visiveis.length;

      html += `
        <div class="sgha-notif-group-title">
          <span><i class="bi bi-receipt me-1 text-primary"></i>Pedidos em Espera</span>
          <span class="text-muted">${visiveis.length} de ${totalPedidos}</span>
        </div>
      `;

      visiveis.forEach((ped) => {
        const isPend = ped.status_pedido === "Pendente";
        const badgeCls = isPend ? "sgha-notif-pill--warn" : "sgha-notif-pill--info";
        const labelStatus = isPend ? "Pendente" : "Aguard. Pgto";
        html += `
          <div class="pedido-item sgha-notif-item"
               data-numero-pedido="${escaparHtml(ped.numero_pedido)}"
               data-nome-cliente="${escaparHtml(ped.nome_cliente)}"
               data-status="${escaparHtml(ped.status_pedido)}">
            <div class="sgha-notif-item-body">
              <div class="sgha-notif-item-title text-truncate">
                <i class="bi bi-file-earmark-text text-primary me-1"></i>Pedido #${escaparHtml(ped.numero_pedido)}
              </div>
              <div class="sgha-notif-item-sub text-truncate">${escaparHtml(ped.nome_cliente)}</div>
            </div>
            <span class="sgha-notif-pill ${badgeCls}">${labelStatus}</span>
          </div>
        `;
      });

      if (restantes > 0) {
        html += `
          <button type="button" class="sgha-notif-more-btn" data-notif-more="pedidos">
            <i class="bi bi-plus-circle me-1"></i>Mostrar mais pedidos (+${restantes} restante${restantes > 1 ? "s" : ""})
          </button>
        `;
      } else if (totalPedidos > ITENS_INICIAIS_POR_SECAO) {
        html += `
          <button type="button" class="sgha-notif-more-btn" data-notif-more="recolher-pedidos">
            <i class="bi bi-chevron-up me-1"></i>Mostrar menos
          </button>
        `;
      }
    }

    if (mostrarProdutos) {
      const visiveisProd = produtos.slice(0, limiteProdutos);
      const restantesProd = totalProdutos - visiveisProd.length;

      html += `
        <div class="sgha-notif-group-title">
          <span><i class="bi bi-exclamation-triangle me-1 text-danger"></i>Estoque Baixo</span>
          <span class="text-muted">${visiveisProd.length} de ${totalProdutos}</span>
        </div>
      `;

      visiveisProd.forEach((prod) => {
        const atual = Number(prod.quantidade || 0).toLocaleString("pt-BR", { maximumFractionDigits: 2 });
        const minimo = Number(prod.quantidade_minima || 0).toLocaleString("pt-BR", { maximumFractionDigits: 2 });
        html += `
          <div class="produto-item sgha-notif-item"
               data-nome="${escaparHtml(prod.nome_produto)}"
               data-estoque-atual="${escaparHtml(prod.quantidade)}"
               data-estoque-minimo="${escaparHtml(prod.quantidade_minima)}">
            <div class="sgha-notif-item-body">
              <div class="sgha-notif-item-title text-truncate">
                <i class="bi bi-box-seam text-secondary me-1"></i>${escaparHtml(prod.nome_produto)}
              </div>
              <div class="sgha-notif-item-sub">Mínimo: ${minimo} m</div>
            </div>
            <span class="sgha-notif-pill sgha-notif-pill--danger">${atual} m</span>
          </div>
        `;
      });

      if (restantesProd > 0) {
        html += `
          <button type="button" class="sgha-notif-more-btn" data-notif-more="produtos">
            <i class="bi bi-plus-circle me-1"></i>Mostrar mais produtos (+${restantesProd} restante${restantesProd > 1 ? "s" : ""})
          </button>
        `;
      } else if (totalProdutos > ITENS_INICIAIS_POR_SECAO) {
        html += `
          <button type="button" class="sgha-notif-more-btn" data-notif-more="recolher-produtos">
            <i class="bi bi-chevron-up me-1"></i>Mostrar menos
          </button>
        `;
      }
    }

    if (!mostrarPedidos && !mostrarProdutos) {
      html += `
        <div class="text-center text-muted py-3 small">
          Nenhum item nesta categoria.
        </div>
      `;
    }

    html += `</li>`;

    // Rodapé com atalhos diretos
    html += `
      <li class="sgha-notif-footer">
        <a href="index.php?pedido" class="btn btn-sm btn-outline-primary flex-fill"><i class="bi bi-receipt me-1"></i>Pedidos</a>
        <a href="index.php?produto" class="btn btn-sm btn-outline-secondary flex-fill"><i class="bi bi-box-seam me-1"></i>Estoque</a>
      </li>
    `;

    listaNotificacoes.innerHTML = html;
  }

  // Busca dados combinados em 1 requisição HTTP
  async function buscarNotificacoesCombinadas() {
    try {
      if (window.SGHA && typeof window.SGHA.fetchComCacheEAbort === "function") {
        return await window.SGHA.fetchComCacheEAbort("notificacoes_globais", "index.php", {
          body: "buscarNotificacoesCombinadas=1",
          responseType: "json",
          ttlMs: 0,
        });
      }
      const response = await fetch("index.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "buscarNotificacoesCombinadas=1",
      });
      if (!response.ok) return null;
      return await response.json();
    } catch (error) {
      if (error && error.name === "AbortError") return null;
      console.error("Erro ao buscar notificações:", error);
      return null;
    }
  }

  async function atualizarNotificacoes() {
    if (document.hidden) return;

    const resultado = await buscarNotificacoesCombinadas();
    if (!resultado) return;

    ultimoEstado = {
      produtos: Array.isArray(resultado.produtos) ? resultado.produtos : [],
      pedidos: resultado.pedidos || { lista: [], contagem: { Pendente: 0, "Aguardando Pagamento": 0 } },
    };

    const totalAtual = ultimoEstado.produtos.length + (ultimoEstado.pedidos.lista?.length || 0);
    if (sino && totalAtual > ultimoTotal) {
      sino.classList.add("animate__animated", "animate__tada");
      setTimeout(() => sino.classList.remove("animate__animated", "animate__tada"), 1000);
    }
    ultimoTotal = totalAtual;

    renderizarDropdown();
  }

  atualizarNotificacoes();
  setInterval(atualizarNotificacoes, 30000);

  document.addEventListener("visibilitychange", () => {
    if (!document.hidden) {
      atualizarNotificacoes();
    }
  });
});
