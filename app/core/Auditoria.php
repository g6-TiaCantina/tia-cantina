<?php

class Auditoria
{
    public static function registrar(
        ?int $usuarioId,
        string $acao,
        string $entidade,
        ?int $entidadeId = null,
        ?string $detalhes = null
    ): void {

        $pdo = Database::conectar();

        $stmt = $pdo->prepare(
            "INSERT INTO auditoria
            (usuario_id, acao, entidade, entidade_id, detalhes, ip)
            VALUES (?, ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $usuarioId,
            $acao,
            $entidade,
            $entidadeId,
            $detalhes,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    }
}