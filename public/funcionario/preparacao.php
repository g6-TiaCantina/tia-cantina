<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'funcionario') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pdo = Database::conectar();

/* =====================================
   CONSULTA DOS PEDIDOS
===================================== */

$sql = "
    SELECT
        p.id,
        p.codigo_retirada,
        p.status,
        p.criado_em,
        u.nome AS cliente_nome,

        (
            SELECT GROUP_CONCAT(
                CONCAT(
                    ip.nome_produto,
                    ' (',
                    ip.quantidade,
                    'x)'
                )
                SEPARATOR ', '
            )
            FROM itens_pedido ip
            WHERE ip.pedido_id = p.id
        ) AS produtos

    FROM pedidos p

    INNER JOIN usuarios u
        ON u.id = p.usuario_id

    WHERE p.status IN (
        'recebido',
        'em_preparacao',
        'pronto_retirada'
    )

    ORDER BY
        CASE p.status
            WHEN 'recebido' THEN 1
            WHEN 'em_preparacao' THEN 2
            WHEN 'pronto_retirada' THEN 3
        END,
        p.criado_em ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute();

$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   FUNÇÕES AUXILIARES
===================================== */

function escapar($valor)
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

function nomeStatusPreparacao($status)
{
    $nomes = [
        'recebido' => 'Recebido',
        'em_preparacao' => 'Em preparação',
        'pronto_retirada' => 'Pronto para retirada'
    ];

    return $nomes[$status] ?? $status;
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Preparação - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/funcionario/preparacao.css">

</head>

<body>

    <!-- =====================================
         CABEÇALHO
    ===================================== -->

    <header class="cabecalho-preparacao">

        <div class="cabecalho-preparacao-texto">

            <h1>Preparação</h1>

            <p>
                Acompanhe os pedidos e organize
                o fluxo de preparo da cantina.
            </p>

        </div>

        <a href="index.php" class="botao-voltar-padrao">
            Voltar ao painel
        </a>

    </header>

    <!-- =====================================
         CONTEÚDO PRINCIPAL
    ===================================== -->

    <main class="conteudo-preparacao">

        <h2 class="titulo-pedidos-preparacao">
            Pedidos para preparação
        </h2>

        <?php if (empty($pedidos)): ?>

        <div class="mensagem-vazia-preparacao">

            <p>
                Nenhum pedido para preparação no momento.
            </p>

        </div>

        <?php else: ?>

        <div class="lista-preparacao">

            <?php foreach ($pedidos as $pedido): ?>

            <article class="pedido-card pedido-<?= escapar(str_replace('_', '-', $pedido['status'])) ?>">

                <h3>
                    Pedido #<?= escapar($pedido['id']) ?>
                </h3>

                <div class="informacoes-pedido-preparacao">

                    <p>
                        <strong>Cliente:</strong>
                        <?= escapar($pedido['cliente_nome']) ?>
                    </p>

                    <p>
                        <strong>Código de retirada:</strong>
                        <?= escapar($pedido['codigo_retirada']) ?>
                    </p>

                    <div class="status-preparacao">

                        <strong>Status:</strong>

                        <span>
                            <?= escapar(nomeStatusPreparacao($pedido['status'])) ?>
                        </span>

                    </div>

                    <p class="produtos-pedido-preparacao">

                        <strong>Produtos:</strong>

                        <?= escapar($pedido['produtos'] ?? 'Nenhum produto') ?>

                    </p>

                    <p>
                        <strong>Data do pedido:</strong>
                        <?= escapar($pedido['criado_em']) ?>
                    </p>

                </div>

            </article>

            <?php endforeach; ?>

        </div>

        <?php endif; ?>

    </main>

    <script src="../assets/js/funcionario/atualizar_preparacao.js"></script>

</body>

</html>