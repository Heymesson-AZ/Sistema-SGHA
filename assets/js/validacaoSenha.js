// ============================================================================
// VALIDAÇÃO DINÂMICA DE POLÍTICA DE SENHAS - SISTEMA SGHA
// Política: entre 8 e 12 caracteres (sem espaços), pelo menos 1 letra
// maiúscula, 1 número e 1 símbolo.
// Também valida o campo obrigatório "senha_atual" nas modais de alteração
// e utiliza delegação de eventos para funcionar em modais carregadas via AJAX.
// ============================================================================

document.addEventListener("DOMContentLoaded", () => {
    // Expressão regular das regras da senha (8 a 12 caracteres, sem espaços, maiúscula, número e símbolo)
    const senhaRegex = /^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])[^\s]{8,12}$/;

    /**
     * Avalia cada critério da política de senha individualmente para feedback em tempo real.
     */
    function avaliarRequisitosSenha(valor) {
        return {
            tamanho: valor.length >= 8 && valor.length <= 12 && !/\s/.test(valor),
            maiuscula: /[A-Z]/.test(valor),
            numero: /\d/.test(valor),
            simbolo: /[^A-Za-z0-9\s]/.test(valor),
        };
    }

    /**
     * Exibe uma mensagem dinâmica abaixo do grupo do campo.
     */
    function mostrarMensagem(campo, mensagem, tipo = "erro") {
        const inputGroup = campo.closest(".input-group") || campo;
        const wrapper = inputGroup.parentElement;
        if (!wrapper) return;

        let feedback = wrapper.querySelector(".senha-feedback");

        if (!feedback) {
            feedback = document.createElement("div");
            feedback.classList.add("senha-feedback", "mt-1", "small", "fw-medium");
            inputGroup.insertAdjacentElement("afterend", feedback);
        }

        const corClasse = tipo === "erro" ? "text-danger" : "text-success";
        feedback.classList.remove("text-danger", "text-success");
        feedback.classList.add(corClasse);
        feedback.textContent = mensagem;
    }

    /**
     * Limpa mensagem de feedback do campo.
     */
    function limparMensagem(campo) {
        const inputGroup = campo.closest(".input-group") || campo;
        const wrapper = inputGroup.parentElement;
        if (!wrapper) return;
        const feedback = wrapper.querySelector(".senha-feedback");
        if (feedback) feedback.textContent = "";
    }

    /**
     * Renderiza/atualiza checklist visual interativo dos requisitos de senha.
     */
    function atualizarChecklistSenha(campo, valor) {
        const inputGroup = campo.closest(".input-group") || campo;
        const wrapper = inputGroup.parentElement;
        if (!wrapper) return;

        let checklist = wrapper.querySelector(".sgha-senha-checklist");
        if (!valor) {
            if (checklist) checklist.remove();
            return;
        }

        if (!checklist) {
            checklist = document.createElement("div");
            checklist.className = "sgha-senha-checklist d-flex flex-wrap gap-1 mt-2";
            const feedback = wrapper.querySelector(".senha-feedback");
            if (feedback) {
                feedback.insertAdjacentElement("afterend", checklist);
            } else {
                inputGroup.insertAdjacentElement("afterend", checklist);
            }
        }

        const r = avaliarRequisitosSenha(valor);
        const itens = [
            { ok: r.tamanho, texto: "8–12 caracteres" },
            { ok: r.maiuscula, texto: "1 maiúscula" },
            { ok: r.numero, texto: "1 número" },
            { ok: r.simbolo, texto: "1 símbolo" },
        ];

        checklist.innerHTML = itens
            .map((item) => {
                const badgeClass = item.ok
                    ? "bg-success bg-opacity-10 text-success border border-success-subtle"
                    : "bg-light text-muted border";
                const icone = item.ok ? "bi-check-circle-fill" : "bi-circle";
                return `<span class="badge rounded-pill fw-normal px-2 py-1 ${badgeClass}"><i class="bi ${icone} me-1"></i>${item.texto}</span>`;
            })
            .join("");
    }

    /**
     * Valida senha atual (quando presente), nova senha e confirmação.
     */
    function validarCamposSenha(form, isSubmit = false) {
        const senhaInput = form.querySelector('input[name="senha"]');
        const confInput = form.querySelector('input[name="confSenha"]');
        const senhaAtualInput = form.querySelector('input[name="senha_atual"]');
        if (!senhaInput || !confInput) return true;

        let valido = true;

        // === VALIDA SENHA ATUAL DO USUÁRIO LOGADO (obrigatória na alteração de senha) ===
        if (senhaAtualInput) {
            if (senhaAtualInput.value.trim() === "") {
                if (isSubmit) {
                    mostrarMensagem(senhaAtualInput, "Informe sua senha atual para confirmar a alteração.", "erro");
                } else {
                    limparMensagem(senhaAtualInput);
                }
                valido = false;
            } else {
                limparMensagem(senhaAtualInput);
            }
        }

        // === VALIDA SENHA PRINCIPAL ===
        const valorSenha = senhaInput.value;
        if (valorSenha.trim() === "") {
            if (isSubmit) mostrarMensagem(senhaInput, "Este campo é obrigatório.", "erro");
            else limparMensagem(senhaInput);
            atualizarChecklistSenha(senhaInput, "");
            valido = false;
        } else if (!senhaRegex.test(valorSenha)) {
            mostrarMensagem(
                senhaInput,
                "A senha deve ter entre 8 e 12 caracteres (sem espaços), com maiúscula, número e símbolo.",
                "erro"
            );
            atualizarChecklistSenha(senhaInput, valorSenha);
            valido = false;
        } else {
            mostrarMensagem(senhaInput, "Senha válida ✓", "sucesso");
            atualizarChecklistSenha(senhaInput, valorSenha);
        }

        // === VALIDA CONFIRMAÇÃO ===
        if (confInput.value.trim() === "") {
            if (isSubmit) mostrarMensagem(confInput, "Este campo é obrigatório.", "erro");
            else limparMensagem(confInput);
            valido = false;
        } else if (confInput.value !== valorSenha) {
            mostrarMensagem(confInput, "As senhas não coincidem.", "erro");
            valido = false;
        } else if (senhaRegex.test(valorSenha)) {
            mostrarMensagem(confInput, "Senhas coincidem ✓", "sucesso");
        } else {
            limparMensagem(confInput);
        }

        return valido;
    }

    // === DELEGAÇÃO GLOBAL: funciona tanto em modais iniciais quanto nas carregadas via "Carregar mais" ===
    document.addEventListener("input", (e) => {
        const target = e.target;
        if (
            !target ||
            (target.name !== "senha" && target.name !== "confSenha" && target.name !== "senha_atual")
        ) {
            return;
        }
        const form = target.closest("form");
        if (!form) return;
        if (!form.querySelector('input[name="senha"]') || !form.querySelector('input[name="confSenha"]')) {
            return;
        }
        validarCamposSenha(form, false);
    });

    document.addEventListener("submit", (e) => {
        const form = e.target;
        if (!form || form.tagName !== "FORM") return;
        const senhaInput = form.querySelector('input[name="senha"]');
        const confInput = form.querySelector('input[name="confSenha"]');
        const senhaAtualInput = form.querySelector('input[name="senha_atual"]');
        if (!senhaInput || !confInput) return;

        if (!validarCamposSenha(form, true)) {
            e.preventDefault(); // Bloqueia envio
            e.stopPropagation();

            // Foca no primeiro campo com problema
            if (senhaAtualInput && senhaAtualInput.value.trim() === "") {
                senhaAtualInput.focus();
            } else if (senhaInput.value.trim() === "" || !senhaRegex.test(senhaInput.value)) {
                senhaInput.focus();
            } else if (confInput.value.trim() === "" || confInput.value !== senhaInput.value) {
                confInput.focus();
            }
        }
    });
});
