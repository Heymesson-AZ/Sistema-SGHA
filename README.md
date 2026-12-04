# 🏢 Sistema SGHA — Sistema de Gerenciamento Comercial

<p align="center">
  <img src="assets/img/logo.jpg" alt="Logo Sistema SGHA" width="110" style="border-radius: 50%;" />
</p>

Sistema web completo de gerenciamento comercial desenvolvido individualmente, do zero, como **Projeto Integrador (PI)** do curso técnico em **Análise e Desenvolvimento de Sistemas (ADS)** e continuamente evoluído em arquitetura, segurança, performance e experiência de uso.

O **Sistema SGHA** centraliza o controle de operações comerciais voltadas à gestão de tecidos/produtos, pedidos, clientes, fornecedores, formas de pagamento, usuários, relatórios gerenciais em PDF, painel analítico interativo e auditoria completa.

---

## 🚀 Tecnologias Utilizadas

### 💻 Backend & API
<p>
  <img src="https://img.shields.io/badge/PHP_8.2-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2" />
  <img src="https://img.shields.io/badge/Composer-885630?style=for-the-badge&logo=composer&logoColor=white" alt="Composer" />
  <img src="https://img.shields.io/badge/JWT_REST_API-000000?style=for-the-badge&logo=jsonwebtokens&logoColor=white" alt="JWT" />
  <img src="https://img.shields.io/badge/PHPMailer-0284C7?style=for-the-badge&logo=maildotru&logoColor=white" alt="PHPMailer" />
  <img src="https://img.shields.io/badge/Dompdf-B91C1C?style=for-the-badge&logo=adobeacrobatreader&logoColor=white" alt="Dompdf" />
</p>

### 🌐 Frontend & Visualização
<p>
  <img src="https://img.shields.io/badge/HTML5-E34F26?style=for-the-badge&logo=html5&logoColor=white" alt="HTML5" />
  <img src="https://img.shields.io/badge/CSS3-1572B6?style=for-the-badge&logo=css3&logoColor=white" alt="CSS3" />
  <img src="https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black" alt="JavaScript" />
  <img src="https://img.shields.io/badge/Bootstrap_5.3-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white" alt="Bootstrap 5.3" />
  <img src="https://img.shields.io/badge/Google_Charts-4285F4?style=for-the-badge&logo=googleanalytics&logoColor=white" alt="Google Charts" />
</p>

### 🗄️ Banco de Dados & Infraestrutura
<p>
  <img src="https://img.shields.io/badge/MySQL_8.0-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL 8.0" />
  <img src="https://img.shields.io/badge/Docker-2496ED?style=for-the-badge&logo=docker&logoColor=white" alt="Docker" />
  <img src="https://img.shields.io/badge/Apache-D22128?style=for-the-badge&logo=apache&logoColor=white" alt="Apache" />
</p>

---

## ✨ Módulos e Funcionalidades

### 📈 Dashboard Analítico Interativo (`View/principal.php`)
- **Indicadores rápidos (KPIs)**: Faturamento, Lucro Bruto, Total de Pedidos e Produtos em Alerta de Estoque.
- **Gráficos dinâmicos com Google Charts**: Pedidos por Mês, Faturamento vs. Lucro Bruto, Distribuição de Status dos Pedidos, Estoque por Tipo de Produto, Produtos Mais Vendidos, Formas de Pagamento, Clientes que Mais Compram e Evolução Recente de Pedidos.
- **Filtro inteligente por período**: inicia sempre com os dados atualizados do **ano vigente**, permitindo selecionar anos anteriores dinamicamente para consultar o histórico.

### 🧵 Gestão de Produtos, Tecidos e Fornecedores (`View/produto.php`)
- CRUD completo de **Produtos/Tecidos**, **Cores**, **Tipos de Produto** e **Fornecedores** (com múltiplos telefones e busca dinâmica).
- **Prevenção de duplicidade**: validação tanto no cadastro quanto na alteração impedindo produtos duplicados com a mesma combinação de nome, tipo, cor, largura e fornecedor.
- **Entrada de estoque com soma automática**: campo dedicado **Adicionar Quantidade (Entrada)** na alteração do produto com prévia em tempo real do novo saldo e soma automática no servidor.
- **Painel de Margens em Tempo Real**: exibe ao vivo *Lucro Unitário*, *Margem de Lucro sobre Venda (%)*, *Markup sobre Custo (%)*, *Lucro Estimado em Estoque* e indicador visual de saúde da margem.
- **Calculadora rápida embutida**: integrada nas modais de cadastro completo e alteração de produto, com cálculo de porcentagem comercial e aplicação direta do resultado nos campos em 1 clique.
- Upload validado de imagens (`JPEG`, `PNG`, `GIF`, limite de tamanho e dimensões) e alerta automático de estoque mínimo.

### 🛒 Gestão de Pedidos e Formas de Pagamento (`View/pedido.php`)
- Modal ampliada de **Novo Pedido** com tabela de produtos exibida integralmente sem rolagem horizontal em desktop.
- Validação em tempo real de **estoque disponível** e **limite de crédito do cliente**.
- Controle completo de ciclo de vida do pedido (*Pendente*, *Aguardando Pagamento*, *Finalizado*, *Cancelado*) com baixa/estorno de estoque, impressão de comprovante e CRUD de **Formas de Pagamento**.

### 🛍️ Gestão de Clientes (`View/cliente.php`)
- CRUD completo de clientes com validação de CNPJ, múltiplos telefones, limite de crédito e preenchimento automático de endereço via **ViaCEP** (com cache em memória).
- Modal de detalhes organizada com cabeçalho resumido e seções de identificação, contato e endereço.

### 👥 Gestão de Usuários, Perfis e Segurança (`View/usuario.php`, `login.php`, `recuperarSenha.php`)
- **Controle de acesso por perfil (RBAC)** com proteção hierárquica (ex.: proteção do último *Administrador Master* e restrições entre perfis).
- **Política de senhas**: entre **8 e 12 caracteres** (sem espaços), contendo ao menos 1 letra maiúscula, 1 número e 1 símbolo, validada em tempo real (com checklist visual) e no backend.
- **Confirmação de identidade ao alterar senhas**: exige a **própria senha atual do usuário autenticado** para autorizar a alteração de senha (seja da própria conta ou de terceiros).
- **Manter logado seguro**: implementado com tokens persistentes no padrão *Seletor + Validador* (hash SHA-256 no banco de dados), cookie `HttpOnly` + `SameSite=Lax`, rotação automática a cada uso e revogação imediata ao sair, alterar ou recuperar a senha.
- **Recuperação de senha via e-mail (PHPMailer)**: envia e-mail organizado e explicativo (HTML responsivo + texto puro) com **senhas temporárias acessíveis e fáceis de digitar** (ex.: `Norte@4829`), passo a passo e aviso de segurança.

### 📊 Relatórios em PDF e Auditoria (`View/relatorios.php`, `View/auditoria.php`)
- Geração de relatórios gerenciais e exportação em **PDF (Dompdf)** sobre pedidos, vendas, produtos, estoque baixo, clientes e margens.
- **Módulo de Auditoria** restrito ao *Administrador Master*, exibindo histórico de cadastros, alterações e exclusões gravados via triggers no MySQL, com barra de filtro instantâneo.

### ⚡ Experiência de Uso, Performance e API
- **Persistência de consultas entre ações**: as tabelas de consulta permanecem abertas e atualizadas após ações (alterar, aprovar, excluir, trocar senha etc.), permitindo múltiplas ações sem reconsultar — com botão **Fechar consulta** para ocultar quando desejar.
- **Paginação progressiva (`Carregar mais`)**: consultas gerais carregam lotes de 20 registros via SQL `LIMIT / OFFSET` e AJAX, mantendo o sistema rápido mesmo com grandes volumes.
- **Buscas dinâmicas em tempo real (Autocomplete)**: presentes nos principais campos de pesquisa com debounce, cache TTL, cancelamento de requisições obsoletas (`AbortController`) e `session_write_close()` para requisições paralelas.
- **Notificações combinadas e adaptativas**: alertas de **Pedidos** e **Estoque** consolidados em 1 única requisição JSON, pausada automaticamente quando a aba fica inativa.
- **API REST autenticada com JWT** em `api_app/` para integração externa/mobile.
- **Página Sobre o Sistema** (`View/sobre.php`) acessível diretamente pela barra de navegação e rodapé.

---

## 🏗️ Arquitetura do Sistema

O projeto segue o padrão **MVC (Model-View-Controller)** aliado a uma camada de **API REST (JWT)** e tema visual unificado (*Arctic Slate & Ice Blue*):

```text
Sistema-SGHA/
├── index.php                  # Front controller (sessão, .env, login, recuperação)
├── router.php                 # Roteamento Web (GET/POST) e endpoints AJAX
├── login.php                  # Autenticação com switch "Manter logado"
├── recuperarSenha.php         # Recuperação de senha via SMTP
├── Controller/
│   └── Controller.class.php   # Regras de fluxo, RBAC, modais, tabelas, PDF e AJAX
├── Model/                     # Conexão PDO singleton e modelos de domínio (MySQL)
├── View/                      # Telas responsivas (principal, produto, pedido, cliente, usuario, relatorios, auditoria, sobre)
├── api_app/                   # Endpoints REST com autenticação JWT
├── assets/                    # CSS (tema Arctic Slate + modais), JS (window.SGHA) e imagens/logo
├── docker/                    # Configurações Apache, PHP (OPcache) e scripts SQL iniciais
├── scripts/                   # Suíte de testes automatizados, benchmark e atualização de dependências
├── Dockerfile / docker-compose.yml
└── ARQUITETURA.md             # Documentação técnica detalhada da arquitetura e operação
```

> Para detalhes aprofundados de arquitetura, fluxo de requisições, benchmarks e manutenção, consulte [ARQUITETURA.md](ARQUITETURA.md).

---

## ⚙️ Como Executar o Projeto

### 🐳 Opção 1 — Docker Compose (Recomendado)

```bash
git clone https://github.com/Heymesson-AZ/Sistema-SGHA.git
cd Sistema-SGHA
cp .env.example .env
docker compose up -d --build
```

- **Aplicação**: `http://localhost:8080`
- **phpMyAdmin**: `http://localhost:8081`
- **MySQL**: porta `3307` (banco `db_sgha`)

### 💻 Opção 2 — Ambiente Local (XAMPP / Windows)

1. Clone o repositório em `C:\xampp\htdocs\Sistema-SGHA`:
   ```powershell
   git clone https://github.com/Heymesson-AZ/Sistema-SGHA.git C:\xampp\htdocs\Sistema-SGHA
   cd C:\xampp\htdocs\Sistema-SGHA
   ```
2. Copie `.env.example` para `.env` e configure banco de dados, `JWT_SECRET_KEY` e credenciais SMTP.
3. Instale as dependências PHP via Composer:
   ```powershell
   composer install
   ```
4. Importe o banco de dados `db_sgha` no MySQL, inicie Apache + MySQL no XAMPP e acesse `http://localhost/Sistema-SGHA/`.

---

## 🧪 Testes Automatizados e Scripts

O projeto inclui uma suíte completa de validação de sintaxe PHP/JS, testes integrados com MySQL (AJAX, paginação, dashboard, segurança, persistência de consultas e produtos) e testes unitários em JavaScript:

```powershell
# Executar toda a suíte de validação (PHP + MySQL + JS)
powershell -ExecutionPolicy Bypass -File .\scripts\testar.ps1

# Benchmark das consultas no banco de dados
C:\xampp\php\php.exe .\scripts\benchmark-db.php

# Verificar/atualizar dependências Composer
powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1
```

---

## 🎓 Origem do Projeto

O **Sistema SGHA** nasceu como **Projeto Integrador (PI)** do curso técnico em **Análise e Desenvolvimento de Sistemas**, desenvolvido individualmente do zero para aplicar na prática conceitos de desenvolvimento Full Stack: arquitetura MVC, modelagem relacional MySQL com triggers de auditoria, segurança em aplicações web, otimização de consultas e interfaces responsivas modernas.

---

## 👨‍💻 Desenvolvedor

**Heymesson Azevêdo**

- GitHub: [@Heymesson-AZ](https://github.com/Heymesson-AZ)
- LinkedIn: [Heymesson Dev](https://www.linkedin.com/in/heymesson-dev)

---

⭐ Se este projeto despertou seu interesse, fique à vontade para explorar o repositório!

**Code. Learn. Build. Repeat.** 🚀
