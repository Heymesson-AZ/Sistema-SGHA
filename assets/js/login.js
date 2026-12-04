// ============================================================================
// SCRIPT DA TELA DE LOGIN
// Aplica máscara de CPF, validação visual Bootstrap e verificação do reCAPTCHA.
// A função toggleSenha() é fornecida globalmente por assets/js/utils.js.
// ============================================================================

$(document).ready(function () {
    // Sua máscara de CPF
    $('input[name="cpf"]').mask("000.000.000-00");

    // ---- VERIFICAÇÃO DO FORMULÁRIO E RECAPTCHA (apenas se o widget estiver ativo na página) ----
    $('#loginForm').on('submit', function (event) {
        const form = this;

        // Validação visual nativa do Bootstrap antes de enviar
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
            form.classList.add('was-validated');
            return;
        }
        form.classList.add('was-validated');

        if ($('.g-recaptcha').length === 0) {
            return;
        }

        // Pega a resposta do reCAPTCHA
        var recaptchaResponse = (typeof grecaptcha !== 'undefined') ? grecaptcha.getResponse() : '';

        // Seleciona a div de erro que criamos
        var errorDiv = $('#recaptchaError');

        // Verifica se a resposta está vazia
        if (recaptchaResponse.length === 0) {
            // Impede o envio do formulário
            event.preventDefault();
            errorDiv.text("Por favor, marque a caixa 'Não sou um robô'.");
            errorDiv.show();
        } else {
            // Se estiver marcado, esconde qualquer erro antigo
            errorDiv.hide();
        }
    });
});
