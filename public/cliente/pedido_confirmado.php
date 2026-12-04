<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

// Recupera os dados do pedido criado.
$pedido = $_SESSION['pedido_confirmado'] ?? null;

if (!is_array($pedido)) {
    header('Location: pedidos.php');
    exit;
}

// Remove os dados da sessão para evitar reutilização.
unset($_SESSION['pedido_confirmado']);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Compra realizada | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="/assets/css/cliente/pedidos_cliente.css">
    <link rel="stylesheet" href="/assets/css/cliente/pedido_confirmado.css">

</head>

<body>

    <main class="confirmacao-container">

        <div class="confirmacao-icone">
            ✓
        </div>

        <h1>Compra realizada com sucesso!</h1>

        <p class="confirmacao-descricao">
            Seu pedido foi registrado na Tia Cantina.
            Obrigado pela preferência!
        </p>

        <section class="confirmacao-informacoes">

            <h2>Informações do pedido</h2>

            <p>
                <span>Número do pedido:</span>

                <strong>
                    #<?= (int) $pedido['id'] ?>
                </strong>
            </p>

            <p>
                <span>Valor total:</span>

                <strong>
                    R$ <?= number_format(
                        (float) $pedido['total'],
                        2,
                        ',',
                        '.'
                    ) ?>
                </strong>
            </p>

        </section>

        <div class="codigo-retirada">

            <span>Seu código de retirada</span>

            <strong>
                <?= Security::escapar(
                    (string) $pedido['codigo_retirada']
                ) ?>
            </strong>

        </div>

        <div class="confirmacao-aviso">

            O pagamento está pendente de confirmação.

        </div>

        <div class="confirmacao-acoes">

            <a href="pedidos.php" class="confirmacao-botao">
                Acompanhar meus pedidos
            </a>

            <a href="index.php" class="confirmacao-botao confirmacao-botao-secundario">
                Voltar ao início
            </a>

        </div>

    </main>

</body>

</html>