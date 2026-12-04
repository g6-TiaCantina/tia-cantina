<?php

class Produto
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    public function listarDisponiveis(): array
    {
        $sql = "SELECT
                    p.id,
                    p.nome,
                    p.descricao,
                    p.preco,
                    p.imagem,
                    p.categoria_id,
                    c.nome AS categoria
                FROM produtos p
                INNER JOIN categorias c
                    ON c.id = p.categoria_id
                WHERE p.ativo = 1
                  AND c.ativa = 1
                ORDER BY p.nome ASC";

        return $this->db
            ->query($sql)
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarTodos(): array
    {
        $sql = "SELECT
                    p.*,
                    c.nome AS categoria
                FROM produtos p
                LEFT JOIN categorias c
                    ON c.id = p.categoria_id
                ORDER BY p.nome ASC";

        return $this->db
            ->query($sql)
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT *
                FROM produtos
                WHERE id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        $produto = $stmt->fetch(PDO::FETCH_ASSOC);

        return $produto ?: null;
    }

    public function buscarPorCategoria(int $categoriaId): array
    {
        $sql = "SELECT *
                FROM produtos
                WHERE categoria_id = :categoria
                  AND ativo = 1
                ORDER BY nome ASC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'categoria' => $categoriaId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function pesquisar(string $termo): array
    {
        $sql = "SELECT *
                FROM produtos
                WHERE nome LIKE :termo
                  AND ativo = 1
                ORDER BY nome ASC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'termo' => '%' . $termo . '%'
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cadastrar(array $dados): int
    {
        $sql = "INSERT INTO produtos
                (
                    categoria_id,
                    nome,
                    descricao,
                    preco,
                    imagem,
                    ativo,
                    estoque_minimo
                )
                VALUES
                (
                    :categoria_id,
                    :nome,
                    :descricao,
                    :preco,
                    :imagem,
                    :ativo,
                    :estoque_minimo
                )";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'categoria_id' => $dados['categoria_id'],
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null,
            'preco' => $dados['preco'],
            'imagem' => $dados['imagem'] ?? null,
            'ativo' => $dados['ativo'] ?? 1,
            'estoque_minimo' => $dados['estoque_minimo'] ?? 0
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function atualizar(int $id, array $dados): bool
    {
        $sql = "UPDATE produtos
                SET categoria_id = :categoria_id,
                    nome = :nome,
                    descricao = :descricao,
                    preco = :preco,
                    imagem = :imagem,
                    estoque_minimo = :estoque_minimo
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'categoria_id' => $dados['categoria_id'],
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null,
            'preco' => $dados['preco'],
            'imagem' => $dados['imagem'] ?? null,
            'estoque_minimo' => $dados['estoque_minimo'] ?? 0,
            'id' => $id
        ]);
    }

    public function atualizarEstoqueMinimo(int $id, int $quantidade): bool
{
    if ($id <= 0 || $quantidade < 0) {
        return false;
    }

    $sql = "UPDATE produtos
            SET estoque_minimo = :quantidade
            WHERE id = :id";

    $stmt = $this->db->prepare($sql);

    return $stmt->execute([
        'quantidade' => $quantidade,
        'id' => $id
    ]);
}

    public function alterarStatus(int $id, int $ativo): bool
    {
        $sql = "UPDATE produtos
                SET ativo = :ativo
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            'ativo' => $ativo,
            'id' => $id
        ]);
    }
}