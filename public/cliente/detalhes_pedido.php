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

// Recebe o ID do pedido pela URL.
$pedidoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$pedidoId || $pedidoId <= 0) {
    http_response_code(400);
    exit('Pedido inválido.');
}

$pedidoModel = new Pedido();

// Busca o pedido.
$pedido = $pedidoModel->buscarPorId($pedidoId);

// Impede que um cliente visualize o pedido de outra pessoa.
if (!$pedido || (int) $pedido['usuario_id'] !== (int) $usuario['id']) {
    http_response_code(404);
    exit('Pedido não encontrado.');
}

// Busca os produtos do pedido.
$itens = $pedidoModel->listarItens($pedidoId);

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

$statusAtual = $pedido['status'];

$textoStatus = $status[$statusAtual] ?? $statusAtual;

$classeStatus = $statusClasses[$statusAtual] ?? 'status-padrao';

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detalhes do pedido - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="/assets/css/cliente/pedidos_cliente.css">
    <link rel="stylesheet" href="/assets/css/cliente/detalhes_pedido.css">

</head>

<body>

    <main class="pagina-detalhes">

        <header class="detalhes-cabecalho">

            <div class="icone-cabecalho">✓</div>

            <div>
                <h1>Detalhes do pedido</h1>
                <p>Confira as informações e os produtos do seu pedido.</p>
            </div>

        </header>

        <section class="detalhes-pedido-card">

            <div class="detalhes-pedido-topo">

                <h2>
                    Pedido #<?= (int) $pedido['id'] ?>
                </h2>

                <span class="pedido-status <?= Security::escapar($classeStatus) ?>">
                    <?= Security::escapar($textoStatus) ?>
                </span>

            </div>

            <div class="detalhes-informacoes">

                <p>
                    <span>Código de retirada:</span>

                    <strong class="codigo-retirada">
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

            </div>

        </section>

        <section class="produtos-pedido">

            <h2>Produtos do pedido</h2>

            <?php if (empty($itens)): ?>

            <div class="nenhum-produto">
                <p>Nenhum produto encontrado neste pedido.</p>
            </div>

            <?php else: ?>

            <div class="lista-produtos-pedido">

                <?php foreach ($itens as $item): ?>

                <article class="produto-pedido-card">

                    <div class="produto-pedido-nome">
                        <h3>
                            <?= Security::escapar($item['nome_produto']) ?>
                        </h3>

                        <span>
                            Quantidade: <?= (int) $item['quantidade'] ?>
                        </span>
                    </div>

                    <div class="produto-pedido-valores">

                        <p>
                            <span>Preço unitário:</span>

                            R$ <?= number_format(
                                        (float) $item['preco_unitario'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                        </p>

                        <p>
                            <span>Subtotal:</span>

                            <strong>
                                R$ <?= number_format(
                                            (float) $item['subtotal'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?>
                            </strong>
                        </p>

                    </div>

                </article>

                <?php endforeach; ?>

            </div>

            <?php endif; ?>

        </section>

        <section class="total-pedido">

            <span>Total do pedido</span>

            <strong>
                R$ <?= number_format(
                    (float) $pedido['total'],
                    2,
                    ',',
                    '.'
                ) ?>
            </strong>

        </section>

        <div class="detalhes-acoes">

            <a href="pedidos.php" class="botao-voltar-pedidos">
                Voltar aos meus pedidos
            </a>

        </div>

    </main>

</body>

</html>