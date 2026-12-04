// ============================================================================
// SCRIPT DA TELA DE RECUPERAÇÃO DE SENHA
// Garante execução após o DOM pronto, valida o e-mail e o reCAPTCHA quando ativo.
// ============================================================================

$(document).ready(function () {
    // Validação do reCAPTCHA para o formulário de recuperação (apenas se o widget estiver ativo na página)
    $('#recoveryForm').on('submit', function (event) {
        const form = this;

        // Validação visual Bootstrap do campo de e-mail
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

        // Seleciona a div de erro
        var errorDiv = $('#recaptchaError');

        // Verifica se a resposta está vazia
        if (recaptchaResponse.length === 0) {
            // Impede o envio do formulário
            event.preventDefault();

            // Mostra a mensagem de erro
            errorDiv.text("Por favor, marque a caixa 'Não sou um robô'.");
            errorDiv.show();
        } else {
            // Se estiver marcado, esconde qualquer erro antigo
            errorDiv.hide();
        }
    });
});
