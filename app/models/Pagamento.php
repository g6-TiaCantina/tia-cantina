<?php

class Pagamento
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    public function buscarPorPedido(int $pedidoId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM pagamentos
             WHERE pedido_id = :pedido
             ORDER BY criado_em DESC
             LIMIT 1"
        );

        $stmt->execute(['pedido' => $pedidoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listarTodos(): array
    {
        $sql = "SELECT
                    pg.*,
                    p.codigo_retirada,
                    u.nome AS cliente
                FROM pagamentos pg
                INNER JOIN pedidos p ON p.id = pg.pedido_id
                INNER JOIN usuarios u ON u.id = p.usuario_id
                ORDER BY pg.criado_em DESC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cadastrar(
        int $pedidoId,
        string $metodo,
        float $valor
    ): int {
        $metodos = ['pix', 'cartao', 'dinheiro'];

        if (!in_array($metodo, $metodos, true)) {
            throw new InvalidArgumentException('Método inválido.');
        }

        if ($valor <= 0) {
            throw new InvalidArgumentException('Valor inválido.');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO pagamentos
             (pedido_id, metodo, valor, status)
             VALUES
             (:pedido, :metodo, :valor, 'pendente')"
        );

        $stmt->execute([
            'pedido' => $pedidoId,
            'metodo' => $metodo,
            'valor' => $valor
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function atualizarStatus(
        int $pagamentoId,
        string $status,
        ?int $usuarioId = null
    ): bool {
        $statusPermitidos = [
            'pendente',
            'confirmado',
            'recusado',
            'cancelado',
            'reembolsado'
        ];

        if (!in_array($status, $statusPermitidos, true)) {
            throw new InvalidArgumentException('Status inválido.');
        }

        $stmt = $this->db->prepare(
            "UPDATE pagamentos
             SET status = :status,
                 confirmado_por = CASE
                     WHEN :status_confirmacao = 'confirmado'
                     THEN :usuario
                     ELSE confirmado_por
                 END,
                 confirmado_em = CASE
                     WHEN :status_data = 'confirmado'
                     THEN CURRENT_TIMESTAMP
                     ELSE confirmado_em
                 END
             WHERE id = :id"
        );

        return $stmt->execute([
            'status' => $status,
            'status_confirmacao' => $status,
            'usuario' => $usuarioId,
            'status_data' => $status,
            'id' => $pagamentoId
        ]);
    }
}