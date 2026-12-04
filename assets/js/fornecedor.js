// ======================================================
// SCRIPT PARA CADASTRO E ALTERAÇÃO DE FORNECEDOR
// Utiliza o gerenciador unificado de telefones em assets/js/utils.js
// para eliminar duplicação de código entre cadastro e edição.
// ======================================================

$(document).ready(function () {
  if (window.SGHA && typeof window.SGHA.inicializarGerenciadorTelefones === "function") {
    // Gerenciador dinâmico de telefones - Modal de Cadastro de Fornecedor
    window.SGHA.inicializarGerenciadorTelefones({
      containerSelector: "#telefones-container-fornecedor",
      modoAlteracao: false,
    });

    // Gerenciador dinâmico de telefones - Modais de Alteração de Fornecedor
    window.SGHA.inicializarGerenciadorTelefones({
      containerSelector: '[id^="telefones-container-fornecedor-"]',
      modoAlteracao: true,
    });
  }

  // Reaplica máscaras de telefone em novas modais carregadas pelo botão "Carregar mais"
  // (os eventos de adicionar/remover telefone já são delegados em document)
  window.addEventListener("sgha:novosRegistrosCarregados", function (event) {
    if (event.detail && event.detail.tipo === "fornecedor") {
      const $escopo = $(event.detail.container || document);
      if (window.SGHA && typeof window.SGHA.aplicarMascaraTelefonePorTipo === "function") {
        $escopo.find('[id^="telefones-container-fornecedor-"] .telefone-item').each(function () {
          window.SGHA.aplicarMascaraTelefonePorTipo($(this));
        });
      }
    }
  });
});
