<?php

class PagamentoService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    // Consulta o pagamento de um pedido.
    public function buscarPorPedido(int $pedidoId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM pagamentos
             WHERE pedido_id = :pedido
             ORDER BY id DESC
             LIMIT 1"
        );

        $stmt->execute(['pedido' => $pedidoId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Lista os pagamentos.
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

    // Confirma um pagamento.
    public function confirmar(
        int $pagamentoId,
        int $funcionarioId
    ): bool {

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "SELECT pg.*, p.status AS status_pedido
                 FROM pagamentos pg
                 INNER JOIN pedidos p ON p.id = pg.pedido_id
                 WHERE pg.id = :id
                 FOR UPDATE"
            );

            $stmt->execute(['id' => $pagamentoId]);

            $pagamento = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pagamento) {
                throw new RuntimeException(
                    'Pagamento não encontrado.'
                );
            }

            if ($pagamento['status'] !== 'pendente') {
                throw new RuntimeException(
                    'Esse pagamento não está pendente.'
                );
            }

            if ($pagamento['status_pedido'] === 'cancelado') {
                throw new RuntimeException(
                    'Não é possível confirmar um pedido cancelado.'
                );
            }

            $stmt = $this->db->prepare(
                "UPDATE pagamentos
                 SET status = 'confirmado',
                     confirmado_por = :usuario,
                     confirmado_em = CURRENT_TIMESTAMP
                 WHERE id = :id"
            );

            $stmt->execute([
                'usuario' => $funcionarioId,
                'id' => $pagamentoId
            ]);

            // Se o pedido aguardava pagamento, passa a recebido.
            if ($pagamento['status_pedido'] === 'aguardando_pagamento') {

                $stmt = $this->db->prepare(
                    "UPDATE pedidos
                     SET status = 'recebido'
                     WHERE id = :pedido"
                );

                $stmt->execute([
                    'pedido' => $pagamento['pedido_id']
                ]);

                $stmt = $this->db->prepare(
                    "INSERT INTO historico_pedidos
                     (
                        pedido_id,
                        status_anterior,
                        status_novo,
                        usuario_id,
                        observacao
                     )
                     VALUES
                     (
                        :pedido,
                        'aguardando_pagamento',
                        'recebido',
                        :usuario,
                        'Pagamento confirmado.'
                     )"
                );

                $stmt->execute([
                    'pedido' => $pagamento['pedido_id'],
                    'usuario' => $funcionarioId
                ]);
            }

            $this->db->commit();

            return true;

        } catch (Throwable $erro) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }

    // Registra uma recusa de pagamento.
    public function recusar(int $pagamentoId): bool
    {
        return $this->alterarStatus(
            $pagamentoId,
            'recusado'
        );
    }

    // Cancela um pagamento que ainda está pendente.
    public function cancelar(int $pagamentoId): bool
    {
        return $this->alterarStatus(
            $pagamentoId,
            'cancelado'
        );
    }

    // Atualização controlada de status.
    private function alterarStatus(
        int $pagamentoId,
        string $status
    ): bool {

        $stmt = $this->db->prepare(
            "UPDATE pagamentos
             SET status = :status
             WHERE id = :id
               AND status = 'pendente'"
        );

        $stmt->execute([
            'status' => $status,
            'id' => $pagamentoId
        ]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException(
                'Pagamento não encontrado ou não está pendente.'
            );
        }

        return true;
    }
}