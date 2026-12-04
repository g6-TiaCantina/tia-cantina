<?php

class Estoque
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    public function consultarPorProduto(int $produtoId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(quantidade_disponivel), 0)
             FROM lotes_estoque
             WHERE produto_id = :produto
               AND (data_validade IS NULL
                    OR data_validade >= CURDATE())"
        );

        $stmt->execute(['produto' => $produtoId]);

        return (int) $stmt->fetchColumn();
    }

    public function listarEstoque(): array
    {
        $sql = "SELECT
                    p.id,
                    p.nome,
                    p.estoque_minimo,
                    COALESCE(SUM(
                        CASE
                            WHEN l.data_validade IS NULL
                              OR l.data_validade >= CURDATE()
                            THEN l.quantidade_disponivel
                            ELSE 0
                        END
                    ), 0) AS quantidade
                FROM produtos p
                LEFT JOIN lotes_estoque l
                    ON l.produto_id = p.id
                GROUP BY p.id, p.nome, p.estoque_minimo
                ORDER BY p.nome ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarLotes(int $produtoId): array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM lotes_estoque
             WHERE produto_id = :produto
             ORDER BY
                 data_entrada ASC,
                 id ASC"
        );

        $stmt->execute(['produto' => $produtoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cadastrarLote(array $dados): int
    {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO lotes_estoque
                 (
                    produto_id,
                    quantidade_inicial,
                    quantidade_disponivel,
                    data_entrada,
                    data_validade,
                    custo_unitario,
                    criado_por
                 )
                 VALUES
                 (
                    :produto,
                    :quantidade,
                    :disponivel,
                    :entrada,
                    :validade,
                    :custo,
                    :usuario
                 )"
            );

            $stmt->execute([
                'produto' => $dados['produto_id'],
                'quantidade' => $dados['quantidade'],
                'disponivel' => $dados['quantidade'],
                'entrada' => $dados['data_entrada'],
                'validade' => $dados['data_validade'] ?? null,
                'custo' => $dados['custo_unitario'] ?? null,
                'usuario' => $dados['criado_por']
            ]);

            $loteId = (int) $this->db->lastInsertId();

            $stmt = $this->db->prepare(
                "INSERT INTO movimentacoes_estoque
                 (
                    produto_id, lote_id, tipo,
                    quantidade, motivo, usuario_id
                 )
                 VALUES
                 (:produto, :lote, 'entrada',
                  :quantidade, :motivo, :usuario)"
            );

            $stmt->execute([
                'produto' => $dados['produto_id'],
                'lote' => $loteId,
                'quantidade' => $dados['quantidade'],
                'motivo' => 'Entrada de novo lote',
                'usuario' => $dados['criado_por']
            ]);

            $this->db->commit();

            return $loteId;

        } catch (Throwable $erro) {
            $this->db->rollBack();
            throw $erro;
        }
    }

    public function listarEstoqueBaixo(): array
    {
        $sql = "SELECT
                    p.id,
                    p.nome,
                    p.estoque_minimo,
                    COALESCE(SUM(
                        CASE
                            WHEN l.data_validade IS NULL
                              OR l.data_validade >= CURDATE()
                            THEN l.quantidade_disponivel
                            ELSE 0
                        END
                    ), 0) AS quantidade
                FROM produtos p
                LEFT JOIN lotes_estoque l
                    ON l.produto_id = p.id
                GROUP BY p.id, p.nome, p.estoque_minimo
                HAVING quantidade <= p.estoque_minimo
                ORDER BY p.nome ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarLotesVencidos(): array
    {
        $sql = "SELECT
                    l.*,
                    p.nome AS produto
                FROM lotes_estoque l
                INNER JOIN produtos p ON p.id = l.produto_id
                WHERE l.data_validade < CURDATE()
                  AND l.quantidade_disponivel > 0
                ORDER BY l.data_validade ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarMovimentacoes(): array
    {
        $sql = "SELECT
                    m.id,
                    p.nome AS produto,
                    m.tipo,
                    m.quantidade,
                    m.motivo,
                    u.nome AS responsavel,
                    m.criado_em
                FROM movimentacoes_estoque m
                INNER JOIN produtos p
                    ON p.id = m.produto_id
                LEFT JOIN usuarios u
                    ON u.id = m.usuario_id
                ORDER BY m.criado_em DESC, m.id DESC
                LIMIT 100";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    
}