<?php  
  
class Usuario  
{  
    private PDO $db;  
  
    public function __construct()  
    {  
        $this->db = Database::conectar();  
    }  
  
    public function buscarPorId(int $id): ?array  
    {  
        $sql = "SELECT id, nome, email, telefone, perfil, ativo  
                FROM usuarios  
                WHERE id = :id  
                LIMIT 1";  
  
        $stmt = $this->db->prepare($sql);  
        $stmt->execute(['id' => $id]);  
  
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);  
  
        return $usuario ?: null;  
    }  
  
    public function buscarPorEmail(string $email): ?array  
    {  
        $sql = "SELECT *  
                FROM usuarios  
                WHERE email = :email  
                LIMIT 1";  
  
        $stmt = $this->db->prepare($sql);  
        $stmt->execute(['email' => $email]);  
  
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);  
  
        return $usuario ?: null;  
    }  
  
    public function listarTodos(): array  
    {  
        $sql = "SELECT id, nome, email, telefone, perfil, ativo, criado_em  
                FROM usuarios  
                ORDER BY nome ASC";  
  
        return $this->db  
            ->query($sql)  
            ->fetchAll(PDO::FETCH_ASSOC);  
    }  
  
    public function cadastrar(array $dados): int  
    {  
        $sql = "INSERT INTO usuarios  
                (nome, email, telefone, senha_hash, perfil, ativo)  
                VALUES  
                (:nome, :email, :telefone, :senha_hash, :perfil, 1)";  
  
        $stmt = $this->db->prepare($sql);  
  
        $stmt->execute([  
            'nome' => $dados['nome'],  
            'email' => $dados['email'],  
            'telefone' => $dados['telefone'] ?? null,  
            'senha_hash' => password_hash(  
                $dados['senha'],  
                PASSWORD_DEFAULT  
            ),  
            'perfil' => $dados['perfil'] ?? 'cliente'  
        ]);  
  
        return (int) $this->db->lastInsertId();  
    }  
  
    public function atualizar(int $id, array $dados): bool  
    {  
        $sql = "UPDATE usuarios  
                SET nome = :nome,  
                    email = :email,  
                    telefone = :telefone  
                WHERE id = :id";  
  
        $stmt = $this->db->prepare($sql);  
  
        return $stmt->execute([  
            'nome' => $dados['nome'],  
            'email' => $dados['email'],  
            'telefone' => $dados['telefone'] ?? null,  
            'id' => $id  
        ]);  
    }  
  
    public function alterarSenha(int $id, string $senha): bool  
    {  
        $hash = password_hash($senha, PASSWORD_DEFAULT);  
  
        $sql = "UPDATE usuarios  
                SET senha_hash = :senha  
                WHERE id = :id";  
  
        $stmt = $this->db->prepare($sql);  
  
        return $stmt->execute([  
            'senha' => $hash,  
            'id' => $id  
        ]);  
    }  
  
    public function alterarStatus(int $id, int $ativo): bool  
    {  
        $sql = "UPDATE usuarios  
                SET ativo = :ativo  
                WHERE id = :id";  
  
        $stmt = $this->db->prepare($sql);  
  
        return $stmt->execute([  
            'ativo' => $ativo,  
            'id' => $id  
        ]);  
    }  
}