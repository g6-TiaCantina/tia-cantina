<?php

class Auth
{
    public static function usuario(): ?array
    {
        if (empty($_SESSION['usuario_id'])) {
            return null;
        }

        $pdo = Database::conectar();

        $stmt = $pdo->prepare(
            "SELECT id, nome, email, perfil, ativo
             FROM usuarios
             WHERE id = ? AND ativo = 1
             LIMIT 1"
        );

        $stmt->execute([
            $_SESSION['usuario_id']
        ]);

        $usuario = $stmt->fetch();

        return $usuario ?: null;
    }

    public static function conectado(): bool
    {
        return self::usuario() !== null;
    }

    public static function exigirLogin(): void
    {
        if (!self::conectado()) {
            header('Location: /login.php');
            exit;
        }
    }

    public static function login(int $usuarioId): void
    {
        session_regenerate_id(true);

        $_SESSION['usuario_id'] = $usuarioId;
    }
}