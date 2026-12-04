<?php

require_once __DIR__ . '/../app/core/Bootstrap.php';

$pdo = Database::conectar();

$nome = 'Administrador';
$email = 'admin@tiacantina.com';
$senha = 'cantina@01';

$stmt = $pdo->prepare(
    "SELECT id FROM usuarios WHERE email = :email LIMIT 1"
);

$stmt->execute(['email' => $email]);

if ($stmt->fetch()) {
    exit('Já existe uma conta com esse e-mail.');
}

$hash = password_hash($senha, PASSWORD_DEFAULT);

$stmt = $pdo->prepare(
    "INSERT INTO usuarios
    (nome, email, senha_hash, perfil, ativo)
    VALUES
    (:nome, :email, :senha_hash, 'administrador', 1)"
);

$stmt->execute([
    'nome' => $nome,
    'email' => $email,
    'senha_hash' => $hash
]);

echo 'Administrador criado com sucesso.';