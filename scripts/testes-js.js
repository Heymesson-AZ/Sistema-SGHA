/**
 * ============================================================================
 * SUÍTE DE TESTES JAVASCRIPT (NODE.JS) — SISTEMA SGHA
 * ============================================================================
 * Valida utilitários globais em assets/js/utils.js:
 *  - Namespace window.SGHA e alias de retrocompatibilidade window.SG3S
 *  - Formatação de moeda, normalização de texto e debounce
 *  - Cache em memória com TTL e cancelamento concorrente via AbortController
 *  - Inicialização de autocomplete declarativo (data-sgha-autocomplete)
 *
 * Uso: node scripts/testes-js.js
 * ============================================================================
 */

const fs = require("fs");
const path = require("path");
const vm = require("vm");
const assert = require("assert");

let passaram = 0;
let falharam = 0;

async function testar(nome, fn) {
  try {
    await fn();
    passaram++;
    console.log(`  [OK] ${nome}`);
  } catch (err) {
    falharam++;
    console.error(`  [FALHA] ${nome} -> ${err.message}`);
  }
}

(async () => {
  console.log("============================================================");
  console.log("  TESTES JAVASCRIPT — SISTEMA SGHA (assets/js/utils.js)");
  console.log("============================================================\n");

  const caminhoUtils = path.resolve(__dirname, "..", "assets", "js", "utils.js");
  const codigoUtils = fs.readFileSync(caminhoUtils, "utf8");

  let chamadasFetch = 0;
  let ultimoSignal = null;

  const sandbox = {
    window: {},
    document: {
      addEventListener: () => {},
      querySelectorAll: () => [],
      querySelector: () => null,
      getElementById: () => null,
      createElement: () => ({
        className: "",
        style: {},
        setAttribute: () => {},
        appendChild: () => {},
        remove: () => {},
      }),
      body: { appendChild: () => {} },
    },
    console,
    setTimeout,
    clearTimeout,
    AbortController,
    Event: class Event {
      constructor(type) {
        this.type = type;
      }
    },
    fetch: (url, opts = {}) => {
      chamadasFetch++;
      ultimoSignal = opts.signal || null;
      return new Promise((resolve, reject) => {
        if (opts.signal && opts.signal.aborted) {
          const e = new Error("Aborted");
          e.name = "AbortError";
          return reject(e);
        }
        const timer = setTimeout(() => {
          resolve({
            ok: true,
            status: 200,
            text: async () => `<span class="list-group-item list-group-item-action sgha-ac-item" data-nome="Item ${chamadasFetch}">Item ${chamadasFetch}</span>`,
            json: async () => ({ ok: true, chamada: chamadasFetch }),
          });
        }, 30);
        if (opts.signal) {
          opts.signal.addEventListener("abort", () => {
            clearTimeout(timer);
            const e = new Error("Aborted");
            e.name = "AbortError";
            reject(e);
          });
        }
      });
    },
  };
  sandbox.window = sandbox;

  vm.createContext(sandbox);
  vm.runInContext(codigoUtils, sandbox);

  const SGHA = sandbox.window.SGHA;

  await testar("Expõe namespace principal window.SGHA e alias window.SG3S", () => {
    assert.ok(SGHA, "window.SGHA não foi definido");
    assert.strictEqual(sandbox.window.SG3S, SGHA, "Alias SG3S deve apontar para SGHA");
    assert.strictEqual(typeof SGHA.fetchComCacheEAbort, "function");
    assert.strictEqual(typeof SGHA.inicializarAutocompletesDeclarativos, "function");
  });

  await testar("formatarMoeda formata valores numéricos em BRL corretamente", () => {
    assert.strictEqual(SGHA.formatarMoeda(1234.5), "R$ 1234,50");
    assert.strictEqual(SGHA.formatarMoeda(0), "R$ 0,00");
  });

  await testar("normalizarTexto remove acentos, espaços extras e converte para minúsculas", () => {
    assert.strictEqual(SGHA.normalizarTexto("  Relatório de Pedidos — Ação  "), "relatorio de pedidos — acao");
  });

  await testar("debounce agrupa múltiplas chamadas rápidas em uma única execução", async () => {
    let contagem = 0;
    const fn = SGHA.debounce(() => {
      contagem++;
    }, 40);
    fn();
    fn();
    fn();
    await new Promise((r) => setTimeout(r, 90));
    assert.strictEqual(contagem, 1);
  });

  await testar("fetchComCacheEAbort reutiliza resposta em cache dentro do TTL", async () => {
    chamadasFetch = 0;
    SGHA.limparCacheRequisicoes();
    const r1 = await SGHA.fetchComCacheEAbort("grupo_cache", "index.php", {
      body: "cliente_pedido=teste",
      ttlMs: 10000,
    });
    const r2 = await SGHA.fetchComCacheEAbort("grupo_cache", "index.php", {
      body: "cliente_pedido=teste",
      ttlMs: 10000,
    });
    assert.strictEqual(r1, r2);
    assert.strictEqual(chamadasFetch, 1, "Segunda chamada idêntica deveria vir do cache");
  });

  await testar("fetchComCacheEAbort cancela requisição anterior do mesmo grupo via AbortController", async () => {
    chamadasFetch = 0;
    SGHA.limparCacheRequisicoes();
    const p1 = SGHA.fetchComCacheEAbort("grupo_abort", "index.php", {
      body: "cliente_pedido=a",
      ttlMs: 0,
    });
    const signal1 = ultimoSignal;
    const p2 = SGHA.fetchComCacheEAbort("grupo_abort", "index.php", {
      body: "cliente_pedido=ab",
      ttlMs: 0,
    });

    assert.strictEqual(signal1.aborted, true, "Primeira requisição deveria ter sido abortada");
    let abortou = false;
    try {
      await p1;
    } catch (e) {
      abortou = e.name === "AbortError";
    }
    assert.strictEqual(abortou, true, "Primeira promise deve rejeitar com AbortError");
    const r2 = await p2;
    assert.ok(r2.includes("sgha-ac-item"), "Segunda requisição deve completar normalmente");
  });

  console.log("\n============================================================");
  console.log(`  RESULTADO JS: ${passaram} passaram | ${falharam} falharam`);
  console.log("============================================================");
  process.exit(falharam > 0 ? 1 : 0);
})();
