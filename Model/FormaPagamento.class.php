<?php
//Classe Cliente
//incluir classe conexao
include_once 'Conexao.class.php';

class FormaPagamento extends Conexao
{
    // atributos
    private $id_forma_pagamento;
    private $descricao;

    // metodos getters e setters
    public function getIdFormaPagamento()
    {
        return $this->id_forma_pagamento;
    }
    public function setIdFormaPagamento($id_forma_pagamento)
    {
        $this->id_forma_pagamento = $id_forma_pagamento;
    }
    public function getDescricao()
    {
        return $this->descricao;
    }
    public function setDescricao($descricao)
    {
        $this->descricao = $descricao;
    }

    // metodo cadastrar forma de pagamento
    public function cadastrarFormaPagamento($descricao)
    {
        // settar atributos
        $this->setDescricao($descricao);

        try {
            //blidagem dos dados
            // sql para inserir no banco de dados
            $sql = "INSERT INTO forma_pagamento (descricao) VALUES (:descricao)";
            // preparar a query e blindar os parâmetros da tabela forma de pagamento
            //conectar com o banco
            $bd = $this->conectarBanco();
            //preparar o sql
            $query = $bd->prepare($sql);
            // bind dos parâmetros
            $query->bindValue(":descricao", $this->getDescricao(), PDO::PARAM_STR);
            // executar a query
            $query->execute();
            return true;
        } catch (Exception $e) {
            error_log("Erro ao cadastrar forma de pagamento: " . $e->getMessage());
            print "Erro ao cadastrar forma de pagamento: " . $e->getMessage();
            return false;
        }
    }
    // metodo de alterar forma de pagamento
    public function alterarFormaPagamento($id_forma_pagamento, $descricao)
    {
        // settar atributos
        $this->setIdFormaPagamento($id_forma_pagamento);
        $this->setDescricao($descricao);

        try {
            // sql para atualizar no banco de dados
            $sql = "UPDATE forma_pagamento SET descricao = :descricao WHERE id_forma_pagamento = :id_forma_pagamento";
            // preparar a query e blindar os parâmetros da tabela forma de pagamento
            //conectar com o banco
            $bd = $this->conectarBanco();
            //preparar o sql
            $query = $bd->prepare($sql);
            // bind dos parâmetros
            $query->bindValue(":id_forma_pagamento", $this->getIdFormaPagamento(), PDO::PARAM_INT);
            $query->bindValue(":descricao", $this->getDescricao(), PDO::PARAM_STR);
            // executar a query
            $query->execute();
            return true;
        } catch (Exception $e) {
            error_log("Erro ao alterar forma de pagamento: " . $e->getMessage());
            print "Erro ao alterar forma de pagamento: " . $e->getMessage();
            return false;
        }
    }
    // Método para excluir forma de pagamento
    public function excluirFormaPagamento($id_forma_pagamento)
    {
        $this->setIdFormaPagamento($id_forma_pagamento);

        try {
            // Verificar se a forma de pagamento está em uso (opcional, se tiver relação com pedidos)
            $sqlCheck = "SELECT COUNT(*) AS quantidade FROM pedido WHERE id_forma_pagamento = :id_forma_pagamento";
            $bd = $this->conectarBanco();
            $queryCheck = $bd->prepare($sqlCheck);
            $queryCheck->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            $queryCheck->execute();
            $resultadoCheck = $queryCheck->fetch(PDO::FETCH_OBJ);

            if ($resultadoCheck->quantidade > 0) {
                return [
                    'sucesso' => false,
                    'mensagem' => "Não é possível excluir esta forma de pagamento, pois está associada a pedidos existentes."
                ];
            }

            // Se não estiver em uso, excluir
            $sql = "DELETE FROM forma_pagamento WHERE id_forma_pagamento = :id_forma_pagamento";
            $query = $bd->prepare($sql);
            $query->bindValue(':id_forma_pagamento', $this->getIdFormaPagamento(), PDO::PARAM_INT);
            $query->execute();

            return [
                'sucesso' => true,
                'mensagem' => "Forma de pagamento excluída com sucesso."
            ];
        } catch (PDOException $e) {
            return [
                'sucesso' => false,
                'mensagem' => "Erro ao excluir forma de pagamento: " . $e->getMessage()
            ];
        }
    }

    // Conta total de formas de pagamento para paginação "Carregar mais"
    public function contarFormasPagamento($descricao = null): int
    {
        $sql = "SELECT COUNT(*) FROM forma_pagamento";
        if (!empty($descricao)) {
            $sql .= " WHERE descricao LIKE :descricao";
        }
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            if (!empty($descricao)) {
                $query->bindValue(":descricao", "%" . $descricao . "%", PDO::PARAM_STR);
            }
            $query->execute();
            return (int)$query->fetchColumn();
        } catch (Exception $e) {
            error_log("Erro ao contar formas de pagamento: " . $e->getMessage());
            return 0;
        }
    }

    // metodo de cosultar forma de pagamento (com suporte opcional a LIMIT/OFFSET)
    public function consultarFormaPagamento($descricao, $limite = null, $offset = 0)
    {
        // Armazena o valor recebido no atributo da classe
        $this->setDescricao($descricao);

        // SQL base
        $sql = "SELECT * FROM forma_pagamento";

        // Se a descrição não estiver vazia, adiciona condição
        if (!empty($this->getDescricao())) {
            $sql .= " WHERE descricao LIKE :descricao";
        }

        $sql .= " ORDER BY descricao ASC";

        if ($limite !== null && (int)$limite > 0) {
            $sql .= " LIMIT :limite OFFSET :offset";
        }

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);

            // Se houver descrição, faz o bind com o parâmetro LIKE
            if (!empty($this->getDescricao())) {
                $query->bindValue(":descricao", "%" . $this->getDescricao() . "%", PDO::PARAM_STR);
            }
            if ($limite !== null && (int)$limite > 0) {
                $query->bindValue(":limite", (int)$limite, PDO::PARAM_INT);
                $query->bindValue(":offset", max(0, (int)$offset), PDO::PARAM_INT);
            }
            $query->execute();
            // Retorna todos os resultados encontrados
            $resultados = $query->fetchAll(PDO::FETCH_OBJ);
            return $resultados;
        } catch (Exception $e) {
            error_log("Erro ao consultar forma de pagamento: " . $e->getMessage());
            return false;
        }
    }

    // Busca dinâmica leve para autocomplete de formas de pagamento (LIMIT 25)
    public function consultarFormaPagamentoDinamico($termo)
    {
        $sql = "SELECT id_forma_pagamento, descricao
                FROM forma_pagamento
                WHERE descricao LIKE :termo
                ORDER BY descricao ASC
                LIMIT 25";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':termo', '%' . $termo . '%', PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erro na busca dinâmica de forma de pagamento: " . $e->getMessage());
            return [];
        }
    }
}
