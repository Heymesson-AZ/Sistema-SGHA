<?php
// Incluindo classe de conexão
include_once 'Conexao.class.php';

// Classe TipoProduto
class TipoProduto extends Conexao
{
    private $id_tipo_produto = null;
    private $nome_tipo = null;

    // Getters e Setters
    public function getIdTipoProduto()
    {
        return $this->id_tipo_produto;
    }
    public function setIdTipoProduto($id_tipo_produto)
    {
        $this->id_tipo_produto = $id_tipo_produto;
    }
    public function getNomeTipo()
    {
        return $this->nome_tipo;
    }
    public function setNomeTipo($nome_tipo)
    {
        $this->nome_tipo = $nome_tipo;
    }

    private function verificarUsoTipoProduto($id_tipo_produto)
    {
        // AÇÃO NECESSÁRIA: Confirme se a tabela 'produto' e a coluna 'id_tipo_produto'
        // estão com os nomes corretos de acordo com seu banco de dados.
        $sql = "SELECT COUNT(*) FROM produto WHERE id_tipo_produto = :id_tipo_produto";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':id_tipo_produto', $id_tipo_produto, PDO::PARAM_INT);
            $query->execute();
            return $query->fetchColumn(); // Retorna a contagem (0 ou mais)
        } catch (PDOException $e) {
            error_log("Erro ao verificar uso do tipo de produto: " . $e->getMessage());
            return false;
        }
    }
    // Método para cadastrar tipo de produto
    public function cadastrarTipo($nome_tipo)
    {
        $this->setNomeTipo($nome_tipo);
        $sql = "INSERT INTO tipo_produto (nome_tipo) VALUES (:nome_tipo)";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':nome_tipo', $this->getNomeTipo(), PDO::PARAM_STR);
            $query->execute();
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao cadastrar tipo: " . $e->getMessage());
            return false;
        }
    }
    // Método para excluir tipo de produto (com verificação)
    public function excluirTipo($id_tipo_produto)
    {
        $this->setIdTipoProduto($id_tipo_produto);

        try {
            // 1. Verificar se o tipo de produto está em uso
            $emUso = $this->verificarUsoTipoProduto($this->getIdTipoProduto());

            if ($emUso === false) {
                return [
                    'sucesso' => false,
                    'mensagem' => "Erro ao verificar vínculo do tipo de produto."
                ];
            }

            if ($emUso > 0) {
                return [
                    'sucesso' => false,
                    'mensagem' => "Não é possível excluir este tipo de produto, pois existem produtos associados a ele."
                ];
            }

            // 2. Se não estiver em uso, prosseguir com a exclusão
            $sql = "DELETE FROM tipo_produto WHERE id_tipo_produto = :id_tipo_produto";
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':id_tipo_produto', $this->getIdTipoProduto(), PDO::PARAM_INT);
            $query->execute();

            return [
                'sucesso' => true,
                'mensagem' => "Tipo de produto excluído com sucesso."
            ];
        } catch (PDOException $e) {
            error_log("Erro ao excluir tipo de produto: " . $e->getMessage());
            return [
                'sucesso' => false,
                'mensagem' => "Erro ao excluir tipo de produto."
            ];
        }
    }
    // Método para alterar tipo de produto
    public function alterarTipo($id_tipo_produto, $nome_tipo)
    {
        $this->setIdTipoProduto($id_tipo_produto);
        $this->setNomeTipo($nome_tipo);
        $sql = "UPDATE tipo_produto SET nome_tipo = :nome_tipo WHERE id_tipo_produto = :id_tipo_produto";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':id_tipo_produto', $this->getIdTipoProduto(), PDO::PARAM_INT);
            $query->bindValue(':nome_tipo', $this->getNomeTipo(), PDO::PARAM_STR);
            $query->execute();
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao alterar tipo: " . $e->getMessage());
            return false;
        }
    }
    // Conta total de tipos de produto para paginação "Carregar mais"
    public function contarTipos($nome_tipo = null): int
    {
        $sql = "SELECT COUNT(*) FROM tipo_produto WHERE 1=1";
        if ($nome_tipo !== null && !empty($nome_tipo)) {
            $sql .= " AND nome_tipo LIKE :nome_tipo";
        }
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            if ($nome_tipo !== null && !empty($nome_tipo)) {
                $query->bindValue(':nome_tipo', "%" . $nome_tipo . "%", PDO::PARAM_STR);
            }
            $query->execute();
            return (int)$query->fetchColumn();
        } catch (PDOException $e) {
            error_log("Erro ao contar tipos: " . $e->getMessage());
            return 0;
        }
    }

    // Método para consultar tipos de produto (com suporte opcional a LIMIT/OFFSET)
    public function consultarTipo($nome_tipo = null, $limite = null, $offset = 0)
    {
        // É uma boa prática listar as colunas em vez de usar SELECT *
        $sql = "SELECT id_tipo_produto, nome_tipo FROM tipo_produto WHERE 1=1";

        // Adiciona o filtro de busca apenas se a variável não for nula ou vazia
        if ($nome_tipo !== null && !empty($nome_tipo)) {
            $sql .= " AND nome_tipo LIKE :nome_tipo";
        }

        // Altera a ordenação para o campo do nome
        $sql .= " ORDER BY nome_tipo ASC";

        if ($limite !== null && (int)$limite > 0) {
            $sql .= " LIMIT :limite OFFSET :offset";
        }

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);

            // Faz o bind do parâmetro dentro da mesma condição
            if ($nome_tipo !== null && !empty($nome_tipo)) {
                $termo_busca = "%" . $nome_tipo . "%";
                $query->bindParam(':nome_tipo', $termo_busca, PDO::PARAM_STR);
            }
            if ($limite !== null && (int)$limite > 0) {
                $query->bindValue(':limite', (int)$limite, PDO::PARAM_INT);
                $query->bindValue(':offset', max(0, (int)$offset), PDO::PARAM_INT);
            }

            $query->execute();
            return $query->fetchAll(PDO::FETCH_OBJ);
        } catch (PDOException $e) {
            print "Erro ao consultar tipo: " . $e->getMessage();
            return false;
        }
    }
}
