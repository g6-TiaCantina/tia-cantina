<?php

$config = require __DIR__ . '/../config/config.php';

date_default_timezone_set($config['timezone']);

if ($config['ambiente'] === 'desenvolvimento') {

    ini_set('display_errors', '1');
    error_reporting(E_ALL);

} else {

    ini_set('display_errors', '0');
    error_reporting(E_ALL);
}

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Authorization.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/Auditoria.php';

Session::iniciar();

Security::cabecalhos();

spl_autoload_register(function ($classe) {

    $pastas = [
        __DIR__ . '/../models/',
        __DIR__ . '/../services/'
    ];

    foreach ($pastas as $pasta) {

        $arquivo = $pasta . $classe . '.php';

        if (file_exists($arquivo)) {
            require_once $arquivo;
            return;
        }
    }
});