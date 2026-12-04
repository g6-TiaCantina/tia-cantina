<?php

class Database
{
    private static ?PDO $conexao = null;

    public static function conectar(): PDO
    {
        if (self::$conexao === null) {

            $config = require __DIR__ . '/../config/config.php';

            $dsn = "mysql:host={$config['host']};dbname={$config['banco']};charset=utf8mb4";

            self::$conexao = new PDO(
                $dsn,
                $config['usuario'],
                $config['senha'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        }

        return self::$conexao;
    }
}