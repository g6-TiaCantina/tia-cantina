<?php

class HistoricoPedido
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    public function listarPorPedido(int $pedidoId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                h.*,
                u.nome AS responsavel
             FROM historico_pedidos h
             INNER JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.pedido_id = :pedido
             ORDER BY h.criado_em ASC"
        );

        $stmt->execute(['pedido' => $pedidoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}