<?php
//incluir classe conexao
include_once 'Conexao.class.php';
//Classe Cliente
class Pedido extends Conexao
{
    // atributos da classe pedido
    private $id_pedido =  null;
    private $id_cliente = null;
    private $id_usuario = null;
    private $numero_pedido = null;
    private $data_pedido = null;
    private $status_pedido = null;
    private $valor_total = null;
    private $id_forma_pagamento = null;
    private $valor_frete = null;
    private $itens = null;

    private $data_finalizacao;


    // metodos gettes e setters
    public function getIdPedido()
    {
        return $this->id_pedido;
    }
    public function setIdPedido($id_pedido)
    {
        $this->id_pedido = $id_pedido;
    }
    public function getIdCliente()
    {
        return $this->id_cliente;
    }
    public function setIdCliente($id_cliente)
    {
        $this->id_cliente = $id_cliente;
    }
    public function getIdUsuario()
    {
        return $this->id_usuario;
    }
    public function setIdUsuario($id_usuario)
    {
        $this->id_usuario = $id_usuario;
    }

    public function getNumeroPedido()
    {
        return $this->numero_pedido;
    }
    public function setNumeroPedido($numero_pedido)
    {
        $this->numero_pedido = $numero_pedido;
    }
    public function getDataPedido()
    {
        return $this->data_pedido;
    }
    public function setDataPedido($data_pedido)
    {
        $this->data_pedido = $data_pedido;
    }
    public function getStatusPedido()
    {
        return $this->status_pedido;
    }
    public function setStatusPedido($status_pedido)
    {
        $this->status_pedido = $status_pedido;
    }
    public function getValorTotal()
    {
        return $this->valor_total;
    }
    public function setValorTotal($valor_total)
    {
        $this->valor_total = $valor_total;
    }
    public function getIdFormaPagamento()
    {
        return $this->id_forma_pagamento;
    }
    public function setIdFormaPagamento($id_forma_pagamento)
    {
        $this->id_forma_pagamento = $id_forma_pagamento;
    }
    public function getValorFrete()
    {
        return $this->valor_frete;
    }
    public function setValorFrete($valor_frete)
    {
        $this->valor_frete = $valor_frete;
    }
    public function getItens()
    {
        return $this->itens;
    }
    public function setItens($itens)
    {
        $this->itens = $itens;
    }

    public function getDataFinalizacao()
    {
        return $this->data_finalizacao;
    }

    public function setDataFinalizacao($data_finalizacao): self
    {
        $this->data_finalizacao = $data_finalizacao;

        return $this;
    }

    // Cache estático das colunas reais das tabelas para compatibilidade automática entre schemas
    private static $colunasTabelaCache = [];

    /**
     * Verifica se uma coluna existe na tabela do banco atual (com cache por requisição).
     * Garante funcionamento tanto no schema normalizado quanto no schema com colunas snapshot.
     */
    private function temColuna(PDO $bd, string $tabela, string $coluna): bool
    {
        if (!isset(self::$colunasTabelaCache[$tabela])) {
            $stmt = $bd->query("DESCRIBE `{$tabela}`");
            self::$colunasTabelaCache[$tabela] = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        }
        return in_array($coluna, self::$colunasTabelaCache[$tabela], true);
    }

    /**
     * Monta cláusulas WHERE e parâmetros reutilizados por consultarPedido() e contarPedidos().
     */
    private function montarFiltrosConsultaPedido($numero_pedido, $id_cliente, $status_pedido, $data_pedido, $id_forma_pagamento, $cliente_nome = null): array
    {
        $where = [];
        $params = [];

        if (!empty($numero_pedido)) {
            $where[] = "p.numero_pedido LIKE :numero_pedido";
            $params[':numero_pedido'] = ['%' . trim((string)$numero_pedido) . '%', PDO::PARAM_STR];
        }
        if (!empty($id_cliente)) {
            $where[] = "p.id_cliente = :id_cliente";
            $params[':id_cliente'] = [(int)$id_cliente, PDO::PARAM_INT];
        } elseif (!empty($cliente_nome)) {
            $where[] = "(c.nome_fantasia LIKE :cliente_nome OR c.razao_social LIKE :cliente_nome OR c.cnpj_cliente LIKE :cliente_nome)";
            $params[':cliente_nome'] = ['%' . trim((string)$cliente_nome) . '%', PDO::PARAM_STR];
        }
        if (!empty($status_pedido)) {
            $where[] = "p.status_pedido = :status_pedido";
            $params[':status_pedido'] = [trim((string)$status_pedido), PDO::PARAM_STR];
        }
        if (!empty($data_pedido)) {
            // Filtro SARGable por intervalo de dia inteiro para aproveitar índices em p.data_pedido
            $dataInicio = trim((string)$data_pedido) . ' 00:00:00';
            $dtFim = DateTime::createFromFormat('Y-m-d', trim((string)$data_pedido));
            if ($dtFim) {
                $dtFim->modify('+1 day');
                $where[] = "p.data_pedido >= :data_inicio_dia AND p.data_pedido < :data_fim_dia";
                $params[':data_inicio_dia'] = [$dataInicio, PDO::PARAM_STR];
                $params[':data_fim_dia'] = [$dtFim->format('Y-m-d') . ' 00:00:00', PDO::PARAM_STR];
            }
        }
        if (!empty($id_forma_pagamento)) {
            $where[] = "p.id_forma_pagamento = :id_forma_pagamento";
            $params[':id_forma_pagamento'] = [(int)$id_forma_pagamento, PDO::PARAM_INT];
        }

        return [$where, $params];
    }

    /**
     * Conta o total de pedidos que correspondem aos filtros (usado na paginação "Carregar mais").
     */
    public function contarPedidos(
        $numero_pedido = null,
        $id_cliente = null,
        $status_pedido = null,
        $data_pedido = null,
        $id_forma_pagamento = null,
        $cliente_nome = null
    ): int {
        [$where, $params] = $this->montarFiltrosConsultaPedido(
            $numero_pedido,
            $id_cliente,
            $status_pedido,
            $data_pedido,
            $id_forma_pagamento,
            $cliente_nome
        );

        $sql = "SELECT COUNT(DISTINCT p.id_pedido)
                FROM pedido p
                LEFT JOIN cliente c ON p.id_cliente = c.id_cliente";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            foreach ($params as $chave => [$valor, $tipo]) {
                $query->bindValue($chave, $valor, $tipo);
            }
            $query->execute();
            return (int)$query->fetchColumn();
        } catch (PDOException $e) {
            error_log("Erro ao contar pedidos: " . $e->getMessage());
            return 0;
        }
    }

    // Metodo de consultar pedido (compatível com schema normalizado e snapshot, com suporte a LIMIT/OFFSET por pedido)
    public function consultarPedido(
        $numero_pedido,
        $id_cliente,
        $status_pedido,
        $data_pedido,
        $id_forma_pagamento,
        $cliente_nome = null,
        $limite = null,
        $offset = 0
    ) {
        // Atribuições
        $this->setNumeroPedido($numero_pedido);
        $this->setIdCliente($id_cliente);
        $this->setStatusPedido($status_pedido);
        $this->setDataPedido($data_pedido);
        $this->setIdFormaPagamento($id_forma_pagamento);

        [$where, $params] = $this->montarFiltrosConsultaPedido(
            $numero_pedido,
            $id_cliente,
            $status_pedido,
            $data_pedido,
            $id_forma_pagamento,
            $cliente_nome
        );

        try {
            $bd = $this->conectarBanco();

            // Paginação real no nível do PEDIDO (garante que cada pedido traga todos os seus itens sem cortes)
            $idsFiltrados = null;
            if ($limite !== null && (int)$limite > 0) {
                $sqlIds = "SELECT p.id_pedido
                           FROM pedido p
                           LEFT JOIN cliente c ON p.id_cliente = c.id_cliente";
                if (!empty($where)) {
                    $sqlIds .= " WHERE " . implode(" AND ", $where);
                }
                $sqlIds .= " ORDER BY p.id_pedido DESC LIMIT :limite OFFSET :offset";

                $stmtIds = $bd->prepare($sqlIds);
                foreach ($params as $chave => [$valor, $tipo]) {
                    $stmtIds->bindValue($chave, $valor, $tipo);
                }
                $stmtIds->bindValue(':limite', (int)$limite, PDO::PARAM_INT);
                $stmtIds->bindValue(':offset', max(0, (int)$offset), PDO::PARAM_INT);
                $stmtIds->execute();
                $idsFiltrados = $stmtIds->fetchAll(PDO::FETCH_COLUMN);

                if (empty($idsFiltrados)) {
                    return [];
                }
            }

            // Detecta automaticamente se o banco possui colunas snapshot em pedido/item_pedido
            $temDescPedido = $this->temColuna($bd, 'pedido', 'descricao_forma_pagamento');
            $temSnapItem = $this->temColuna($bd, 'item_pedido', 'nome_produto');

            $exprForma = $temDescPedido
                ? "COALESCE(NULLIF(p.descricao_forma_pagamento, ''), fp.descricao)"
                : "fp.descricao";
            $exprNomeProd = $temSnapItem
                ? "COALESCE(NULLIF(ip.nome_produto, ''), prod.nome_produto)"
                : "prod.nome_produto";
            $exprNomeCor = $temSnapItem
                ? "COALESCE(NULLIF(ip.nome_cor, ''), cr.nome_cor)"
                : "cr.nome_cor";
            $exprNomeTipo = $temSnapItem
                ? "COALESCE(NULLIF(ip.nome_tipo_produto, ''), tp.nome_tipo)"
                : "tp.nome_tipo";

            $sql = "SELECT
                    p.id_pedido,
                    p.numero_pedido,
                    p.data_pedido,
                    p.data_finalizacao,
                    p.status_pedido,
                    p.valor_total,
                    p.valor_frete,
                    c.id_cliente,
                    c.nome_fantasia,
                    c.razao_social,
                    c.cnpj_cliente,
                    u.nome_usuario,
                    p.id_forma_pagamento,
                    {$exprForma} AS descricao_forma_pagamento,
                    ip.id_item_pedido,
                    ip.id_produto,
                    {$exprNomeProd} AS nome_produto,
                    {$exprNomeCor} AS nome_cor,
                    {$exprNomeTipo} AS nome_tipo_produto,
                    prod.largura,
                    ip.quantidade,
                    ip.valor_unitario,
                    ip.totalValor_produto
                    FROM pedido p
                    LEFT JOIN cliente c ON p.id_cliente = c.id_cliente
                    LEFT JOIN usuario u ON p.id_usuario = u.id_usuario
                    LEFT JOIN forma_pagamento fp ON p.id_forma_pagamento = fp.id_forma_pagamento
                    LEFT JOIN item_pedido ip ON p.id_pedido = ip.id_pedido
                    LEFT JOIN produto prod ON ip.id_produto = prod.id_produto
                    LEFT JOIN cor cr ON prod.id_cor = cr.id_cor
                    LEFT JOIN tipo_produto tp ON prod.id_tipo_produto = tp.id_tipo_produto";

            if ($idsFiltrados !== null) {
                $placeholders = implode(',', array_fill(0, count($idsFiltrados), '?'));
                $sql .= " WHERE p.id_pedido IN ({$placeholders})";
                $sql .= " ORDER BY p.id_pedido DESC, ip.id_item_pedido ASC";
                $query = $bd->prepare($sql);
                foreach ($idsFiltrados as $idx => $idPed) {
                    $query->bindValue($idx + 1, (int)$idPed, PDO::PARAM_INT);
                }
            } else {
                if (!empty($where)) {
                    $sql .= " WHERE " . implode(" AND ", $where);
                }
                $sql .= " ORDER BY p.id_pedido DESC, ip.id_item_pedido ASC";
                $query = $bd->prepare($sql);
                foreach ($params as $chave => [$valor, $tipo]) {
                    $query->bindValue($chave, $valor, $tipo);
                }
            }

            $query->execute();
            $resultados = $query->fetchAll(PDO::FETCH_ASSOC);

            // Agrupar os resultados por pedido
            $pedidosAgrupados = [];
            foreach ($resultados as $linha) {
                $idPedido = $linha['id_pedido'];
                if (!isset($pedidosAgrupados[$idPedido])) {
                    $pedidosAgrupados[$idPedido] = [
                        'id_pedido' => $idPedido,
                        'numero_pedido' => $linha['numero_pedido'],
                        'data_pedido' => $linha['data_pedido'],
                        'data_finalizacao' => $linha['data_finalizacao'] ?? null,
                        'status_pedido' => $linha['status_pedido'],
                        'valor_total' => $linha['valor_total'],
                        'valor_frete' => $linha['valor_frete'],
                        'id_cliente' => $linha['id_cliente'],
                        'nome_fantasia' => $linha['nome_fantasia'] ?? '',
                        'razao_social' => $linha['razao_social'] ?? '',
                        'cnpj_cliente' => $linha['cnpj_cliente'] ?? '',
                        'nome_usuario' => $linha['nome_usuario'] ?? '',
                        'id_forma_pagamento' => $linha['id_forma_pagamento'],
                        'descricao_forma_pagamento' => $linha['descricao_forma_pagamento'] ?? '',
                        'itens' => []
                    ];
                }

                // Adiciona o item ao pedido correspondente, se houver item
                if (!empty($linha['id_item_pedido'])) {
                    $pedidosAgrupados[$idPedido]['itens'][] = [
                        'id_item_pedido' => $linha['id_item_pedido'],
                        'id_produto' => $linha['id_produto'],
                        'nome_produto' => $linha['nome_produto'] ?? '',
                        'nome_cor' => $linha['nome_cor'] ?? '',
                        'nome_tipo_produto' => $linha['nome_tipo_produto'] ?? '',
                        'largura' => $linha['largura'], // ADICIONADO: inclui a largura nos dados do item
                        'quantidade' => $linha['quantidade'],
                        'valor_unitario' => $linha['valor_unitario'],
                        'totalValor_produto' => $linha['totalValor_produto']
                    ];
                }
            }

            return array_values($pedidosAgrupados); // Retorna um array indexado numericamente

        } catch (PDOException $e) {
            error_log("Erro ao consultar pedidos: " . $e->getMessage());
            return false;
        }
    }
    // método de cadastrar pedido da classe Pedido
    public function cadastrarPedido(
        $id_cliente,
        $status_pedido,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens
    ) {
        // Setters
        $this->setIdCliente($id_cliente);
        $this->setStatusPedido($status_pedido);
        $this->setValorTotal($valor_total);
        $this->setIdFormaPagamento($id_forma_pagamento);
        $this->setValorFrete($valor_frete);
        $this->setItens($itens);

        // Fuso Horário de Brasília
        $fusoHorarioBrasil = new DateTimeZone('America/Sao_Paulo');
        $dataHoraBrasil = new DateTime('now', $fusoHorarioBrasil);
        $dataFormatada = $dataHoraBrasil->format("Y-m-d H:i:s");
        $this->setDataPedido($dataFormatada);

        // Validações
        if (!isset($_SESSION['id_usuario']) || empty($_SESSION['id_usuario'])) {
            throw new Exception("Usuário não logado. Não é possível cadastrar pedido.");
        }
        $this->setIdUsuario(intval($_SESSION['id_usuario']));

        $statusValidos = ['Pendente', 'Aguardando Pagamento', 'Finalizado', 'Cancelado'];
        if (!in_array($status_pedido, $statusValidos)) {
            throw new Exception("Status de pedido inválido.");
        }

        // Valida a lista de itens usando o getter encapsulado
        $itensLista = $this->getItens();
        if (!is_array($itensLista) || count($itensLista) === 0) {
            throw new Exception("Nenhum item válido para o pedido.");
        }

        try {
            $bd = $this->conectarBanco();
            $bd->beginTransaction();

            // ========================================================================
            // BUSCAR A DESCRIÇÃO DA FORMA DE PAGAMENTO
            // ========================================================================
            $sql_pagamento = "SELECT descricao FROM forma_pagamento WHERE id_forma_pagamento = :id_forma_pagamento LIMIT 1";
            $query_pagamento = $bd->prepare($sql_pagamento);
            $query_pagamento->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            $query_pagamento->execute();
            $descricao_pagamento = $query_pagamento->fetchColumn();

            if ($descricao_pagamento === false) {
                throw new Exception("Forma de pagamento inválida ou não encontrada.");
            }

            // Gerar número do pedido
            $proximoId = $bd->query("SELECT AUTO_INCREMENT FROM information_schema.tables WHERE table_name = 'pedido' AND table_schema = DATABASE()")->fetchColumn();
            $numero_pedido_gerado = str_pad($proximoId, 6, "0", STR_PAD_LEFT);
            $this->setNumeroPedido($numero_pedido_gerado);

            // ========================================================================
            // 2. AJUSTE: INSERIR O PEDIDO (ADAPTATIVO AO SCHEMA DO BANCO)
            // ========================================================================
            $temDescPedido = $this->temColuna($bd, 'pedido', 'descricao_forma_pagamento');
            $temSnapItem = $this->temColuna($bd, 'item_pedido', 'nome_produto');

            if ($temDescPedido) {
                $sql = "INSERT INTO pedido
                    (id_cliente, id_usuario, data_pedido, status_pedido, valor_total, id_forma_pagamento, descricao_forma_pagamento, valor_frete, numero_pedido)
                    VALUES (:id_cliente, :id_usuario, :data_pedido, :status_pedido, :valor_total, :id_forma_pagamento, :descricao_forma_pagamento, :valor_frete, :numero_pedido)";
            } else {
                $sql = "INSERT INTO pedido
                    (id_cliente, id_usuario, data_pedido, status_pedido, valor_total, id_forma_pagamento, valor_frete, numero_pedido)
                    VALUES (:id_cliente, :id_usuario, :data_pedido, :status_pedido, :valor_total, :id_forma_pagamento, :valor_frete, :numero_pedido)";
            }

            $query = $bd->prepare($sql);
            $query->bindValue(':id_cliente', $this->getIdCliente(), PDO::PARAM_INT);
            $query->bindValue(':id_usuario', $this->getIdUsuario(), PDO::PARAM_INT);
            $query->bindValue(':data_pedido', $this->getDataPedido());
            $query->bindValue(':status_pedido', $this->getStatusPedido(), PDO::PARAM_STR);
            $query->bindValue(':valor_total', (float)$this->getValorTotal());
            $query->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            if ($temDescPedido) {
                $query->bindValue(':descricao_forma_pagamento', $descricao_pagamento, PDO::PARAM_STR);
            }
            $query->bindValue(':valor_frete', (float)$this->getValorFrete());
            $query->bindValue(':numero_pedido', $this->getNumeroPedido(), PDO::PARAM_STR);
            $query->execute();

            $id_pedido = $bd->lastInsertId();

            // ========================================================================
            // CONSULTAS PARA BUSCAR DADOS COMPLETOS DOS PRODUTOS
            // ========================================================================
            $sql_busca_produto = "SELECT
                                p.nome_produto, p.custo_compra, p.id_cor, p.id_tipo_produto,
                                c.nome_cor,
                                tp.nome_tipo
                                FROM produto p
                                LEFT JOIN cor c ON p.id_cor = c.id_cor
                                LEFT JOIN tipo_produto tp ON p.id_tipo_produto = tp.id_tipo_produto
                                WHERE p.id_produto = :id_produto LIMIT 1";
            $query_busca_produto = $bd->prepare($sql_busca_produto);

            // Preparar o insert do item_pedido uma vez, fora do loop
            if ($temSnapItem) {
                $sql_item = "INSERT INTO item_pedido
                        (id_pedido, id_produto, id_cor, id_tipo_produto, nome_produto, nome_cor, nome_tipo_produto, quantidade, valor_unitario, totalValor_produto, custo_compra)
                        VALUES (:id_pedido, :id_produto, :id_cor, :id_tipo_produto, :nome_produto, :nome_cor, :nome_tipo_produto, :quantidade, :valor_unitario, :totalValor_produto, :custo_compra)";
            } else {
                $sql_item = "INSERT INTO item_pedido
                        (id_pedido, id_produto, quantidade, valor_unitario, totalValor_produto, custo_compra)
                        VALUES (:id_pedido, :id_produto, :quantidade, :valor_unitario, :totalValor_produto, :custo_compra)";
            }
            $query_item = $bd->prepare($sql_item);


            // Inserir itens do pedido
            foreach ($this->getItens() as $item) {
                $id_produto = (int)$item['id_produto'];

                // Buscar todos os dados "fotografáveis" do produto
                $query_busca_produto->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
                $query_busca_produto->execute();
                $dados_produto = $query_busca_produto->fetch(PDO::FETCH_ASSOC);

                if ($dados_produto === false) {
                    throw new Exception("Produto com ID $id_produto não encontrado.");
                }

                $query_item->bindValue(':id_pedido', $id_pedido, PDO::PARAM_INT);
                $query_item->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
                if ($temSnapItem) {
                    $query_item->bindValue(':id_cor', $dados_produto['id_cor'], PDO::PARAM_INT);
                    $query_item->bindValue(':id_tipo_produto', $dados_produto['id_tipo_produto'], PDO::PARAM_INT);
                    $query_item->bindValue(':nome_produto', $dados_produto['nome_produto'], PDO::PARAM_STR);
                    $query_item->bindValue(':nome_cor', $dados_produto['nome_cor'], PDO::PARAM_STR);
                    $query_item->bindValue(':nome_tipo_produto', $dados_produto['nome_tipo'], PDO::PARAM_STR);
                }
                $query_item->bindValue(':quantidade', (float)$item['quantidade']);
                $query_item->bindValue(':valor_unitario', (float)$item['valor_unitario']);
                $query_item->bindValue(':totalValor_produto', (float)$item['totalValor_produto']);
                $query_item->bindValue(':custo_compra', (float)$dados_produto['custo_compra']);
                $query_item->execute();
            }
            $bd->commit();
            return true;
        } catch (PDOException | Exception $e) {
            if (isset($bd) && $bd && $bd->inTransaction()) $bd->rollBack();
            error_log("Erro ao cadastrar pedido: " . $e->getMessage());
            return false;
        }
    }
    // método de alterar pedido
    public function alterarPedido(
        $id_pedido,
        $id_cliente,
        $valor_total,
        $id_forma_pagamento,
        $valor_frete,
        $itens
    ) {
        $this->setIdPedido($id_pedido);
        $this->setIdCliente($id_cliente);
        $this->setValorTotal($valor_total);
        $this->setIdFormaPagamento($id_forma_pagamento);
        $this->setValorFrete($valor_frete);
        $this->setItens($itens);

        // Valida a lista de itens usando o getter encapsulado
        $itensLista = $this->getItens();
        if (!is_array($itensLista) || count($itensLista) === 0) {
            throw new Exception("Nenhum item foi enviado para alteração.");
        }

        try {
            $bd = $this->conectarBanco();

            // Verifica status do pedido
            $sqlStatus = "SELECT status_pedido FROM pedido WHERE id_pedido = :id_pedido";
            $queryStatus = $bd->prepare($sqlStatus);
            $queryStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryStatus->execute();
            $statusResult = $queryStatus->fetch(PDO::FETCH_ASSOC);

            if (!$statusResult) throw new Exception("Pedido não encontrado.");
            if (strtolower($statusResult['status_pedido']) !== 'pendente') {
                throw new Exception("Alteração não permitida. Apenas pedidos PENDENTES podem ser alterados.");
            }

            $bd->beginTransaction();

            // ========================================================================
            // BUSCAR A DESCRIÇÃO DA FORMA DE PAGAMENTO
            // ========================================================================
            $sql_pagamento = "SELECT descricao FROM forma_pagamento WHERE id_forma_pagamento = :id_forma_pagamento LIMIT 1";
            $query_pagamento = $bd->prepare($sql_pagamento);
            $query_pagamento->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            $query_pagamento->execute();
            $descricao_pagamento = $query_pagamento->fetchColumn();

            if ($descricao_pagamento === false) {
                throw new Exception("Forma de pagamento inválida ou não encontrada.");
            }

            // ========================================================================
            // ATUALIZAR O PEDIDO (ADAPTATIVO AO SCHEMA DO BANCO)
            // ========================================================================
            $temDescPedido = $this->temColuna($bd, 'pedido', 'descricao_forma_pagamento');
            $temSnapItem = $this->temColuna($bd, 'item_pedido', 'nome_produto');

            if ($temDescPedido) {
                $sql = "UPDATE pedido
                    SET id_cliente = :id_cliente,
                        valor_total = :valor_total,
                        id_forma_pagamento = :id_forma_pagamento,
                        descricao_forma_pagamento = :descricao_forma_pagamento,
                        valor_frete = :valor_frete
                    WHERE id_pedido = :id_pedido";
            } else {
                $sql = "UPDATE pedido
                    SET id_cliente = :id_cliente,
                        valor_total = :valor_total,
                        id_forma_pagamento = :id_forma_pagamento,
                        valor_frete = :valor_frete
                    WHERE id_pedido = :id_pedido";
            }
            $query = $bd->prepare($sql);
            $query->bindValue(':id_cliente', $this->getIdCliente(), PDO::PARAM_INT);
            $query->bindValue(':valor_total', (float)$this->getValorTotal());
            $query->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            if ($temDescPedido) {
                $query->bindValue(':descricao_forma_pagamento', $descricao_pagamento, PDO::PARAM_STR);
            }
            $query->bindValue(':valor_frete', (float)$this->getValorFrete());
            $query->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $query->execute();

            // 🔹 Lógica para atualizar itens (excluir, alterar, inserir)
            $sqlItensAtuais = "SELECT id_produto FROM item_pedido WHERE id_pedido = :id_pedido";
            $queryItens = $bd->prepare($sqlItensAtuais);
            $queryItens->bindValue(':id_pedido', $id_pedido, PDO::PARAM_INT);
            $queryItens->execute();
            $produtosAtuais = $queryItens->fetchAll(PDO::FETCH_COLUMN);
            $produtosNovos = array_map(fn($i) => (int)$i['id_produto'], $this->itens);

            // Excluir itens que foram removidos
            foreach ($produtosAtuais as $produtoAntigo) {
                if (!in_array($produtoAntigo, $produtosNovos)) {
                    $sqlDelete = "DELETE FROM item_pedido WHERE id_pedido = :id_pedido AND id_produto = :id_produto";
                    $queryDelete = $bd->prepare($sqlDelete);
                    $queryDelete->bindValue(':id_pedido', $id_pedido, PDO::PARAM_INT);
                    $queryDelete->bindValue(':id_produto', $produtoAntigo, PDO::PARAM_INT);
                    $queryDelete->execute();
                }
            }

            // ========================================================================
            // PREPARAR CONSULTAS FORA DO LOOP PARA EFICIÊNCIA
            // ========================================================================

            // Consulta para buscar todos os dados de um NOVO produto
            $sql_busca_produto = "SELECT p.nome_produto, p.custo_compra, p.id_cor, p.id_tipo_produto, c.nome_cor, tp.nome_tipo AS nome_tipo_produto
                                FROM produto p
                                LEFT JOIN cor c ON p.id_cor = c.id_cor
                                LEFT JOIN tipo_produto tp ON p.id_tipo_produto = tp.id_tipo_produto
                                WHERE p.id_produto = :id_produto LIMIT 1";
            $query_busca_produto = $bd->prepare($sql_busca_produto);

            // Consulta para INSERIR um novo item
            if ($temSnapItem) {
                $sql_insert_item = "INSERT INTO item_pedido (id_pedido, id_produto, id_cor, id_tipo_produto, nome_produto, nome_cor, nome_tipo_produto, quantidade, valor_unitario, totalValor_produto, custo_compra)
                                VALUES (:id_pedido, :id_produto, :id_cor, :id_tipo_produto, :nome_produto, :nome_cor, :nome_tipo_produto, :quantidade, :valor_unitario, :totalValor_produto, :custo_compra)";
            } else {
                $sql_insert_item = "INSERT INTO item_pedido (id_pedido, id_produto, quantidade, valor_unitario, totalValor_produto, custo_compra)
                                VALUES (:id_pedido, :id_produto, :quantidade, :valor_unitario, :totalValor_produto, :custo_compra)";
            }
            $query_insert_item = $bd->prepare($sql_insert_item);

            // Consulta para ATUALIZAR um item existente
            $sql_update_item = "UPDATE item_pedido SET quantidade = :quantidade, valor_unitario = :valor_unitario, totalValor_produto = :totalValor_produto, custo_compra = :custo_compra
                            WHERE id_pedido = :id_pedido AND id_produto = :id_produto";
            $query_update_item = $bd->prepare($sql_update_item);

            // Inserir ou atualizar itens
            foreach ($this->itens as $item) {
                $id_produto = (int)$item['id_produto'];

                // Apenas o custo de compra é sempre re-buscado, pois pode ter sido atualizado
                $custo_compra = (float)$bd->query("SELECT custo_compra FROM produto WHERE id_produto = $id_produto LIMIT 1")->fetchColumn();

                if (in_array($id_produto, $produtosAtuais)) {
                    // Bloco para ATUALIZAR item existente
                    $query_update_item->bindValue(':quantidade', (float)$item['quantidade']);
                    $query_update_item->bindValue(':valor_unitario', (float)$item['valor_unitario']);
                    $query_update_item->bindValue(':totalValor_produto', (float)$item['totalValor_produto']);
                    $query_update_item->bindValue(':custo_compra', $custo_compra);
                    $query_update_item->bindValue(':id_pedido', $id_pedido, PDO::PARAM_INT);
                    $query_update_item->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
                    $query_update_item->execute();
                } else {
                    // Bloco para INSERIR novo item: busca todos os dados para a "fotografia"
                    $query_busca_produto->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
                    $query_busca_produto->execute();
                    $dados_produto = $query_busca_produto->fetch(PDO::FETCH_ASSOC);

                    if ($dados_produto === false) {
                        throw new Exception("Produto com ID $id_produto não encontrado ao tentar adicioná-lo.");
                    }

                    $query_insert_item->bindValue(':id_pedido', $id_pedido, PDO::PARAM_INT);
                    $query_insert_item->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
                    if ($temSnapItem) {
                        $query_insert_item->bindValue(':id_cor', $dados_produto['id_cor'], PDO::PARAM_INT);
                        $query_insert_item->bindValue(':id_tipo_produto', $dados_produto['id_tipo_produto'], PDO::PARAM_INT);
                        $query_insert_item->bindValue(':nome_produto', $dados_produto['nome_produto'], PDO::PARAM_STR);
                        $query_insert_item->bindValue(':nome_cor', $dados_produto['nome_cor'], PDO::PARAM_STR);
                        $query_insert_item->bindValue(':nome_tipo_produto', $dados_produto['nome_tipo_produto'], PDO::PARAM_STR);
                    }
                    $query_insert_item->bindValue(':quantidade', (float)$item['quantidade']);
                    $query_insert_item->bindValue(':valor_unitario', (float)$item['valor_unitario']);
                    $query_insert_item->bindValue(':totalValor_produto', (float)$item['totalValor_produto']);
                    $query_insert_item->bindValue(':custo_compra', (float)$dados_produto['custo_compra']);
                    $query_insert_item->execute();
                }
            }
            $bd->commit();
            return true;
        } catch (PDOException | Exception $e) {
            if (isset($bd) && $bd && $bd->inTransaction()) $bd->rollBack();
            error_log("Erro ao alterar pedido: " . $e->getMessage());
            return false;
        }
    }
    // Excluir pedido
    public function excluirPedido($id_pedido)
    {
        $this->setIdPedido($id_pedido);
        try {
            $bd = $this->conectarBanco();

            // 1. Verifica status do pedido
            $sqlStatus = "SELECT status_pedido FROM pedido WHERE id_pedido = :id_pedido";
            $queryStatus = $bd->prepare($sqlStatus);
            $queryStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryStatus->execute();
            $status = $queryStatus->fetch(PDO::FETCH_ASSOC);

            if (!$status) {
                throw new Exception("Pedido não encontrado.");
            }

            $statusPedido = strtolower(trim($status['status_pedido']));

            if (in_array($statusPedido, ['finalizado', 'aguardando pagamento'])) {
                throw new Exception("Não é possível excluir pedido com status $statusPedido.");
            }
            $bd->beginTransaction();
            // 1 Exclui itens do pedido
            $sqlDeleteItens = "DELETE FROM item_pedido WHERE id_pedido = :id_pedido";
            $queryDeleteItens = $bd->prepare($sqlDeleteItens);
            $queryDeleteItens->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryDeleteItens->execute();

            // 1 Exclui o pedido
            $sqlDeletePedido = "DELETE FROM pedido WHERE id_pedido = :id_pedido";
            $queryDeletePedido = $bd->prepare($sqlDeletePedido);
            $queryDeletePedido->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryDeletePedido->execute();

            $bd->commit();

            return true;
        } catch (PDOException | Exception $e) {
            if (isset($bd) && $bd && $bd->inTransaction()) {
                $bd->rollBack();
            }
            error_log("Erro ao excluir pedido: " . $e->getMessage());
            return false;
        }
    }
    // Aprovar pedido
    // e realizado uma consulta do pedido no banco de dados
    public function aprovarPedido($id_pedido)
    {
        $this->setIdPedido($id_pedido);

        $sql = "SELECT ip.id_produto, ip.quantidade
                FROM pedido p
                INNER JOIN item_pedido ip ON p.id_pedido = ip.id_pedido
                WHERE p.id_pedido = :id_pedido";

        try {
            $bd = $this->conectarBanco();
            $bd->beginTransaction();

            // Verifica status atual do pedido (evita aprovação duplicada e baixa dupla no estoque)
            $sqlCheckStatus = "SELECT status_pedido FROM pedido WHERE id_pedido = :id_pedido FOR UPDATE";
            $stmtCheckStatus = $bd->prepare($sqlCheckStatus);
            $stmtCheckStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $stmtCheckStatus->execute();
            $statusAtual = $stmtCheckStatus->fetchColumn();

            if (!$statusAtual) {
                throw new Exception("Pedido não encontrado.");
            }
            if (strtolower(trim($statusAtual)) !== 'pendente') {
                throw new Exception("Apenas pedidos com status 'Pendente' podem ser aprovados.");
            }

            $query = $bd->prepare($sql);
            $query->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $query->execute();
            $itens = $query->fetchAll(PDO::FETCH_ASSOC);

            if (empty($itens)) {
                throw new Exception("Pedido não encontrado ou sem itens.");
            }

            // Verificar estoque usando a mesma conexão transacional
            foreach ($itens as $item) {
                $id_produto = (int)$item['id_produto'];
                $quantidade = (float)$item['quantidade'];
                $estoqueAtual = $this->consultarEstoque($id_produto, $bd);

                if ($estoqueAtual < $quantidade) {
                    throw new Exception("Estoque insuficiente para o produto ID {$id_produto}. Disponível: {$estoqueAtual}, necessário: {$quantidade}.");
                }
            }

            // Atualizar estoque usando a mesma conexão transacional
            foreach ($itens as $item) {
                if (!$this->atualizarEstoque((int)$item['id_produto'], (float)$item['quantidade'], $bd)) {
                    throw new Exception("Erro ao atualizar estoque para o produto ID {$item['id_produto']}.");
                }
            }

            // Atualizar status
            $sqlStatus = "UPDATE pedido SET status_pedido = 'Aguardando Pagamento' WHERE id_pedido = :id_pedido";
            $stmtStatus = $bd->prepare($sqlStatus);
            $stmtStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $stmtStatus->execute();

            $bd->commit();
            return ["success" => true, "message" => "Pedido aprovado com sucesso"];
        } catch (PDOException | Exception $e) {
            if (isset($bd) && $bd && $bd->inTransaction()) {
                $bd->rollBack();
            }
            error_log("Erro ao aprovar pedido: " . $e->getMessage());
            return ["success" => false, "message" => $e->getMessage()];
        }
    }
    // Consulta estoque atual de um produto
    public function consultarEstoque($id_produto, $bd = null)
    {
        $bd = $bd ?? $this->conectarBanco();
        $sql = "SELECT quantidade FROM produto WHERE id_produto = :id_produto";
        try {
            $query = $bd->prepare($sql);
            $query->bindValue(':id_produto', (int)$id_produto, PDO::PARAM_INT);
            $query->execute();
            $result = $query->fetch(PDO::FETCH_ASSOC);
            return $result ? (float)$result['quantidade'] : 0.0;
        } catch (PDOException $e) {
            error_log("Erro ao consultar estoque: " . $e->getMessage());
            return 0.0;
        }
    }
    // Atualizar estoque
    // ao aprovar um pedido, o status do pedido é alterado para "Aguardando Pagamento"
    // faz um update na quantidade do pedido no estoque
    public function atualizarEstoque($id_produto, $quantidade, $bd = null)
    {
        $bd = $bd ?? $this->conectarBanco();
        $sql = "UPDATE produto SET quantidade = quantidade - :quantidade WHERE id_produto = :id_produto";
        try {
            $query = $bd->prepare($sql);
            $query->bindValue(':quantidade', (float)$quantidade, PDO::PARAM_STR);
            $query->bindValue(':id_produto', (int)$id_produto, PDO::PARAM_INT);
            $query->execute();
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao atualizar estoque: " . $e->getMessage());
            return false;
        }
    }
    // metodo de cancelar pedido
    public function cancelarPedido($id_pedido, $status_pedido)
    {
        $this->setIdPedido($id_pedido);
        $this->setStatusPedido($status_pedido);

        try {
            $bd = $this->conectarBanco();
            // Verifica o status atual do pedido
            $sqlStatus = "SELECT status_pedido FROM pedido WHERE id_pedido = :id_pedido";
            $queryStatus = $bd->prepare($sqlStatus);
            $queryStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryStatus->execute();
            $statusAtual = $queryStatus->fetchColumn();

            if (!$statusAtual) {
                throw new Exception("Pedido não encontrado.");
            }

            $bd->beginTransaction();

            // Se o pedido estava aguardando pagamento, devolve ao estoque
            if (in_array($statusAtual, ['Aguardando Pagamento'])) {
                $sqlItens = "SELECT id_produto, quantidade FROM item_pedido WHERE id_pedido = :id_pedido";
                $queryItens = $bd->prepare($sqlItens);
                $queryItens->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
                $queryItens->execute();
                $itens = $queryItens->fetchAll(PDO::FETCH_ASSOC);
                foreach ($itens as $item) {
                    $sqlUpdateEstoque = "UPDATE produto SET quantidade = quantidade + :quantidade WHERE id_produto = :id_produto";
                    $queryEstoque = $bd->prepare($sqlUpdateEstoque);
                    $queryEstoque->bindValue(':quantidade', (float)$item['quantidade'], PDO::PARAM_STR);
                    $queryEstoque->bindValue(':id_produto', (int)$item['id_produto'], PDO::PARAM_INT);
                    $queryEstoque->execute();
                }
            }

            // Atualiza o status do pedido e data_finalizacao (se status for Cancelado ou Finalizado)
            $fusoHorarioBrasil = new DateTimeZone('America/Sao_Paulo');
            $dataHoraCancelamento = (new DateTime('now', $fusoHorarioBrasil))->format('Y-m-d H:i:s');

            $sqlUpdateStatus = "UPDATE pedido
                            SET status_pedido = :status_pedido";
            $definirDataFinalizacao = in_array($this->getStatusPedido(), ['Cancelado', 'Finalizado']);
            if ($definirDataFinalizacao) {
                $sqlUpdateStatus .= ", data_finalizacao = :data_finalizacao";
            }

            $sqlUpdateStatus .= " WHERE id_pedido = :id_pedido";

            $queryStatus = $bd->prepare($sqlUpdateStatus);
            $queryStatus->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $queryStatus->bindValue(':status_pedido', $this->getStatusPedido(), PDO::PARAM_STR);

            if ($definirDataFinalizacao) {
                $queryStatus->bindValue(':data_finalizacao', $dataHoraCancelamento);
            }

            $queryStatus->execute();

            $bd->commit();
            return true;
        } catch (PDOException | Exception $e) {
            if (isset($bd) && $bd && $bd->inTransaction()) {
                $bd->rollBack();
            }
            error_log("Erro ao cancelar o pedido: " . $e->getMessage());
            return false;
        }
    }
    // metodo para finalizar o pedido
    public function finalizarPedido($id_pedido, $status_pedido)
    {
        $this->setIdPedido($id_pedido);
        $this->setStatusPedido($status_pedido);

        // Define o fuso horário para 'America/Sao_Paulo', que é o Fuso Horário de Brasília
        $fusoHorarioBrasil = new DateTimeZone('America/Sao_Paulo');

        // Cria um objeto DateTime para a data e hora atual, aplicando o fuso horário de Brasília
        $dataHoraBrasil = new DateTime('now', $fusoHorarioBrasil);

        // Formata a data no formato desejado ("Y-m-d H:i:s")
        $dataFormatada = $dataHoraBrasil->format("Y-m-d H:i:s");

        $this->setDataFinalizacao($dataFormatada);

        $definirDataFinalizacao = in_array($this->getStatusPedido(), ['Cancelado', 'Finalizado']);

        $sql = "UPDATE pedido
            SET status_pedido = :status_pedido";

        if ($definirDataFinalizacao) {
            $sql .= ", data_finalizacao = :data_finalizacao";
        }

        $sql .= " WHERE id_pedido = :id_pedido";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':id_pedido', $this->getIdPedido(), PDO::PARAM_INT);
            $query->bindValue(':status_pedido', $this->getStatusPedido(), PDO::PARAM_STR);
            if ($definirDataFinalizacao) {
                $query->bindValue(':data_finalizacao', $this->getDataFinalizacao());
            }

            $query->execute();
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao finalizar o pedido: " . $e->getMessage());
            return false;
        }
    }



    // RELATÓRIOS


    // faturamento mensal * (otimizado com faixa de datas SARGable para aproveitamento de índice)
    public function faturamentoMensal($ano_faturamento, $mes_faturamento = null)
    {
        $anoInt = (int)$ano_faturamento;
        if (!empty($mes_faturamento)) {
            $mesInt = (int)$mes_faturamento;
            $dataInicio = sprintf('%04d-%02d-01 00:00:00', $anoInt, $mesInt);
            $dataFim = date('Y-m-d 00:00:00', strtotime($dataInicio . ' +1 month'));
        } else {
            $dataInicio = sprintf('%04d-01-01 00:00:00', $anoInt);
            $dataFim = sprintf('%04d-01-01 00:00:00', $anoInt + 1);
        }

        $sql = "SELECT
            MONTH(data_pedido) AS mes,
            -- Contando os Pedidos finalizados
            COUNT(CASE WHEN status_pedido = 'Finalizado' THEN 1 END) AS total_pedidos,
            SUM(CASE WHEN status_pedido = 'Finalizado' THEN valor_total ELSE 0 END) AS faturamento,
            -- Contando os Pedidos cancelados
            COUNT(CASE WHEN status_pedido = 'Cancelado' THEN 1 END) AS total_cancelados,
            -- Contando os Pedidos em aberto ou outro status
            COUNT(CASE WHEN status_pedido NOT IN ('Finalizado', 'Cancelado') THEN 1 END) AS total_abertos
            FROM pedido
            WHERE data_pedido >= :data_inicio AND data_pedido < :data_fim
            GROUP BY MONTH(data_pedido)
            ORDER BY mes ASC";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':data_inicio', $dataInicio, PDO::PARAM_STR);
            $query->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar faturamento mensal: " . $e->getMessage());
            return false;
        }
    }
    public function produtosMaisVendidos($limite, $ano = null)
    {
        // -- Usando CTE para pré-calcular o valor total apenas de pedidos finalizados (Common Table Expression).
        //  -- Filtrar status 'Finalizado' (e ano opcional) dentro da CTE reduz drasticamente o volume agregado.
        $filtroAnoCte = '';
        $filtroAnoMain = '';
        if ($ano !== null && (int)$ano > 0) {
            $filtroAnoCte = " AND p2.data_pedido >= :data_ini AND p2.data_pedido < :data_fim";
            $filtroAnoMain = " AND p.data_pedido >= :data_ini AND p.data_pedido < :data_fim";
        }

        $sql = " WITH PedidoTotais AS (
                SELECT
                    ip2.id_pedido,
                    SUM(ip2.quantidade * ip2.valor_unitario) AS valor_total_itens
                FROM item_pedido ip2
                INNER JOIN pedido p2 ON ip2.id_pedido = p2.id_pedido
                WHERE p2.status_pedido = 'Finalizado'{$filtroAnoCte}
                GROUP BY ip2.id_pedido
            )
            SELECT
                pr.id_produto,
                pr.nome_produto,
                SUM(ip.quantidade) AS total_vendido,
                SUM(ip.quantidade * ip.valor_unitario) AS faturamento_total,
                -- Evita divisão por zero se o produto não tiver vendas
                CASE WHEN SUM(ip.quantidade) > 0 THEN
                    SUM(ip.quantidade * ip.valor_unitario) / SUM(ip.quantidade)
                ELSE 0 END AS valor_medio_venda,

                -- Calcula o lucro bruto (Faturamento - Custo)
                SUM(ip.quantidade * ip.valor_unitario) - SUM(ip.quantidade * ip.custo_compra) AS lucro_bruto,
                -- Calcula o frete proporcional de forma eficiente
                SUM(
                    CASE WHEN pt.valor_total_itens > 0 THEN
                        (ip.quantidade * ip.valor_unitario / pt.valor_total_itens) * p.valor_frete
                    ELSE 0 END
                ) AS frete_proporcional,
            -- Lucro Líquido (Lucro Bruto - Frete Proporcional)
            (SUM(ip.quantidade * ip.valor_unitario) - SUM(ip.quantidade * ip.custo_compra)) - SUM(
                CASE WHEN pt.valor_total_itens > 0 THEN
                    (ip.quantidade * ip.valor_unitario / pt.valor_total_itens) * p.valor_frete
                ELSE 0 END
            ) AS lucro_liquido,

            -- Margem de Lucro
            CASE WHEN SUM(ip.quantidade * ip.valor_unitario) > 0 THEN
                ROUND(
                    ((SUM(ip.quantidade * ip.valor_unitario) - SUM(ip.quantidade * ip.custo_compra)) - SUM(
                        CASE WHEN pt.valor_total_itens > 0 THEN
                            (ip.quantidade * ip.valor_unitario / pt.valor_total_itens) * p.valor_frete
                        ELSE 0 END
                    )) / SUM(ip.quantidade * ip.valor_unitario) * 100, 2
                )
            ELSE 0 END AS margem_lucro

            FROM item_pedido ip
            INNER JOIN produto pr ON ip.id_produto = pr.id_produto
            INNER JOIN pedido p ON ip.id_pedido = p.id_pedido
            -- Juntamos os totais pré-calculados
            INNER JOIN PedidoTotais pt ON p.id_pedido = pt.id_pedido
            WHERE p.status_pedido = 'Finalizado'{$filtroAnoMain}
            GROUP BY pr.id_produto, pr.nome_produto
            ORDER BY total_vendido DESC
            LIMIT :limite";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            if ($ano !== null && (int)$ano > 0) {
                $anoInt = (int)$ano;
                $query->bindValue(':data_ini', sprintf('%04d-01-01 00:00:00', $anoInt), PDO::PARAM_STR);
                $query->bindValue(':data_fim', sprintf('%04d-01-01 00:00:00', $anoInt + 1), PDO::PARAM_STR);
            }
            $query->bindValue(':limite', (int)$limite, PDO::PARAM_INT);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar produtos mais vendidos: " . $e->getMessage());
            return false;
        }
    }
    //  as formas de pagamento mais usadas * (com filtro opcional por ano)
    public function formasPagamentoMaisUsadas($ano = null)
    {
        $sql = "SELECT
                fp.descricao,
                COUNT(*) AS quantidade
            FROM pedido p
            INNER JOIN forma_pagamento fp ON p.id_forma_pagamento = fp.id_forma_pagamento";
        if ($ano !== null && (int)$ano > 0) {
            $sql .= " WHERE p.data_pedido >= :data_ini AND p.data_pedido < :data_fim";
        }
        $sql .= " GROUP BY fp.descricao ORDER BY quantidade DESC";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            if ($ano !== null && (int)$ano > 0) {
                $anoInt = (int)$ano;
                $query->bindValue(':data_ini', sprintf('%04d-01-01 00:00:00', $anoInt), PDO::PARAM_STR);
                $query->bindValue(':data_fim', sprintf('%04d-01-01 00:00:00', $anoInt + 1), PDO::PARAM_STR);
            }
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar formas de pagamento mais usadas: " . $e->getMessage());
            return false;
        }
    }
    //metodo de pedidos recentes *
    public function pedidosRecentes($dias = 7)
    {
        $dias = (int)$dias;
        if ($dias < 1 || $dias > 30) {
            $dias = 7;
        }

        $sql = "SELECT
            p.id_pedido,
            p.numero_pedido,
            p.data_pedido,
            p.status_pedido,
            p.valor_total,
            c.nome_fantasia AS cliente,
            fp.descricao AS forma_pagamento
            FROM pedido p
            INNER JOIN cliente c ON p.id_cliente = c.id_cliente
            LEFT JOIN forma_pagamento fp ON p.id_forma_pagamento = fp.id_forma_pagamento
            WHERE p.data_pedido >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
            ORDER BY p.data_pedido DESC, p.numero_pedido DESC";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':dias', $dias, PDO::PARAM_INT);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar pedidos recentes: " . $e->getMessage());
            return false;
        }
    }
    // clientes que mais compraram, com filtros por ano, mês e limite * (faixa de datas SARGable)
    public function clientesQueMaisCompraram($ano_referencia = null, $mes_referencia = null, $limite = 10)
    {
        $anoInt = (int)($ano_referencia ?? date('Y'));
        $limiteInt = (int)$limite;
        if ($limiteInt <= 0) {
            $limiteInt = 10;
        }

        if (!empty($mes_referencia)) {
            $mesInt = (int)$mes_referencia;
            $dataInicio = sprintf('%04d-%02d-01 00:00:00', $anoInt, $mesInt);
            $dataFim = date('Y-m-d 00:00:00', strtotime($dataInicio . ' +1 month'));
        } else {
            $dataInicio = sprintf('%04d-01-01 00:00:00', $anoInt);
            $dataFim = sprintf('%04d-01-01 00:00:00', $anoInt + 1);
        }

        $sql = "SELECT
            c.nome_fantasia,
            COUNT(p.id_pedido) AS total_pedidos,
            SUM(p.valor_total) AS total_comprado
            FROM pedido AS p
            LEFT JOIN cliente AS c ON p.id_cliente = c.id_cliente
            WHERE p.status_pedido = 'Finalizado'
            AND COALESCE(p.data_finalizacao, p.data_pedido) >= :data_inicio
            AND COALESCE(p.data_finalizacao, p.data_pedido) < :data_fim
            GROUP BY p.id_cliente, c.nome_fantasia
            ORDER BY total_comprado DESC
            LIMIT :limite";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);

            $query->bindValue(':data_inicio', $dataInicio, PDO::PARAM_STR);
            $query->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $query->bindValue(':limite', $limiteInt, PDO::PARAM_INT);

            $query->execute();

            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar clientes que mais compraram: " . $e->getMessage());
            return false;
        }
    }
    // quantidade de pedidos por mes ou por periodo * (faixa de datas SARGable)
    public function pedidosPorMes($ano_referencia, $mes_referencia = null)
    {
        $anoInt = (int)($ano_referencia ?? date('Y'));

        if (!empty($mes_referencia)) {
            $mesInt = (int)$mes_referencia;
            $dataInicio = sprintf('%04d-%02d-01 00:00:00', $anoInt, $mesInt);
            $dataFim = date('Y-m-d 00:00:00', strtotime($dataInicio . ' +1 month'));
        } else {
            $dataInicio = sprintf('%04d-01-01 00:00:00', $anoInt);
            $dataFim = sprintf('%04d-01-01 00:00:00', $anoInt + 1);
        }

        $sql = "SELECT
                MONTH(data_pedido) AS mes,
                COUNT(*) AS total_pedidos,
                SUM(CASE WHEN status_pedido = 'Finalizado' THEN 1 ELSE 0 END) AS pedidos_finalizados,
                SUM(CASE WHEN status_pedido = 'Cancelado' THEN 1 ELSE 0 END) AS pedidos_cancelados,
                SUM(CASE WHEN status_pedido NOT IN ('Finalizado', 'Cancelado') THEN 1 ELSE 0 END) AS pedidos_abertos,
                SUM(CASE WHEN status_pedido = 'Finalizado' THEN valor_total ELSE 0 END) AS faturamento
                FROM pedido
                WHERE data_pedido >= :data_inicio AND data_pedido < :data_fim
                GROUP BY MONTH(data_pedido)
                ORDER BY mes ASC";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':data_inicio', $dataInicio, PDO::PARAM_STR);
            $query->bindValue(':data_fim', $dataFim, PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao buscar pedidos por mês: " . $e->getMessage());
            return false;
        }
    }

    // Resumo de Pedidos por Cliente
    public function resumoPedidosPorCliente($id_cliente = null)
    {

        $this->setIdCliente($id_cliente);
        $sql = "SELECT
                c.id_cliente,
                c.nome_fantasia,
                MAX(p.data_pedido) AS data_ultimo_pedido,
                COUNT(p.id_pedido) AS total_pedidos,
                SUM(CASE WHEN p.status_pedido = 'Pendente' THEN 1 ELSE 0 END) AS total_pendente,
                SUM(CASE WHEN p.status_pedido = 'Aguardando Pagamento' THEN 1 ELSE 0 END) AS total_em_andamento,
                SUM(CASE WHEN p.status_pedido = 'Cancelado' THEN 1 ELSE 0 END) AS total_cancelado,
                SUM(CASE WHEN p.status_pedido = 'Finalizado' THEN 1 ELSE 0 END) AS total_finalizado
            FROM pedido p
            INNER JOIN cliente c ON p.id_cliente = c.id_cliente";

        if (!empty($id_cliente)) {
            $sql .= " WHERE c.id_cliente = :id_cliente";
        }

        $sql .= " GROUP BY c.id_cliente, c.nome_fantasia
                ORDER BY data_ultimo_pedido DESC";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);

            if (!empty($id_cliente)) {
                $query->bindValue(':id_cliente', $this->getIdCliente(), PDO::PARAM_INT);
            }

            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            return false;
        }
    }
    // Pedidos por status
    public function pedidosPorStatus($status = null, $data_inicio = null, $data_fim = null)
    {
        $sql = "SELECT
                status_pedido,
                COUNT(*) AS total_pedidos,
                SUM(valor_total) AS valor_total
            FROM pedido
            WHERE 1=1";

        // Filtra por status se informado
        if (!empty($status)) {
            $sql .= " AND status_pedido = :status";
        }

        // Filtro de datas - dependendo do status, usa uma data diferente
        if (!empty($data_inicio)) {
            if (in_array($status, ['Finalizado', 'Cancelado'])) {
                $sql .= " AND data_finalizacao >= :data_inicio";
            } else {
                $sql .= " AND data_pedido >= :data_inicio";
            }
        }

        if (!empty($data_fim)) {
            if (in_array($status, ['Finalizado', 'Cancelado'])) {
                $sql .= " AND data_finalizacao <= :data_fim";
            } else {
                $sql .= " AND data_pedido <= :data_fim";
            }
        }

        // Agrupa por status para manter compatibilidade com ONLY_FULL_GROUP_BY
        $sql .= " GROUP BY status_pedido ORDER BY total_pedidos DESC";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);

            if (!empty($status)) {
                $query->bindValue(':status', $status, PDO::PARAM_STR);
            }
            if (!empty($data_inicio)) {
                $inicio = strlen($data_inicio) === 10 ? $data_inicio . ' 00:00:00' : $data_inicio;
                $query->bindValue(':data_inicio', $inicio);
            }
            if (!empty($data_fim)) {
                $fim = strlen($data_fim) === 10 ? $data_fim . ' 23:59:59' : $data_fim;
                $query->bindValue(':data_fim', $fim);
            }

            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro em pedidosPorStatus: " . $e->getMessage());
            return false;
        }
    }
    // Pedidos com maior valor
    public function pedidosMaiorValor($limite)
    {
        $limite = (int)$limite;
        if ($limite <= 0) {
            $limite = 10;
        }

        $sql = "SELECT
                p.id_pedido,
                p.numero_pedido,
                p.data_pedido,
                c.nome_fantasia,
                p.valor_total
            FROM pedido p
            INNER JOIN cliente c ON p.id_cliente = c.id_cliente
            WHERE p.status_pedido = 'Finalizado'
            ORDER BY p.valor_total DESC
            LIMIT $limite";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->query($sql);
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro em pedidosMaiorValor: " . $e->getMessage());
            return false;
        }
    }
    // Produtos que nunca foram vendidos
    public function produtosNuncaVendidos()
    {
        // Consulta para buscar produtos que nunca foram vendidos
        // o select principal busca os dados dos produtos
        // e o subselect verifica se o produto já foi vendido em algum pedido finalizado
        // o select distinct busca apenas produtos únicos
        $sql = "SELECT
                pr.id_produto,
                pr.nome_produto,
                pr.valor_venda,
                pr.quantidade,
                pr.data_compra
            FROM produto pr
            WHERE pr.id_produto NOT IN (
                SELECT DISTINCT ip.id_produto FROM item_pedido ip
                INNER JOIN pedido p ON ip.id_pedido = p.id_pedido
                WHERE p.status_pedido = 'Finalizado'
            )
            ORDER BY pr.nome_produto ASC";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro em produtosNuncaVendidos: " . $e->getMessage());
            return false;
        }
    }


    // Retorna variação de vendas mês a mês para um produto específico
    public function variacaoVendasPorProduto($id_produto, $ano_faturamento)
    {
        try {
            $bd = $this->conectarBanco();
            // Consulta agregada por mês
            $sql = "SELECT
                    MONTH(p.data_pedido) AS mes,
                    SUM(ip.quantidade) AS total_quantidade,
                    SUM(ip.totalValor_produto) AS total_vendido
                    FROM pedido p
                    INNER JOIN item_pedido ip ON p.id_pedido = ip.id_pedido
                    WHERE ip.id_produto = :id_produto
                        AND YEAR(p.data_pedido) = :ano_faturamento
                        AND p.status_pedido = 'Finalizado'
                    GROUP BY MONTH(p.data_pedido)
                    ORDER BY mes ASC";

            $query = $bd->prepare($sql);
            $query->bindValue(':id_produto', $id_produto, PDO::PARAM_INT);
            $query->bindValue(':ano_faturamento', $ano_faturamento, PDO::PARAM_STR);
            $query->execute();

            // Inicializa todos os meses com zero
            $resultado = [];
            for ($i = 1; $i <= 12; $i++) {
                $resultado[$i] = [
                    'mes' => $i,
                    'total_quantidade' => 0,
                    'total_vendido' => 0.00
                ];
            }

            // Preenche com dados reais
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $linha) {
                $resultado[(int)$linha['mes']] = [
                    'mes' => (int)$linha['mes'],
                    'total_quantidade' => (float)$linha['total_quantidade'],
                    'total_vendido' => (float)$linha['total_vendido']
                ];
            }

            return $resultado;
        } catch (PDOException $e) {
            error_log("Erro ao buscar variação de vendas: " . $e->getMessage());
            return false;
        }
    }
    // Lucro Bruto Mensal
    public function lucroBrutoMensal($ano, $mes)
    {
        try {
            $bd = $this->conectarBanco();

            $sql = "SELECT
                    YEAR(p.data_pedido) AS ano,
                    MONTH(p.data_pedido) AS mes,
                    SUM(ip.totalValor_produto) AS total_vendas,
                    SUM(pr.custo_compra * ip.quantidade) AS total_custo,
                    (SUM(ip.totalValor_produto) - SUM(pr.custo_compra * ip.quantidade)) AS lucro_bruto
                FROM pedido p
                LEFT JOIN item_pedido ip ON p.id_pedido = ip.id_pedido
                LEFT JOIN produto pr ON ip.id_produto = pr.id_produto
                WHERE YEAR(p.data_pedido) = :ano
                  AND p.status_pedido = 'Finalizado'";

            // Filtro opcional por mês
            if (!empty($mes)) {
                $sql .= " AND MONTH(p.data_pedido) = :mes";
            }

            $sql .= " GROUP BY YEAR(p.data_pedido), MONTH(p.data_pedido)
                    ORDER BY mes ASC";

            $query = $bd->prepare($sql);
            $query->bindValue(':ano', $ano, PDO::PARAM_INT);

            if (!empty($mes)) {
                $query->bindValue(':mes', $mes, PDO::PARAM_INT);
            }

            $query->execute();
            $dados = $query->fetchAll(PDO::FETCH_ASSOC);

            // Se for retorno de todos os meses, inicializa meses vazios
            if (empty($mes)) {
                $resultado = [];
                for ($i = 1; $i <= 12; $i++) {
                    $resultado[$i] = [
                        'ano' => $ano,
                        'mes' => $i,
                        'total_vendas' => 0,
                        'total_custo' => 0,
                        'lucro_bruto' => 0
                    ];
                }
                foreach ($dados as $linha) {
                    $resultado[(int)$linha['mes']] = $linha;
                }
                return $resultado;
            }
            return $dados;
        } catch (PDOException $e) {
            error_log("Erro ao calcular lucro bruto mensal: " . $e->getMessage());
            return false;
        }
    }
    // busca de pedido para a impresssao de pedido
    public function buscarPedidosPorNumero($numero_pedido)
    {
        $this->setNumeroPedido($numero_pedido);

        $sql = "SELECT
            p.numero_pedido,
            p.data_pedido,
            p.status_pedido,
            p.valor_total,
            p.valor_frete,

            -- Cliente
            c.id_cliente,
            c.nome_fantasia,
            c.cnpj_cliente,
            -- Forma de pagamento
            fp.id_forma_pagamento,
            fp.descricao,

            -- Itens do pedido
            ip.id_item_pedido,
            ip.id_produto,
            pr.nome_produto,
            ip.quantidade,
            ip.valor_unitario,
            ip.totalValor_produto,
            pr.largura,
            cr.nome_cor as cor,

            -- usuario que fez o pedido
            u.nome_usuario

            FROM pedido p
            INNER JOIN cliente c ON p.id_cliente = c.id_cliente
            INNER JOIN forma_pagamento fp ON p.id_forma_pagamento = fp.id_forma_pagamento
            LEFT JOIN item_pedido ip ON p.id_pedido = ip.id_pedido
            LEFT JOIN produto pr ON ip.id_produto = pr.id_produto
            LEFT JOIN cor cr ON pr.id_cor = cr.id_cor
            LEFT JOIN usuario u ON p.id_usuario = u.id_usuario
            WHERE p.numero_pedido = :numero_pedido";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':numero_pedido', $this->getNumeroPedido(), PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            error_log("Erro ao consultar pedidos: " . $e->getMessage());
            return false;
        }
    }
    //metodo de carrega os dados da notificao de pedidos Pendentes ou Aguardando Pagamento
    public function pedidosPendentesOuAguardando()
    {
        try {
            $bd = $this->conectarBanco();

            $sql = "SELECT 
                c.nome_fantasia AS nome_cliente,
                p.numero_pedido,
                p.status_pedido
                FROM pedido p
                INNER JOIN cliente c ON c.id_cliente = p.id_cliente
                WHERE p.status_pedido IN ('Pendente', 'Aguardando Pagamento')
                ORDER BY p.data_pedido DESC
        ";

            $query = $bd->prepare($sql);
            $query->execute();
            $pedidos = $query->fetchAll(PDO::FETCH_ASSOC);

            // Contagem separada por status
            $contagem = [
                'Pendente' => 0,
                'Aguardando Pagamento' => 0
            ];

            foreach ($pedidos as $pedido) {
                if (isset($contagem[$pedido['status_pedido']])) {
                    $contagem[$pedido['status_pedido']]++;
                }
            }

            return [
                'lista' => $pedidos,
                'contagem' => $contagem
            ];
        } catch (PDOException $e) {
            error_log("Erro ao buscar pedidos pendentes/aguardando: " . $e->getMessage());
            return false;
        }
    }

    // =========================================================================
    // CONSULTAS OTIMIZADAS PARA O DASHBOARD (KPIs E NOVOS GRÁFICOS)
    // =========================================================================

    /**
     * Lista todos os anos disponíveis para seleção no Dashboard, sempre garantindo
     * o ano vigente no topo seguido pelos anos anteriores com pedidos registrados.
     */
    public function listarAnosDisponiveisDashboard(): array
    {
        $anoAtual = (int)date('Y');
        $anos = [$anoAtual];
        try {
            $bd = $this->conectarBanco();
            $lista = $bd->query("SELECT DISTINCT YEAR(data_pedido) AS ano FROM pedido WHERE data_pedido IS NOT NULL ORDER BY ano DESC")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($lista as $a) {
                $anoInt = (int)$a;
                if ($anoInt > 0 && !in_array($anoInt, $anos, true)) {
                    $anos[] = $anoInt;
                }
            }
            rsort($anos);
        } catch (PDOException $e) {
            error_log("Erro ao listar anos disponíveis do dashboard: " . $e->getMessage());
        }
        return $anos;
    }

    /**
     * Evolução diária agregada para o gráfico de Pedidos Recentes:
     * - No ano vigente: exibe exclusivamente os últimos N dias corridos (sem misturar anos antigos).
     * - Ao selecionar um ano anterior: exibe os últimos 10 dias com movimentação daquele ano escolhido.
     */
    public function pedidosRecentesDashboard(int $dias = 7, ?int $ano = null): array
    {
        $anoAtual = (int)date('Y');
        $anoAlvo = ($ano !== null && $ano > 0) ? $ano : $anoAtual;

        try {
            $bd = $this->conectarBanco();

            if ($anoAlvo === $anoAtual) {
                $sqlRecentes = "SELECT
                        DATE(data_pedido) AS data_pedido,
                        COUNT(*) AS qtd_pedidos,
                        SUM(valor_total) AS valor_total
                    FROM pedido
                    WHERE data_pedido >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)
                    GROUP BY DATE(data_pedido)
                    ORDER BY data_pedido ASC";
                $stmt = $bd->prepare($sqlRecentes);
                $stmt->bindValue(':dias', max(1, min(30, $dias)), PDO::PARAM_INT);
                $stmt->execute();
                return [
                    'dados'      => $stmt->fetchAll(PDO::FETCH_OBJ) ?: [],
                    'historico'  => false,
                ];
            }

            // Quando o usuário escolhe explicitamente um ano anterior, exibe os últimos 10 dias ativos daquele ano
            $ini = sprintf('%04d-01-01 00:00:00', $anoAlvo);
            $fim = sprintf('%04d-01-01 00:00:00', $anoAlvo + 1);
            $sqlAnoAnterior = "SELECT * FROM (
                    SELECT
                        DATE(data_pedido) AS data_pedido,
                        COUNT(*) AS qtd_pedidos,
                        SUM(valor_total) AS valor_total
                    FROM pedido
                    WHERE data_pedido >= :ini AND data_pedido < :fim
                    GROUP BY DATE(data_pedido)
                    ORDER BY data_pedido DESC
                    LIMIT 10
                ) AS ultimos
                ORDER BY ultimos.data_pedido ASC";
            $stmt = $bd->prepare($sqlAnoAnterior);
            $stmt->bindValue(':ini', $ini, PDO::PARAM_STR);
            $stmt->bindValue(':fim', $fim, PDO::PARAM_STR);
            $stmt->execute();
            return [
                'dados'     => $stmt->fetchAll(PDO::FETCH_OBJ) ?: [],
                'historico' => true,
            ];
        } catch (PDOException $e) {
            error_log("Erro ao buscar evolução recente de pedidos: " . $e->getMessage());
            return ['dados' => [], 'historico' => false];
        }
    }

    /**
     * Distribuição geral de pedidos por status (gráfico de rosca no dashboard).
     */
    public function distribuicaoStatusPedidos(?int $ano = null): array
    {
        $sql = "SELECT
                status_pedido,
                COUNT(*) AS quantidade,
                COALESCE(SUM(valor_total), 0) AS valor_total
            FROM pedido";
        if ($ano !== null) {
            $sql .= " WHERE data_pedido >= :ini AND data_pedido < :fim";
        }
        $sql .= " GROUP BY status_pedido ORDER BY quantidade DESC";

        try {
            $bd = $this->conectarBanco();
            $stmt = $bd->prepare($sql);
            if ($ano !== null) {
                $stmt->bindValue(':ini', sprintf('%04d-01-01 00:00:00', $ano), PDO::PARAM_STR);
                $stmt->bindValue(':fim', sprintf('%04d-01-01 00:00:00', $ano + 1), PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        } catch (PDOException $e) {
            error_log("Erro ao buscar distribuição por status: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Faturamento vs. Lucro Bruto Mensal (pedidos finalizados no ano de referência).
     */
    public function faturamentoELucroMensal(int $ano): array
    {
        $ini = sprintf('%04d-01-01 00:00:00', $ano);
        $fim = sprintf('%04d-01-01 00:00:00', $ano + 1);
        $sql = "SELECT
                MONTH(p.data_pedido) AS mes,
                COALESCE(SUM(ip.quantidade * ip.valor_unitario), 0) AS faturamento,
                COALESCE(SUM(ip.quantidade * ip.custo_compra), 0) AS custo_total,
                COALESCE(SUM(ip.quantidade * (ip.valor_unitario - ip.custo_compra)), 0) AS lucro_bruto
            FROM pedido p
            INNER JOIN item_pedido ip ON ip.id_pedido = p.id_pedido
            WHERE p.status_pedido = 'Finalizado'
              AND p.data_pedido >= :ini
              AND p.data_pedido < :fim
            GROUP BY MONTH(p.data_pedido)
            ORDER BY mes ASC";
        try {
            $bd = $this->conectarBanco();
            $stmt = $bd->prepare($sql);
            $stmt->bindValue(':ini', $ini, PDO::PARAM_STR);
            $stmt->bindValue(':fim', $fim, PDO::PARAM_STR);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        } catch (PDOException $e) {
            error_log("Erro ao buscar faturamento e lucro mensal: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Estoque atual (metros e quantidade de itens) agrupado por tipo de produto.
     */
    public function estoquePorTipoProduto(int $limite = 8): array
    {
        $sql = "SELECT
                COALESCE(tp.nome_tipo, 'Sem Tipo') AS nome_tipo,
                COUNT(pr.id_produto) AS qtd_produtos,
                COALESCE(SUM(pr.quantidade), 0) AS total_metros,
                COALESCE(SUM(pr.quantidade * pr.valor_venda), 0) AS valor_estoque
            FROM produto pr
            LEFT JOIN tipo_produto tp ON pr.id_tipo_produto = tp.id_tipo_produto
            GROUP BY tp.id_tipo_produto, tp.nome_tipo
            ORDER BY total_metros DESC
            LIMIT :limite";
        try {
            $bd = $this->conectarBanco();
            $stmt = $bd->prepare($sql);
            $stmt->bindValue(':limite', max(1, min(15, $limite)), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        } catch (PDOException $e) {
            error_log("Erro ao buscar estoque por tipo de produto: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Indicadores consolidados (KPIs) para os cartões superiores do dashboard.
     */
    public function resumoKpisDashboard(int $ano): array
    {
        $ini = sprintf('%04d-01-01 00:00:00', $ano);
        $fim = sprintf('%04d-01-01 00:00:00', $ano + 1);
        try {
            $bd = $this->conectarBanco();
            $stmtPed = $bd->prepare("SELECT
                    COUNT(*) AS total_pedidos,
                    SUM(CASE WHEN status_pedido = 'Finalizado' THEN 1 ELSE 0 END) AS finalizados,
                    SUM(CASE WHEN status_pedido IN ('Pendente', 'Aguardando Pagamento') THEN 1 ELSE 0 END) AS em_espera,
                    COALESCE(SUM(CASE WHEN status_pedido = 'Finalizado' THEN valor_total ELSE 0 END), 0) AS faturamento
                FROM pedido
                WHERE data_pedido >= :ini AND data_pedido < :fim");
            $stmtPed->bindValue(':ini', $ini, PDO::PARAM_STR);
            $stmtPed->bindValue(':fim', $fim, PDO::PARAM_STR);
            $stmtPed->execute();
            $ped = $stmtPed->fetch(PDO::FETCH_ASSOC) ?: [];

            $stmtLucro = $bd->prepare("SELECT
                    COALESCE(SUM(ip.quantidade * ip.valor_unitario), 0) AS receita_itens,
                    COALESCE(SUM(ip.quantidade * (ip.valor_unitario - ip.custo_compra)), 0) AS lucro_bruto
                FROM pedido p
                INNER JOIN item_pedido ip ON ip.id_pedido = p.id_pedido
                WHERE p.status_pedido = 'Finalizado'
                  AND p.data_pedido >= :ini AND p.data_pedido < :fim");
            $stmtLucro->bindValue(':ini', $ini, PDO::PARAM_STR);
            $stmtLucro->bindValue(':fim', $fim, PDO::PARAM_STR);
            $stmtLucro->execute();
            $luc = $stmtLucro->fetch(PDO::FETCH_ASSOC) ?: [];

            $estoqueBaixo = (int)$bd->query("SELECT COUNT(*) FROM produto WHERE quantidade <= quantidade_minima")->fetchColumn();

            $faturamento = (float)($ped['faturamento'] ?? 0);
            $finalizados = (int)($ped['finalizados'] ?? 0);
            $receitaItens = (float)($luc['receita_itens'] ?? 0);
            $lucroBruto = (float)($luc['lucro_bruto'] ?? 0);

            return [
                'faturamento'       => $faturamento,
                'lucro_bruto'       => $lucroBruto,
                'margem_media'      => $receitaItens > 0 ? round(($lucroBruto / $receitaItens) * 100, 1) : 0.0,
                'total_pedidos'     => (int)($ped['total_pedidos'] ?? 0),
                'finalizados'       => $finalizados,
                'ticket_medio'      => $finalizados > 0 ? round($faturamento / $finalizados, 2) : 0.0,
                'pedidos_em_espera' => (int)($ped['em_espera'] ?? 0),
                'estoque_baixo'     => $estoqueBaixo,
            ];
        } catch (PDOException $e) {
            error_log("Erro ao calcular KPIs do dashboard: " . $e->getMessage());
            return [
                'faturamento' => 0, 'lucro_bruto' => 0, 'margem_media' => 0,
                'total_pedidos' => 0, 'finalizados' => 0, 'ticket_medio' => 0,
                'pedidos_em_espera' => 0, 'estoque_baixo' => 0,
            ];
        }
    }

    // Busca dinâmica leve para autocomplete de pedidos por número ou cliente (LIMIT 25)
    public function consultarNumeroPedidoDinamico($termo)
    {
        $sql = "SELECT p.id_pedido, p.numero_pedido, p.status_pedido, p.valor_total, c.nome_fantasia
                FROM pedido p
                INNER JOIN cliente c ON c.id_cliente = p.id_cliente
                WHERE CAST(p.numero_pedido AS CHAR) LIKE :termo
                   OR c.nome_fantasia LIKE :termo
                ORDER BY p.data_pedido DESC, p.id_pedido DESC
                LIMIT 25";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':termo', '%' . $termo . '%', PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erro na busca dinâmica de pedidos: " . $e->getMessage());
            return [];
        }
    }
};
