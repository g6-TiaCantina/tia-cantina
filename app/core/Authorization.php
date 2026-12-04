<?php

class Authorization
{
    public static function exigirPerfil(array $perfis): void
    {
        Auth::exigirLogin();

        $usuario = Auth::usuario();

        if (
            !$usuario ||
            !in_array($usuario['perfil'], $perfis, true)
        ) {
            http_response_code(403);

            exit('Você não tem permissão para acessar esta página.');
        }
    }

    public static function exigirPermissao(string $permissao): void
    {
        Auth::exigirLogin();

        $usuario = Auth::usuario();

        if (!$usuario) {
            http_response_code(403);
            exit('Acesso não autorizado.');
        }

        if ($usuario['perfil'] === 'administrador') {
            return;
        }

        $pdo = Database::conectar();

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM usuario_permissoes up
             INNER JOIN permissoes p
                ON p.id = up.permissao_id
             WHERE up.usuario_id = ?
             AND p.chave = ?"
        );

        $stmt->execute([
            $usuario['id'],
            $permissao
        ]);

        if ((int) $stmt->fetchColumn() === 0) {

            http_response_code(403);

            exit('Permissão insuficiente.');
        }
    }
}