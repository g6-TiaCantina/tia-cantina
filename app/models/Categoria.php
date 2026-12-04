<?php

class Categoria
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    // Lista somente as categorias ativas
    public function listarAtivas(): array
    {
        $sql = "SELECT id, nome, descricao, ativa
                FROM categorias
                WHERE ativa = 1
                ORDER BY nome ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Lista todas as categorias
    // Lista todas as categorias e permite pesquisar pelo nome
    public function listarTodas(string $busca = ''): array
    {
        $sql = "SELECT
                    c.id,
                    c.nome,
                    c.descricao,
                    c.ativa,
                    COUNT(p.id) AS total_produtos
                FROM categorias c
                LEFT JOIN produtos p
                    ON p.categoria_id = c.id
                WHERE c.nome LIKE :busca
                GROUP BY
                    c.id,
                    c.nome,
                    c.descricao,
                    c.ativa
                ORDER BY c.nome ASC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'busca' => '%' . trim($busca) . '%'
        ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
    // Busca uma categoria pelo ID
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT id, nome, descricao, ativa
                FROM categorias
                WHERE id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        $categoria = $stmt->fetch(PDO::FETCH_ASSOC);

        return $categoria ?: null;
    }

    // Cadastra uma categoria
    public function cadastrar(array $dados): int
    {
        $sql = "INSERT INTO categorias
                    (nome, descricao, ativa)
                VALUES
                    (:nome, :descricao, 1)";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null
        ]);

        return (int) $this->db->lastInsertId();
    }

    // Atualiza uma categoria
    public function atualizar(int $id, array $dados): bool
    {
        $sql = "UPDATE categorias
                SET nome = :nome,
                    descricao = :descricao
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null,
            'id' => $id
        ]);
    }

    // Ativa ou desativa uma categoria
    public function alterarStatus(int $id, int $ativa): bool
    {
        $sql = "UPDATE categorias
                SET ativa = :ativa
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'ativa' => $ativa,
            'id' => $id
        ]);
    }

        // Exclui uma categoria somente se não possuir produtos
    public function excluir(int $id): bool
    {
        $sql = "DELETE FROM categorias
                WHERE id = :id
                AND NOT EXISTS (
                    SELECT 1
                    FROM produtos
                    WHERE produtos.categoria_id = categorias.id
                )";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'id' => $id
        ]);

        return $stmt->rowCount() > 0;
    }
}