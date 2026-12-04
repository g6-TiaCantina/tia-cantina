<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Pedido.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pedidoModel = new Pedido();

$pedidos = $pedidoModel->listarPorCliente(
    (int) $usuario['id']
);

$status = [
    'recebido' => 'Pedido recebido',
    'em_preparacao' => 'Em preparação',
    'pronto_retirada' => 'Pronto para retirada',
    'entregue' => 'Entregue',
    'cancelado' => 'Cancelado'
];

$statusClasses = [
    'recebido' => 'status-recebido',
    'em_preparacao' => 'status-preparacao',
    'pronto_retirada' => 'status-pronto',
    'entregue' => 'status-entregue',
    'cancelado' => 'status-cancelado'
];

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Meus pedidos - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="/assets/css/cliente/pedidos_cliente.css">

</head>

<body>

    <main class="pagina-pedidos">

        <header class="pedidos-cabecalho">

            <div class="icone-cabecalho">✓</div>

            <div>
                <h1>Meus pedidos</h1>

                <p>
                    Acompanhe seus pedidos realizados na Tia Cantina.
                </p>
            </div>

        </header>

        <?php if (empty($pedidos)): ?>

        <section class="estado-vazio">

            <h2>Nenhum pedido encontrado</h2>

            <p>
                Você ainda não realizou nenhum pedido.
            </p>

            <a href="cardapio.php" class="botao-pedidos">
                Ver cardápio
            </a>

        </section>

        <?php else: ?>

        <section class="lista-pedidos">

            <?php foreach ($pedidos as $pedido): ?>

            <?php
                    $statusAtual = $pedido['status'];

                    $textoStatus = $status[$statusAtual] ?? $statusAtual;

                    $classeStatus = $statusClasses[$statusAtual] ?? 'status-padrao';
                    ?>

            <article class="pedido-card">

                <div class="pedido-topo">

                    <h2>
                        Pedido #<?= (int) $pedido['id'] ?>
                    </h2>

                    <span class="pedido-status <?= Security::escapar($classeStatus) ?>">
                        <?= Security::escapar($textoStatus) ?>
                    </span>

                </div>

                <div class="pedido-informacoes">

                    <p>
                        <span>Código de retirada:</span>

                        <strong>
                            <?= Security::escapar($pedido['codigo_retirada']) ?>
                        </strong>
                    </p>

                    <p>
                        <span>Data:</span>

                        <?= date(
                                    'd/m/Y H:i',
                                    strtotime($pedido['criado_em'])
                                ) ?>
                    </p>

                    <p>
                        <span>Total:</span>

                        <strong class="pedido-total">
                            R$ <?= number_format(
                                        (float) $pedido['total'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                        </strong>
                    </p>

                </div>

                <div class="pedido-acoes">

                    <a href="detalhes_pedido.php?id=<?= (int) $pedido['id'] ?>" class="botao-detalhes">
                        Ver detalhes do pedido
                    </a>

                    <?php if ($statusAtual === 'entregue'): ?>

                    <a href="avaliacoes.php?pedido_id=<?= (int) $pedido['id'] ?>" class="botao-avaliar">
                        Avaliar pedido
                    </a>

                    <?php endif; ?>

                </div>

            </article>

            <?php endforeach; ?>

        </section>

        <?php endif; ?>

        <div class="voltar-inicio">

            <a href="index.php">
                Voltar ao início
            </a>

        </div>

    </main>

</body>

</html>