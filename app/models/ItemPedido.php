<?php

class ItemPedido
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    // Cadastrar um item no pedido
    public function cadastrar(array $dados): int
    {
        $sql = "INSERT INTO itens_pedido
                (
                    pedido_id,
                    produto_id,
                    nome_produto,
                    quantidade,
                    preco_unitario,
                    subtotal
                )
                VALUES
                (
                    :pedido_id,
                    :produto_id,
                    :nome_produto,
                    :quantidade,
                    :preco_unitario,
                    :subtotal
                )";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'pedido_id' => $dados['pedido_id'],
            'produto_id' => $dados['produto_id'],
            'nome_produto' => $dados['nome_produto'],
            'quantidade' => $dados['quantidade'],
            'preco_unitario' => $dados['preco_unitario'],
            'subtotal' => $dados['quantidade'] * $dados['preco_unitario']
        ]);

        return (int) $this->db->lastInsertId();
    }

    // Listar os itens de um pedido
    public function listarPorPedido(int $pedidoId): array
    {
        $sql = "SELECT *
                FROM itens_pedido
                WHERE pedido_id = :pedido_id
                ORDER BY id ASC";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'pedido_id' => $pedidoId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Buscar um item específico
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT *
                FROM itens_pedido
                WHERE id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Calcular o total dos itens de um pedido
    public function calcularTotal(int $pedidoId): float
    {
        $sql = "SELECT COALESCE(SUM(subtotal), 0)
                FROM itens_pedido
                WHERE pedido_id = :pedido_id";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'pedido_id' => $pedidoId
        ]);

        return (float) $stmt->fetchColumn();
    }

    // Excluir um item do pedido
    public function excluir(int $id): bool
    {
        $sql = "DELETE FROM itens_pedido
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);

        return $stmt->execute(['id' => $id]);
    }
}