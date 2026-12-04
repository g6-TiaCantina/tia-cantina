<?php

class Avaliacao
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    /**
     * Verifica se o cliente já avaliou o pedido.
     */
    public function buscarPorPedidoEUsuario(
        int $pedidoId,
        int $usuarioId
    ): ?array {

        $stmt = $this->db->prepare(
            "SELECT *
             FROM avaliacoes
             WHERE pedido_id = :pedido
               AND usuario_id = :usuario
             LIMIT 1"
        );

        $stmt->execute([
            'pedido' => $pedidoId,
            'usuario' => $usuarioId
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Cadastra uma avaliação.
     */
    public function cadastrar(array $dados): int
    {
        $nota = (int) $dados['nota'];

        $usuarioId = (int) $dados['usuario_id'];
        $pedidoId = (int) $dados['pedido_id'];

        if ($nota < 1 || $nota > 5) {
            throw new InvalidArgumentException('Nota inválida.');
        }

        if ($usuarioId <= 0 || $pedidoId <= 0) {
            throw new InvalidArgumentException('Dados da avaliação inválidos.');
        }

        if ($this->buscarPorPedidoEUsuario($pedidoId, $usuarioId)) {
            throw new RuntimeException('Este pedido já foi avaliado.');
        }

        $comentario = trim($dados['comentario'] ?? '');

        if (mb_strlen($comentario) > 500) {
            throw new InvalidArgumentException('O comentário deve ter até 500 caracteres.');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO avaliacoes
             (
                usuario_id,
                produto_id,
                pedido_id,
                nota,
                comentario,
                status,
                criado_em
             )
             VALUES
             (
                :usuario,
                NULL,
                :pedido,
                :nota,
                :comentario,
                'pendente',
                CURRENT_TIMESTAMP
             )"
        );

        $stmt->execute([
            'usuario' => $usuarioId,
            'pedido' => $pedidoId,
            'nota' => $nota,
            'comentario' => $comentario !== '' ? $comentario : null
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function listarAprovadas(): array
    {
        $sql = "SELECT
                    a.*,
                    u.nome AS cliente,
                    p.nome AS produto
                FROM avaliacoes a
                INNER JOIN usuarios u ON u.id = a.usuario_id
                LEFT JOIN produtos p ON p.id = a.produto_id
                WHERE a.status = 'aprovada'
                ORDER BY a.criado_em DESC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarPendentes(): array
    {
        $sql = "SELECT
                    a.*,
                    u.nome AS cliente,
                    p.nome AS produto
                FROM avaliacoes a
                INNER JOIN usuarios u ON u.id = a.usuario_id
                LEFT JOIN produtos p ON p.id = a.produto_id
                WHERE a.status = 'pendente'
                ORDER BY a.criado_em ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function moderar(int $id, string $status): bool
    {
        if (!in_array($status, ['aprovada', 'rejeitada'], true)) {
            throw new InvalidArgumentException('Status inválido.');
        }

        $stmt = $this->db->prepare(
            "UPDATE avaliacoes
             SET status = :status
             WHERE id = :id"
        );

        return $stmt->execute([
            'status' => $status,
            'id' => $id
        ]);
    }

    public function listarRejeitadas(): array
    {
        $sql = "SELECT
                a.*,
                u.nome AS cliente,
                p.nome AS produto
            FROM avaliacoes a
            INNER JOIN usuarios u ON u.id = a.usuario_id
            LEFT JOIN produtos p ON p.id = a.produto_id
            WHERE a.status = 'rejeitada'
            ORDER BY a.criado_em DESC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}