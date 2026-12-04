// ===================================================================
// FUNÇÕES DE BUSCA DE CEP (ViaCEP)
// Utiliza mostrarAlerta() e debounce() centralizados em assets/js/utils.js.
// ===================================================================

/**
 * Helper para limpar os campos de endereço de um formulário.
 * @param {string} [sufixo=""] O sufixo do ID do formulário (ex: "_cliente" ou "").
 */
function limparCamposEndereco(sufixo = "") {
    // Busca os campos de forma segura
    const cidadeInput = document.getElementById("cidade" + sufixo);
    const estadoInput = document.getElementById("estado" + sufixo);
    const bairroInput = document.getElementById("bairro" + sufixo);
    const complementoInput = document.getElementById("complemento" + sufixo);

    if (cidadeInput) cidadeInput.value = "";
    if (estadoInput) estadoInput.value = "";
    if (bairroInput) bairroInput.value = "";
    if (complementoInput) complementoInput.value = "";
}

// ===================================================================
// FUNÇÃO PRINCIPAL DA BUSCA DE CEP
// ===================================================================

/**
 * Função principal que aplica a busca de CEP otimizada com debounce.
 */
function aplicarBuscaCepDinamico() {

    // 1. A lógica de busca é criada UMA VEZ e debounced.
    const debouncedBuscaCep = debounce(async (event) => {
        const cepInput = event.target;
        const cep = cepInput.value.replace(/\D/g, "");
        const sufixo = cepInput.id.replace("cep", "");

        // Pega os campos relacionados
        const cidadeInput = document.getElementById("cidade" + sufixo);
        const estadoInput = document.getElementById("estado" + sufixo);
        const bairroInput = document.getElementById("bairro" + sufixo);
        const complementoInput = document.getElementById("complemento" + sufixo);

        // Agrupa os campos que serão desabilitados
        const camposEndereco = [cidadeInput, estadoInput, bairroInput, complementoInput].filter(Boolean);

        // Se o CEP está vazio, limpa os campos e sai.
        if (cep.length === 0) {
            limparCamposEndereco(sufixo);
            return;
        }

        // Se o CEP não tem 8 dígitos, limpa (caso o usuário esteja apagando) e sai.
        if (cep.length !== 8) {
            limparCamposEndereco(sufixo);
            return; // Não faz a busca
        }

        // 2. Inicia o estado de "carregando" (UX)
        cepInput.disabled = true;
        camposEndereco.forEach(input => input.disabled = true);
        ativarSpinner(cepInput);

        try {
            // Usa cache em memória (5 minutos) + AbortController via utils.js para evitar chamadas repetidas ao ViaCEP
            const data = (window.SGHA && typeof window.SGHA.fetchComCacheEAbort === "function")
                ? await window.SGHA.fetchComCacheEAbort(`viacep_${cepInput.id}`, `https://viacep.com.br/ws/${cep}/json/`, {
                    method: "GET",
                    responseType: "json",
                    ttlMs: 300000,
                })
                : await (async () => {
                    const response = await fetch(`https://viacep.com.br/ws/${cep}/json/`);
                    if (!response.ok) throw new Error(`Erro de rede: ${response.statusText}`);
                    return await response.json();
                })();

            if (data.erro) {
                limparCamposEndereco(sufixo);
                mostrarAlerta("CEP não encontrado.", "warning");
                cepInput.focus(); // Devolve o foco ao CEP
            } else {
                // 3. Preenche os campos com sucesso
                if (cidadeInput) cidadeInput.value = data.localidade || "";
                if (estadoInput) estadoInput.value = data.uf || "";
                if (bairroInput) bairroInput.value = data.bairro || "";

                // Melhoria: Popula o logradouro e o complemento (se houver)
                let logradouroCompleto = data.logradouro || "";
                if (data.complemento && data.complemento !== "...") {
                    logradouroCompleto += ` - ${data.complemento}`;
                }

                // Note: Você está colocando o LOGRADOURO no campo COMPLEMENTO.
                // Se isso estiver correto, mantemos.
                if (complementoInput) complementoInput.value = logradouroCompleto;

                // 4. Move o foco para o próximo campo (UX)
                if (complementoInput) {
                    complementoInput.focus();
                }
            }
        } catch (error) {
            if (error && error.name === "AbortError") return;
            console.error("Falha ao buscar CEP:", error);
            limparCamposEndereco(sufixo);
            mostrarAlerta("Erro ao buscar o endereço. Verifique o CEP e tente novamente.", "danger");
        } finally {
            // 5. Remove o estado de "carregando" (SEMPRE executa)
            desativarSpinner(cepInput);
            cepInput.disabled = false;
            camposEndereco.forEach(input => input.disabled = false);
        }
    }, 400);

    // 6. Aplica o listener debounced a todos os campos .cep
    document.querySelectorAll(".cep").forEach((cepInput) => {
        // Evita duplicar listeners caso a inicialização seja chamada novamente
        if (cepInput.dataset.cepInicializado) return;
        cepInput.dataset.cepInicializado = "1";
        cepInput.addEventListener("input", debouncedBuscaCep);
    });
}

// Inicializa ao carregar
document.addEventListener("DOMContentLoaded", aplicarBuscaCepDinamico);
