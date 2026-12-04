// ======================================================
// SCRIPT PARA CADASTRO E ALTERAÇÃO DE CLIENTE
// Utiliza o gerenciador unificado de telefones em assets/js/utils.js
// para eliminar duplicação de funções entre cadastro, alteração e fornecedor.
// ======================================================

$(document).ready(function () {
  // Máscaras gerais
  $(".cnpj_cliente, .cnpj_cliente_consulta").mask("00.000.000/0000-00", { reverse: true });
  $(".cep").mask("00000-000");
  $(".dinheiro").mask("000.000.000,00", { reverse: true });

  // Gerenciador dinâmico de telefones - Modal de Cadastro de Cliente
  if (window.SGHA && typeof window.SGHA.inicializarGerenciadorTelefones === "function") {
    window.SGHA.inicializarGerenciadorTelefones({
      containerSelector: "#telefones-container",
      modoAlteracao: false,
    });

    // Gerenciador dinâmico de telefones - Modais de Alteração de Cliente
    window.SGHA.inicializarGerenciadorTelefones({
      containerSelector: '[id^="telefones-container-"]',
      modoAlteracao: true,
    });
  }

  // Reaplica máscaras em novas modais carregadas pelo botão "Carregar mais"
  // (os eventos de adicionar/remover telefone já são delegados em document)
  window.addEventListener("sgha:novosRegistrosCarregados", function (event) {
    if (event.detail && event.detail.tipo === "cliente") {
      const $escopo = $(event.detail.container || document);
      $escopo.find(".cnpj_cliente, .cnpj_cliente_consulta").mask("00.000.000/0000-00", { reverse: true });
      $escopo.find(".cep").mask("00000-000");
      $escopo.find(".dinheiro").mask("000.000.000,00", { reverse: true });
      if (window.SGHA && typeof window.SGHA.aplicarMascaraTelefonePorTipo === "function") {
        $escopo.find('[id^="telefones-container-"] .telefone-item').each(function () {
          window.SGHA.aplicarMascaraTelefonePorTipo($(this));
        });
      }
    }
  });
});
