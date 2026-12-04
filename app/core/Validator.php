<?php

class Validator
{
    public static function email(string $email): bool
    {
        return filter_var(
            trim($email),
            FILTER_VALIDATE_EMAIL
        ) !== false;
    }

    public static function senha(string $senha): bool
    {
        return strlen($senha) >= 8;
    }

    public static function texto(
        string $texto,
        int $maximo = 120
    ): bool {

        $texto = trim($texto);

        return $texto !== ''
            && mb_strlen($texto) <= $maximo;
    }

    public static function preco(string $preco): ?string
    {
        $preco = str_replace(',', '.', trim($preco));

        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $preco)) {
            return null;
        }

        return number_format((float) $preco, 2, '.', '');
    }
}