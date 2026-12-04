<?php

class Security
{
    public static function escapar(?string $texto): string
    {
        return htmlspecialchars(
            $texto ?? '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    public static function gerarToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {

            $_SESSION['csrf_token'] = bin2hex(
                random_bytes(32)
            );
        }

        return $_SESSION['csrf_token'];
    }

    public static function validarToken(): bool
    {
        $token = $_POST['csrf_token'] ?? '';

        return is_string($token)
            && isset($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function exigirPost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Método não permitido.');
        }
    }

    public static function cabecalhos(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        header(
            "Content-Security-Policy: default-src 'self'; " .
            "img-src 'self' data:; " .
            "style-src 'self'; " .
            "script-src 'self'; " .
            "object-src 'none'; " .
            "base-uri 'self'; " .
            "frame-ancestors 'none'"
        );
    }
}