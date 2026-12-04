// ============================================================================
// DASHBOARD ANALÍTICO E GRÁFICOS — SISTEMA SGHA
// Carrega KPIs executivos e 9 gráficos responsivos (Google Charts) na paleta
// limpa e fria (Arctic Slate & Ice Blue), com fallback inteligente de período.
// ============================================================================

google.charts.load('current', { packages: ['corechart', 'bar', 'table'], language: 'pt-BR' });
google.charts.setOnLoadCallback(initDashboard);

// Guarda os últimos dados recebidos e o ano atualmente selecionado pelo usuário (sempre inicia no ano vigente)
let ultimosDadosDashboard = null;
let anoSelecionadoDashboard = new Date().getFullYear();

function formatarBRL(valor) {
    return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

// Inicializa o dashboard apenas se os gráficos existirem na página
function initDashboard() {
    if (!document.getElementById('graficoFaturamentoMensal')) {
        return;
    }

    const selectAno = document.getElementById('filtroAnoDashboard');
    const btnAtualizar = document.getElementById('btnAtualizarDashboard');

    if (selectAno) {
        const valInicial = parseInt(selectAno.value, 10);
        if (!Number.isNaN(valInicial)) {
            anoSelecionadoDashboard = valInicial;
        }
        selectAno.addEventListener('change', () => {
            const novoAno = parseInt(selectAno.value, 10);
            if (!Number.isNaN(novoAno)) {
                anoSelecionadoDashboard = novoAno;
                atualizarDashboard();
            }
        });
    }

    if (btnAtualizar) {
        btnAtualizar.addEventListener('click', () => {
            atualizarDashboard();
        });
    }

    atualizarDashboard();

    // Redesenha os gráficos com debounce ao redimensionar a janela (responsividade real)
    const redesenharResponsivo = (typeof debounce === 'function')
        ? debounce(() => { if (ultimosDadosDashboard) renderizarTodosGraficos(ultimosDadosDashboard); }, 250)
        : () => { if (ultimosDadosDashboard) renderizarTodosGraficos(ultimosDadosDashboard); };

    window.addEventListener('resize', redesenharResponsivo);

    // Atualiza a cada 60 segundos mantendo o ano escolhido (pausado quando a aba não está visível)
    setInterval(atualizarDashboard, 60000);

    // Atualiza assim que o usuário retornar à aba
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            atualizarDashboard();
        }
    });
}

// Atualiza as opções do seletor de anos com os anos reais do banco mantendo o ano vigente sempre no topo
function sincronizarSeletorAnos(data) {
    const selectAno = document.getElementById('filtroAnoDashboard');
    const badgePeriodo = document.getElementById('badgePeriodoDashboard');
    const anoAtual = parseInt(data.anoAtual || new Date().getFullYear(), 10);
    const anoRef = parseInt(data.anoReferencia || anoAtual, 10);
    const anos = Array.isArray(data.anosDisponiveis) && data.anosDisponiveis.length
        ? data.anosDisponiveis
        : [anoAtual];

    if (selectAno) {
        const assinaturaNova = anos.join(',');
        if (selectAno.dataset.anosLoaded !== assinaturaNova) {
            selectAno.innerHTML = anos.map((ano) => {
                const rotulo = Number(ano) === anoAtual ? `${ano} (Vigente)` : `${ano}`;
                return `<option value="${ano}">${rotulo}</option>`;
            }).join('');
            selectAno.dataset.anosLoaded = assinaturaNova;
        }
        selectAno.value = String(anoRef);
    }

    if (badgePeriodo) {
        badgePeriodo.textContent = anoRef === anoAtual
            ? `Ano Vigente (${anoRef})`
            : `Histórico (${anoRef})`;
    }
}

// Atualiza os 4 cartões de KPI e os rótulos do ano de referência
function atualizarKpis(data) {
    sincronizarSeletorAnos(data);
    const ano = data.anoReferencia || new Date().getFullYear();
    document.querySelectorAll('.sgha-ano-ref').forEach((el) => {
        el.textContent = `(${ano})`;
    });

    const k = data.kpis;
    if (!k) return;

    const elFat = document.getElementById('kpiFaturamento');
    const elTicket = document.getElementById('kpiTicketMedio');
    const elLucro = document.getElementById('kpiLucro');
    const elMargem = document.getElementById('kpiMargem');
    const elPed = document.getElementById('kpiPedidos');
    const elFin = document.getElementById('kpiFinalizados');
    const elAlertas = document.getElementById('kpiAlertas');
    const elAlertasDet = document.getElementById('kpiAlertasDetalhe');

    if (elFat) elFat.textContent = formatarBRL(k.faturamento);
    if (elTicket) elTicket.textContent = `Ticket médio: ${formatarBRL(k.ticket_medio)}`;
    if (elLucro) elLucro.textContent = formatarBRL(k.lucro_bruto);
    if (elMargem) elMargem.textContent = `Margem média: ${Number(k.margem_media || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
    if (elPed) elPed.textContent = `${k.total_pedidos || 0}`;
    if (elFin) elFin.textContent = `Finalizados: ${k.finalizados || 0}`;

    const totalAlertas = (k.pedidos_em_espera || 0) + (k.estoque_baixo || 0);
    if (elAlertas) elAlertas.textContent = String(totalAlertas);
    if (elAlertasDet) elAlertasDet.textContent = `${k.pedidos_em_espera || 0} em espera · ${k.estoque_baixo || 0} estoque baixo`;
}

// Renderiza todos os gráficos disponíveis a partir do objeto de dados recebido
function renderizarTodosGraficos(data) {
    atualizarKpis(data);

    if (document.getElementById('graficoLucroMensal')) {
        desenharLucroMensal(data.faturamentoELucroMensal || [], data.anoReferencia);
    }
    if (document.getElementById('graficoStatusPedidos')) {
        desenharStatusPedidos(data.statusPedidos || []);
    }
    if (document.getElementById('graficoEstoquePorTipo')) {
        desenharEstoquePorTipo(data.estoquePorTipo || []);
    }
    if (data.faturamentoMensal) {
        desenharFaturamentoMensal(data.faturamentoMensal, data.anoReferencia);
    }
    if (data.produtosMaisVendidos) {
        desenharProdutosMaisVendidos(data.produtosMaisVendidos);
    }
    if (data.formasPagamentoMaisUsadas) {
        desenharFormasPagamento(data.formasPagamentoMaisUsadas);
    }
    if (data.pedidosRecentes) {
        desenharPedidosRecentes(data.pedidosRecentes, Boolean(data.pedidosRecentesHistorico), data.anoReferencia);
    }
    if (data.clientesQueMaisCompram) {
        desenharClientesQueMaisCompraram(data.clientesQueMaisCompram);
    }
    if (data.pedidosPorMes) {
        desenharPedidosPorMes(data.pedidosPorMes, data.anoReferencia);
    }
}

// Exibe mensagem amigável quando não há registros para o gráfico
function exibirEstadoVazioGrafico(elementId, mensagem) {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.innerHTML = `
        <div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5">
            <i class="bi bi-bar-chart fs-1 opacity-50 mb-2"></i>
            <p class="mb-0 small">${mensagem}</p>
        </div>
    `;
}

// Função principal que busca dados do ano selecionado e desenha gráficos (com AbortController)
function atualizarDashboard() {
    if (document.hidden) return;

    const bodyPost = `action=dashboardDados&ano=${encodeURIComponent(anoSelecionadoDashboard)}`;

    const requisicao = (window.SGHA && typeof window.SGHA.fetchComCacheEAbort === "function")
        ? window.SGHA.fetchComCacheEAbort("dashboard_dados", "index.php", {
            body: bodyPost,
            responseType: "json",
            ttlMs: 0,
        })
        : fetch("index.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: bodyPost
        }).then(response => response.json());

    requisicao
        .then(data => {
            ultimosDadosDashboard = data;
            renderizarTodosGraficos(data);
        })
        .catch(error => {
            if (error && error.name === "AbortError") return;
            console.error('Erro ao carregar dados do dashboard:', error);
        });
}

// ===== Funções para desenhar os gráficos =====

// NOVO 1: Faturamento vs. Lucro Bruto Mensal - Colunas agrupadas
function desenharLucroMensal(dados, ano) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoLucroMensal', 'Nenhum faturamento finalizado registrado no período.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Mês');
    dataTable.addColumn('number', 'Faturamento (R$)');
    dataTable.addColumn('number', 'Lucro Bruto (R$)');

    dados.forEach(item => {
        dataTable.addRow([
            obterNomeMes(item.mes),
            parseFloat(item.faturamento || 0),
            parseFloat(item.lucro_bruto || 0)
        ]);
    });

    let options = {
        title: `Faturamento vs. Lucro Bruto (${ano || ''})`,
        height: 340,
        legend: { position: 'bottom' },
        vAxis: { title: 'Valor (R$)', format: 'currency', gridlines: { color: '#eef2f6' } },
        hAxis: { title: 'Mês' },
        colors: ['#0284c7', '#0d9488'],
        chartArea: { width: '82%', height: '68%' }
    };

    let chart = new google.visualization.ColumnChart(document.getElementById('graficoLucroMensal'));
    chart.draw(dataTable, options);
}

// NOVO 2: Distribuição de Pedidos por Status - Rosca
function desenharStatusPedidos(dados) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoStatusPedidos', 'Nenhum pedido registrado no período.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Status');
    dataTable.addColumn('number', 'Pedidos');

    const corPorStatus = {
        'Finalizado': '#0f766e',
        'Aguardando Pagamento': '#0284c7',
        'Pendente': '#64748b',
        'Cancelado': '#b91c1c'
    };
    const cores = [];

    dados.forEach(item => {
        dataTable.addRow([item.status_pedido, parseInt(item.quantidade, 10)]);
        cores.push(corPorStatus[item.status_pedido] || '#38bdf8');
    });

    let options = {
        height: 340,
        pieHole: 0.52,
        legend: { position: 'bottom' },
        colors: cores,
        chartArea: { width: '90%', height: '74%' }
    };

    let chart = new google.visualization.PieChart(document.getElementById('graficoStatusPedidos'));
    chart.draw(dataTable, options);
}

// NOVO 3: Estoque Atual por Tipo de Produto - Barra horizontal
function desenharEstoquePorTipo(dados) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoEstoquePorTipo', 'Nenhum produto em estoque cadastrado.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Tipo');
    dataTable.addColumn('number', 'Estoque (m)');

    dados.forEach(item => {
        dataTable.addRow([item.nome_tipo, parseFloat(item.total_metros || 0)]);
    });

    let options = {
        height: 340,
        legend: { position: 'none' },
        hAxis: { title: 'Metros disponíveis (m)', gridlines: { color: '#eef2f6' } },
        vAxis: { title: 'Tipo de Produto' },
        colors: ['#0f766e'],
        chartArea: { width: '72%', height: '74%' }
    };

    let chart = new google.visualization.BarChart(document.getElementById('graficoEstoquePorTipo'));
    chart.draw(dataTable, options);
}

// Faturamento Mensal - Coluna
function desenharFaturamentoMensal(dados, ano) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoFaturamentoMensal', 'Nenhum faturamento registrado no período.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Mês');
    dataTable.addColumn('number', 'Faturamento (R$)');

    dados.forEach(item => {
        dataTable.addRow([obterNomeMes(item.mes), parseFloat(item.faturamento)]);
    });

    let options = {
        title: `Faturamento Mensal (${ano || ''})`,
        height: 340,
        legend: { position: 'none' },
        vAxis: { title: 'Faturamento (R$)', format: 'currency', gridlines: { color: '#eef2f6' } },
        hAxis: { title: 'Mês' },
        colors: ['#0284c7'],
        chartArea: { width: '80%', height: '70%' }
    };

    let chart = new google.visualization.ColumnChart(document.getElementById('graficoFaturamentoMensal'));
    chart.draw(dataTable, options);
}

// Produtos Mais Vendidos - Barra
function desenharProdutosMaisVendidos(dados) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoProdutosMaisVendidos', 'Nenhuma venda de produto registrada.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Produto');
    dataTable.addColumn('number', 'Quantidade (m)');

    dados.forEach(item => {
        dataTable.addRow([item.nome_produto, parseFloat(item.total_vendido)]);
    });

    let options = {
        height: 340,
        legend: { position: 'none' },
        vAxis: { title: 'Produto' },
        hAxis: { title: 'Quantidade (m)', gridlines: { color: '#eef2f6' } },
        colors: ['#0891b2'],
        chartArea: { width: '68%', height: '74%' }
    };

    let chart = new google.visualization.BarChart(document.getElementById('graficoProdutosMaisVendidos'));
    chart.draw(dataTable, options);
}

// Formas de Pagamento Mais Usadas - Rosca (Top 6 + Outras)
function desenharFormasPagamento(dados) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoFormasPagamento', 'Nenhum pedido com forma de pagamento registrada.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Forma de Pagamento');
    dataTable.addColumn('number', 'Qtd de Pedidos');

    dados.forEach(item => {
        dataTable.addRow([item.descricao, parseInt(item.quantidade, 10)]);
    });

    let options = {
        height: 340,
        pieHole: 0.48,
        legend: { position: 'right' },
        chartArea: { width: '90%', height: '78%' },
        colors: ['#0284c7', '#0d9488', '#334155', '#38bdf8', '#64748b', '#0e7490', '#94a3b8']
    };

    let chart = new google.visualization.PieChart(document.getElementById('graficoFormasPagamento'));
    chart.draw(dataTable, options);
}

// Função auxiliar para nome dos meses
function obterNomeMes(numero) {
    const meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    return meses[numero - 1] || numero;
}

// Pedidos Recentes (últimos 7 dias no ano vigente, ou últimos 10 dias ativos ao escolher um ano anterior)
function desenharPedidosRecentes(dados, historico, ano) {
    const tituloEl = document.getElementById('tituloPedidosRecentes');
    if (tituloEl) {
        tituloEl.textContent = historico
            ? `Últimos Dias com Movimentação (${ano || ''})`
            : 'Pedidos Recentes (Últimos 7 dias)';
    }

    if (!dados.length) {
        const msgVazia = historico
            ? `Nenhum pedido registrado em ${ano || 'este período'}.`
            : 'Nenhum pedido registrado nos últimos 7 dias.';
        return exibirEstadoVazioGrafico('graficoPedidosRecentes', msgVazia);
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Data');
    dataTable.addColumn('number', 'Valor Total (R$)');
    dataTable.addColumn({ type: 'string', role: 'tooltip' });

    let dadosConvertidos = dados.map(item => {
        let somenteData = String(item.data_pedido).split(' ')[0];
        let partes = somenteData.split('-');
        let ano = parseInt(partes[0], 10);
        let mes = parseInt(partes[1], 10);
        let dia = parseInt(partes[2], 10);

        let dataReal = new Date(ano, mes - 1, dia);
        let dataFormatada = `${String(dia).padStart(2, '0')} ${obterNomeMes(mes)}`;
        let valor = parseFloat(item.valor_total || 0);
        let qtd = parseInt(item.qtd_pedidos || 1, 10);

        let tooltip = `${String(dia).padStart(2, '0')}/${String(mes).padStart(2, '0')}/${ano}\n${qtd} pedido(s) · ${formatarBRL(valor)}`;

        return { dataReal, dataFormatada, valor, tooltip };
    });

    dadosConvertidos.sort((a, b) => a.dataReal - b.dataReal);

    dadosConvertidos.forEach(item => {
        dataTable.addRow([item.dataFormatada, item.valor, item.tooltip]);
    });

    let options = {
        height: 340,
        legend: { position: 'none' },
        pointSize: 6,
        colors: ['#0369a1'],
        hAxis: {
            title: 'Data',
            textStyle: { fontSize: 12 }
        },
        vAxis: {
            title: 'Valor Total (R$)',
            format: 'currency',
            gridlines: { color: '#eef2f6' }
        },
        chartArea: { width: '84%', height: '70%' },
        areaOpacity: 0.22
    };

    let chart = new google.visualization.AreaChart(
        document.getElementById('graficoPedidosRecentes')
    );
    chart.draw(dataTable, options);
}

// Clientes que mais compraram - Barra
function desenharClientesQueMaisCompraram(dados) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoClientesQueMaisCompraram', 'Nenhuma compra de cliente registrada.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Cliente');
    dataTable.addColumn('number', 'Total Comprado (R$)');

    dados.forEach(item => {
        dataTable.addRow([item.nome_fantasia, parseFloat(item.total_comprado)]);
    });

    let options = {
        height: 340,
        legend: { position: 'none' },
        hAxis: { title: 'Valor (R$)', format: 'currency', gridlines: { color: '#eef2f6' } },
        vAxis: { title: 'Cliente' },
        colors: ['#334155'],
        chartArea: { width: '68%', height: '74%' }
    };

    let chart = new google.visualization.BarChart(document.getElementById('graficoClientesQueMaisCompraram'));
    chart.draw(dataTable, options);
}

// Pedidos por Mês - Coluna empilhada (Finalizados, Abertos, Cancelados)
function desenharPedidosPorMes(dados, ano) {
    if (!dados.length) {
        return exibirEstadoVazioGrafico('graficoPedidosPorMes', 'Nenhum pedido registrado no período.');
    }
    let dataTable = new google.visualization.DataTable();
    dataTable.addColumn('string', 'Mês');
    dataTable.addColumn('number', 'Finalizados');
    dataTable.addColumn('number', 'Em Aberto');
    dataTable.addColumn('number', 'Cancelados');

    dados.forEach(item => {
        dataTable.addRow([
            obterNomeMes(item.mes),
            parseInt(item.pedidos_finalizados || 0, 10),
            parseInt(item.pedidos_abertos || 0, 10),
            parseInt(item.pedidos_cancelados || 0, 10)
        ]);
    });

    let options = {
        title: `Pedidos por Mês (${ano || ''})`,
        height: 340,
        isStacked: true,
        hAxis: { title: 'Mês' },
        vAxis: { title: 'Quantidade de Pedidos', format: '#,###', gridlines: { color: '#eef2f6' } },
        colors: ['#0f766e', '#0284c7', '#94a3b8'],
        legend: { position: 'bottom' },
        chartArea: { width: '80%', height: '66%' }
    };

    let chart = new google.visualization.ColumnChart(document.getElementById('graficoPedidosPorMes'));
    chart.draw(dataTable, options);
}
