<?php
// Incluindo classe de conexao
include_once 'Conexao.class.php';

// Classe Usuario
class Perfil extends Conexao
{
    private $id_perfil = null;
    private $perfil_usuario = null;

    // getters e setters
    public function getIdPerfil()
    {
        return $this->id_perfil;
    }
    public function setIdPerfil($id_perfil)
    {
        $this->id_perfil = $id_perfil;
    }
    public function getPerfilUsuario()
    {
        return $this->perfil_usuario;
    }
    public function setPerfilUsuario($perfil_usuario)
    {
        $this->perfil_usuario = $perfil_usuario;
    }
    // Método para cadastrar um novo Perfil
    public function cadastrarPerfil($perfil_usuario)
    {
        // Atributos para
        $this->setPerfilUsuario($perfil_usuario);
        // Montar query
        $sql = "INSERT INTO perfil_usuario (perfil_usuario) VALUES (:perfil_usuario)";
        // Executar a query
        try {
            // Conectar com o banco
            $bd = $this->conectarBanco();
            // Preparar o sql
            $query = $bd->prepare($sql);
            // Bindar valores
            $query->bindValue(':perfil_usuario', $this->getPerfilUsuario(), PDO::PARAM_STR);
            // Executar query
            $query->execute();
            // Retornar true se cadastrado com sucesso
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao cadastrar perfil: " . $e->getMessage());
            // Retornar false
            return false;
        }
    }
    // Método para excluir um Perfil
    public function excluirPerfil($id_perfil)
    {
        // Atributos para
        $this->setIdPerfil($id_perfil);

        $perfilUsado = $this->verificarUsoPerfil($this->getIdPerfil());

        if ($perfilUsado === false || $perfilUsado > 0) {
            return false;
        }

        // Montar query
        $sql = "DELETE FROM perfil_usuario WHERE id_perfil = :id_perfil";
        // Executar a query
        try {
            // Conectar com o banco
            $bd = $this->conectarBanco();
            // Preparar o sql
            $query = $bd->prepare($sql);
            // Bindar valores
            $query->bindValue(':id_perfil', $this->getIdPerfil(), PDO::PARAM_INT);
            // Executar query
            $query->execute();
            // Retornar true se excluído com sucesso
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao excluir perfil: " . $e->getMessage());
            // Retornar false
            return false;
        }
    }
    private function verificarUsoPerfil($id_perfil)
    {
        $sql = "SELECT COUNT(*) FROM usuario WHERE id_perfil = :id_perfil";

        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':id_perfil', $id_perfil, PDO::PARAM_INT);
            $query->execute();
            return $query->fetchColumn(); // Retorna a contagem
        } catch (PDOException $e) {
            error_log("Erro ao verificar uso do perfil: " . $e->getMessage());
            return false;
        }
    }
    // Método para atualizar um Perfil
    public function alterarPerfil($id_perfil, $perfil_usuario)
    {
        // Atributos para
        $this->setIdPerfil($id_perfil);
        $this->setPerfilUsuario($perfil_usuario);
        // Montar query
        $sql = "UPDATE perfil_usuario SET perfil_usuario = :perfil_usuario WHERE perfil_usuario.id_perfil = :id_perfil";
        // Executar a query
        try {
            // Conectar com o banco
            $bd = $this->conectarBanco();
            // Preparar o sql
            $query = $bd->prepare($sql);
            // Bindar valores
            $query->bindValue(':id_perfil', $this->getIdPerfil(), PDO::PARAM_INT);
            $query->bindValue(':perfil_usuario', $this->getPerfilUsuario(), PDO::PARAM_STR);
            // Executar query
            $query->execute();
            // Retornar true se atualizado com sucesso
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao atualizar perfil: " . $e->getMessage());
            // Retornar false
            return false;
        }
    }
    // Conta total de perfis para paginação "Carregar mais"
    public function contarPerfis($perfil_usuario = null): int
    {
        $sql = "SELECT COUNT(*) FROM perfil_usuario WHERE 1=1";
        if ($perfil_usuario !== null && $perfil_usuario !== '') {
            $sql .= " AND perfil_usuario LIKE :perfil_usuario";
        }
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            if ($perfil_usuario !== null && $perfil_usuario !== '') {
                $query->bindValue(':perfil_usuario', "%" . $perfil_usuario . "%", PDO::PARAM_STR);
            }
            $query->execute();
            return (int)$query->fetchColumn();
        } catch (PDOException $e) {
            error_log("Erro ao contar perfis: " . $e->getMessage());
            return 0;
        }
    }

    // Método para consultara perfis (com suporte opcional a LIMIT/OFFSET)
    public function consultarPerfil($perfil_usuario, $limite = null, $offset = 0)
    {
        // Setar o atributo
        $this->setPerfilUsuario($perfil_usuario);
        // Montar query inicial
        $sql = "SELECT * FROM perfil_usuario WHERE 1=1";
        // Filtro
        if ($perfil_usuario !== null && $perfil_usuario !== '') {
            $sql .= " AND perfil_usuario LIKE :perfil_usuario";
        }
        // ordenar
        $sql .= " ORDER BY id_perfil ASC";

        if ($limite !== null && (int)$limite > 0) {
            $sql .= " LIMIT :limite OFFSET :offset";
        }

        try {
            // Conectar ao banco
            $bd = $this->conectarBanco();
            // Preparar a query
            $query = $bd->prepare($sql);
            // Bindar valores
            if ($perfil_usuario !== null && $perfil_usuario !== '') {
                $perfil_usuario = "%" . $perfil_usuario . "%";
                $query->bindParam(':perfil_usuario', $perfil_usuario, PDO::PARAM_STR);
            }
            if ($limite !== null && (int)$limite > 0) {
                $query->bindValue(':limite', (int)$limite, PDO::PARAM_INT);
                $query->bindValue(':offset', max(0, (int)$offset), PDO::PARAM_INT);
            }
            // Executar query
            $query->execute();
            // Retornar resultados
            $resultado = $query->fetchAll(PDO::FETCH_OBJ);
            return $resultado;
        } catch (PDOException $e) {
            // Em caso de erro
            print "Erro ao consultar: " . $e->getMessage();
            return false;
        }
    }

    // Busca dinâmica leve para autocomplete de perfis de usuário (LIMIT 25)
    public function consultarPerfilDinamico($termo)
    {
        $sql = "SELECT id_perfil, perfil_usuario
                FROM perfil_usuario
                WHERE perfil_usuario LIKE :termo
                ORDER BY perfil_usuario ASC
                LIMIT 25";
        try {
            $bd = $this->conectarBanco();
            $query = $bd->prepare($sql);
            $query->bindValue(':termo', '%' . $termo . '%', PDO::PARAM_STR);
            $query->execute();
            return $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Erro na busca dinâmica de perfil: " . $e->getMessage());
            return [];
        }
    }
}
