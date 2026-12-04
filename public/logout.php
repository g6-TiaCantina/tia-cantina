<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Bootstrap.php';

// Encerra a sessão e invalida o cookie.
Session::destruir();

// Retorna para a página de login.
header('Location: /login.php');
exit;