# Arquitetura e Guia Operacional — Sistema SGHA

Documentação técnica da arquitetura, fluxo de requisições, instalação, atualização de bibliotecas, testes automatizados, benchmarks e operação em Docker do **Sistema SGHA**.

---

## 1. Visão Geral da Arquitetura

O **Sistema SGHA** segue o padrão arquitetural **MVC (Model-View-Controller)** em **PHP 8 + MySQL 8 + Bootstrap 5**, com uma camada dedicada de **API REST (JWT)** em `api_app/` e respostas **AJAX em tempo real** para autocompletes, notificações e gráficos do dashboard.

```mermaid
flowchart LR
    Browser["Navegador (Bootstrap 5 + JS utils.js)"]
    Mobile["App / Cliente REST (JWT)"]
    Entry["index.php (Sessão, .env, CSP)"]
    Router["router.php (Rotas Web + AJAX não-bloqueantes)"]
    API["api_app/* (API REST + jwtHelper.php)"]
    Controller["Controller/Controller.class.php"]
    Models["Model/*.class.php (PDO Singleton)"]
    Views["View/*.php (Páginas + Modais .sgha-modal)"]
    DB[("MySQL 8 (db_sgha + Triggers de Auditoria)")]

    Browser --> Entry --> Router --> Controller
    Controller --> Models --> DB
    Controller --> Views --> Browser
    Mobile --> API --> Models
```

---

## 2. Estrutura de Diretórios

```text
Sistema-SGHA/
├── index.php                  # Front controller: sessão, carregamento de .env e redirecionamento
├── router.php                 # Roteamento Web (GET/POST) e endpoints AJAX em tempo real
├── autoload.php               # Autoloader PSR-like para Controller/ e Model/ + Composer vendor/
├── login.php                  # Tela de autenticação (paleta limpa e fria)
├── recuperarSenha.php         # Fluxo de recuperação de senha via SMTP (PHPMailer)
├── Controller/
│   └── Controller.class.php   # Orquestração, controle de permissões (RBAC), modais, tabelas, PDF e AJAX
├── Model/
│   ├── Conexao.class.php      # Conexão PDO singleton por requisição (reuso e menor latência)
│   ├── Usuario.class.php      # Usuários, login (password_hash/verify) e busca dinâmica
│   ├── Perfil.class.php       # Perfis de acesso e busca dinâmica
│   ├── Cliente.class.php      # Clientes, endereços, telefones, limite de crédito e busca dinâmica
│   ├── Fornecedor.class.php   # Fornecedores, telefones e busca dinâmica
│   ├── Produto.class.php      # Produtos/tecidos, estoque mínimo e busca dinâmica
│   ├── Cor.class.php          # Cores de produto
│   ├── TipoProduto.class.php  # Tipos de produto
│   ├── FormaPagamento.class.php # Formas de pagamento e busca dinâmica
│   ├── Pedido.class.php       # Pedidos, itens, baixa/estorno de estoque, dashboard, relatórios e busca dinâmica
│   └── Auditoria.class.php    # Leitura dos logs gravados por triggers MySQL
├── View/
│   ├── principal.php          # Dashboard interativo + atalhos de pedido
│   ├── cliente.php            # Gestão e consulta de clientes
│   ├── produto.php            # Gestão de produtos, cores, tipos e fornecedores
│   ├── pedido.php             # Gestão de pedidos e formas de pagamento
│   ├── usuario.php            # Gestão de usuários e perfis
│   ├── relatorios.php         # Central de relatórios gerenciais e PDFs
│   ├── auditoria.php          # Central de auditoria com filtro instantâneo
│   └── sobre.php              # Apresentação institucional e técnica do Sistema SGHA
├── api_app/                   # Endpoints REST autenticados com JWT (firebase/php-jwt)
│   └── jwtHelper.php          # Validação centralizada de token Bearer JWT
├── assets/
│   ├── css/                   # Tema Arctic Slate (index.css, modal.css, style.css, dashboard.css, relatorio.css)
│   ├── js/                    # utils.js (window.SGHA), charts.js, notificacao.js, modais e máscaras
│   └── img/                   # Logo e imagens de produtos
├── docker/
│   ├── apache/000-default.conf # VirtualHost com gzip (mod_deflate), cache e cabeçalhos de segurança
│   ├── mysql/init/            # Scripts SQL iniciais do banco db_sgha
│   └── php/php.ini            # Configuração PHP + OPcache + sessões seguras
├── scripts/                   # Scripts de testes, benchmark e manutenção de dependências
├── Dockerfile                 # Imagem PHP 8.2 + Apache + OPcache + Composer + healthcheck
├── docker-compose.yml         # Stack completa: app + mysql 8.0 + phpMyAdmin
├── composer.json              # Dependências PHP (phpdotenv, phpmailer, dompdf, php-jwt)
├── .env.example               # Modelo de variáveis de ambiente
└── ARQUITETURA.md             # Este documento
```

---

## 3. Padrões Técnicos Adotados

### 3.1. Performance e Concorrência
- **Conexão PDO Singleton (`Model/Conexao.class.php`)**: reutiliza a mesma conexão PDO durante todo o ciclo de vida da requisição, evitando handshakes TCP/MySQL repetidos.
- **Liberação de Lock de Sessão (`liberarBloqueioSessao()` em `router.php`)**: todos os endpoints AJAX somente leitura (`buscarCliente`, `buscarProduto`, `buscarFornecedor`, `buscarCorProduto`, `buscarTipoProduto`, `buscarUsuarioDinamico`, `buscarPerfilDinamico`, `buscarFormaPagamentoDinamico`, `buscarNumeroPedidoDinamico`, `buscarNotificacoesCombinadas`, `dashboardDados`) chamam `session_write_close()` imediatamente após validar a sessão, permitindo requisições paralelas no navegador sem enfileiramento.
- **Consultas SARGable + `LIMIT 25`**: filtros por período usam intervalos `>= ... AND < ...` (preservando índices MySQL) e todas as buscas dinâmicas limitam o payload em 25 registros.
- **Notificações Combinadas**: estoque baixo e pedidos pendentes são carregados em **1 única requisição JSON** (`buscarNotificacoesCombinadas`), pausada automaticamente quando a aba fica em segundo plano (`document.hidden`).
- **Frontend (`assets/js/utils.js` — `window.SGHA`)**:
  - `SGHA.fetchComCacheEAbort(grupo, url, opcoes)`: cancela requisições anteriores do mesmo grupo via `AbortController` e aplica cache TTL em memória (15s–25s para autocompletes, 5 min para ViaCEP).
  - `SGHA.inicializarAutocompletesDeclarativos()`: ativa busca dinâmica automaticamente em qualquer `<input data-sgha-autocomplete="param" data-sgha-target="#lista">` com debounce de `220ms` e navegação por teclado (`↑`, `↓`, `Enter`, `Esc`).

### 3.2. Padronização Visual e Modais
- **Paleta Limpa e Fria (Arctic Slate)**: fundo gelo (`#f4f7fa` → `#e6eef5`), barra superior grafite-ardósia (`#0f172a` → `#0c4a6e`) e destaques em azul glacial (`#0284c7` / `#0891b2` / `#0f766e`).
- **Modais `.sgha-modal` (`assets/css/modal.css`)**: cabeçalhos semânticos (`--primary`, `--edit`, `--info`, `--success`, `--warning`, `--danger`), foco automático no primeiro campo e listas de autocomplete posicionadas fora de `.input-group` dentro de `.sgha-autocomplete-wrap`, usando cartões responsivos `.sgha-ac-item` com badges flexíveis que nunca quebram o layout em nenhuma largura de tela.

### 3.3. Segurança
- Prepared Statements PDO em todas as queries SQL.
- Escape sistemático de saída HTML (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
- Senhas com `password_hash()` / `password_verify()`.
- Autenticação JWT centralizada em `api_app/jwtHelper.php` (lendo `JWT_SECRET_KEY` do `.env`).
- Validação real de imagens por conteúdo (`getimagesize()`) e proteção contra exclusão fora de `assets/img/`.

---

## 4. Instalação do Projeto

### 4.1. Ambiente Local (XAMPP — Windows)

1. Clone o repositório dentro de `C:\xampp\htdocs\Sistema-SGHA`:
   ```powershell
   git clone https://github.com/Heymesson-AZ/Sistema-SGHA.git C:\xampp\htdocs\Sistema-SGHA
   cd C:\xampp\htdocs\Sistema-SGHA
   ```
2. Copie `.env.example` para `.env` e ajuste as credenciais locais (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `JWT_SECRET_KEY` e SMTP):
   ```powershell
   Copy-Item .env.example .env
   ```
3. Instale as dependências PHP via Composer:
   ```powershell
   composer install --optimize-autoloader
   ```
4. Importe o banco de dados `db_sgha` (arquivo SQL em `docker/mysql/init/` ou dump do projeto) no phpMyAdmin / MySQL.
5. Inicie **Apache** e **MySQL** no painel do XAMPP e acesse:
   - `http://localhost/Sistema-SGHA/`

### 4.2. Ambiente Containerizado (Docker — Recomendado)

1. Prepare o arquivo `.env`:
   ```powershell
   Copy-Item .env.example .env
   ```
   Defina senhas seguras em `DOCKER_DB_PASS`, `DOCKER_DB_ROOT_PASSWORD` e `JWT_SECRET_KEY`.
2. Construa e suba os contêineres:
   ```powershell
   docker compose up -d --build
   ```
3. Verifique a saúde dos serviços:
   ```powershell
   docker compose ps
   ```
4. URLs padrão (configuráveis via `APP_PORT` e `PMA_PORT` no `.env`):
   - **Sistema SGHA**: `http://localhost:8080`
   - **phpMyAdmin**: `http://localhost:8081`

---

## 5. Scripts de Testes, Benchmark e Atualização de Bibliotecas

### 5.1. Executar Suíte Completa de Validação e Testes

Valida sintaxe de todos os `.php`, sintaxe de todos os `.js`, testes de Controller/Modais, **testes em tempo real de todas as buscas dinâmicas AJAX no MySQL** e testes unitários JS em Node:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\testar.ps1
```

Para incluir também o **benchmark de latência do banco de dados**:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\testar.ps1 -Benchmark
```

Execuções individuais (Windows ou Linux/Docker):

```bash
# Testes PHP + AJAX em tempo real
php scripts/testes-sistema.php

# Testes unitários de utils.js (cache, AbortController, debounce)
node scripts/testes-js.js

# Benchmark de consultas MySQL
php scripts/benchmark-db.php
```

### 5.2. Atualizar Bibliotecas PHP (Composer)

Modo diagnóstico (lista pacotes desatualizados e executa `composer audit` sem alterar nada):

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1
```

Aplicar atualizações e rodar automaticamente toda a suíte de testes após atualizar:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1 -Aplicar
```

Via Docker (caso não tenha Composer instalado localmente):

```bash
docker compose exec app composer outdated --direct
docker compose exec app composer audit
docker compose exec app composer update --with-all-dependencies --optimize-autoloader
```

### 5.3. Bibliotecas Frontend (CDN)

As bibliotecas de interface são carregadas via CDN com versões fixadas nas Views (`View/*.php`, `login.php`, `recuperarSenha.php`):
- **Bootstrap**: `5.3.9`
- **Bootstrap Icons**: `1.13.2`
- **Font Awesome**: `6.7.2`
- **jQuery**: `3.7.1` + **jQuery Mask Plugin**: `1.14.16`
- **Google Charts**: `current` (`corechart`, `bar`, `table`, locale `pt-BR`)

Ao atualizar qualquer versão de CDN, atualize a referência em todas as Views e execute `scripts/testar.ps1` + inspeção visual das modais.

---

## 6. Operações Úteis no Docker

```bash
# Reconstruir imagem após alterar Dockerfile, php.ini ou composer.json
docker compose build --no-cache app
docker compose up -d

# Acompanhar logs em tempo real
docker compose logs -f app
docker compose logs -f db

# Executar a suíte de testes PHP dentro do contêiner da aplicação
docker compose exec app php scripts/testes-sistema.php

# Backup completo do banco de dados MySQL
docker compose exec db sh -c 'mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' > backup_sgha.sql

# Restaurar backup no banco de dados MySQL
Get-Content backup_sgha.sql | docker compose exec -T db sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'

# Encerrar contêineres (mantendo volume de dados do MySQL)
docker compose down

# Encerrar e apagar também os volumes (ATENÇÃO: apaga os dados do banco Docker)
docker compose down -v
```

---

## 7. Créditos

Desenvolvido por **Heymesson** — [github.com/Heymesson-AZ](https://github.com/Heymesson-AZ) | Repositório: [Sistema-SGHA](https://github.com/Heymesson-AZ/Sistema-SGHA)
