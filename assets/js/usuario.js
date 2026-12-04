// ============================================================================
// SCRIPT DA PÁGINA DE USUÁRIOS
// Aplica máscaras de CPF e telefone nos formulários e modais de usuário.
// A função toggleSenha(id_usuario, isConfirm) está centralizada em assets/js/utils.js.
// ============================================================================

// (opcional) seu ready pode ficar só com as máscaras
$(document).ready(function () {
  $('[id^=alterar_usuario]').on('shown.bs.modal', function () {
    $(this).find('input[name="telefone"]').mask('(00) 00000-0000');
    $(this).find('input[name="cpf"]').mask('000.000.000-00');
  });

  $('input[name="telefone"]').mask('(00) 00000-0000');
  $('input[name="cpf"]').mask('000.000.000-00');
  $('input[name="cpf_consulta"]').mask('000.000.000-00');
});
