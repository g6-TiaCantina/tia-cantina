<?php

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pdo = Database::conectar();

/* =====================================
   FILTRO POR PERÍODO
===================================== */

$dataInicial = $_GET['data_inicial'] ?? date('Y-m-01');
$dataFinal = $_GET['data_final'] ?? date('Y-m-d');

$dataValida = function ($data): bool {
    $formatada = DateTime::createFromFormat('Y-m-d', $data);

    return $formatada && $formatada->format('Y-m-d') === $data;
};

if (
    !$dataValida($dataInicial) ||
    !$dataValida($dataFinal) ||
    $dataInicial > $dataFinal
) {
    $dataInicial = date('Y-m-01');
    $dataFinal = date('Y-m-d');
}

$parametros = [
    'data_inicial' => $dataInicial,
    'data_final' => $dataFinal
];

/* =====================================
   RESUMO DE VENDAS
===================================== */

$sqlResumo = "SELECT
                COALESCE(SUM(total), 0) AS total_vendido,
                COUNT(*) AS total_pedidos
              FROM pedidos
              WHERE status = 'entregue'
              AND criado_em >= :data_inicial
              AND criado_em < DATE_ADD(:data_final, INTERVAL 1 DAY)";

$stmtResumo = $pdo->prepare($sqlResumo);
$stmtResumo->execute($parametros);

$resumo = $stmtResumo->fetch(PDO::FETCH_ASSOC);

$totalVendido = (float) $resumo['total_vendido'];
$totalPedidos = (int) $resumo['total_pedidos'];

$ticketMedio = $totalPedidos > 0
    ? $totalVendido / $totalPedidos
    : 0;

/* =====================================
   UNIDADES VENDIDAS
===================================== */

$sqlUnidades = "SELECT COALESCE(SUM(i.quantidade), 0)
                FROM itens_pedido i
                INNER JOIN pedidos p ON p.id = i.pedido_id
                WHERE p.status = 'entregue'
                AND p.criado_em >= :data_inicial
                AND p.criado_em < DATE_ADD(:data_final, INTERVAL 1 DAY)";

$stmtUnidades = $pdo->prepare($sqlUnidades);
$stmtUnidades->execute($parametros);

$totalUnidades = (int) $stmtUnidades->fetchColumn();

/* =====================================
   PRODUTOS MAIS VENDIDOS
===================================== */

$sqlProdutosVendidos = "SELECT
                            i.nome_produto,
                            SUM(i.quantidade) AS quantidade_vendida,
                            SUM(i.subtotal) AS total_vendido
                        FROM itens_pedido i
                        INNER JOIN pedidos p ON p.id = i.pedido_id
                        WHERE p.status = 'entregue'
                        AND p.criado_em >= :data_inicial
                        AND p.criado_em < DATE_ADD(:data_final, INTERVAL 1 DAY)
                        GROUP BY i.nome_produto
                        ORDER BY quantidade_vendida DESC
                        LIMIT 5";

$stmtProdutosVendidos = $pdo->prepare($sqlProdutosVendidos);
$stmtProdutosVendidos->execute($parametros);

$produtosMaisVendidos = $stmtProdutosVendidos->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   VENDAS POR DIA
===================================== */

$sqlVendasDia = "SELECT
                    DATE(criado_em) AS dia,
                    SUM(total) AS total_vendido
                  FROM pedidos
                  WHERE status = 'entregue'
                  AND criado_em >= :data_inicial
                  AND criado_em < DATE_ADD(:data_final, INTERVAL 1 DAY)
                  GROUP BY DATE(criado_em)
                  ORDER BY dia ASC";

$stmtVendasDia = $pdo->prepare($sqlVendasDia);
$stmtVendasDia->execute($parametros);

$vendasPorDia = $stmtVendasDia->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   PEDIDOS POR STATUS
===================================== */

$sqlPedidosStatus = "SELECT
                        status,
                        COUNT(*) AS quantidade
                     FROM pedidos
                     WHERE criado_em >= :data_inicial
                     AND criado_em < DATE_ADD(:data_final, INTERVAL 1 DAY)
                     GROUP BY status
                     ORDER BY status ASC";

$stmtPedidosStatus = $pdo->prepare($sqlPedidosStatus);
$stmtPedidosStatus->execute($parametros);

$pedidosPorStatus = $stmtPedidosStatus->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   NOMES AMIGÁVEIS
===================================== */

$nomesStatus = [
    'recebido' => 'Recebido',
    'em_preparacao' => 'Em preparação',
    'pronto_retirada' => 'Pronto para retirada',
    'entregue' => 'Entregue',
    'cancelado' => 'Cancelado'
];

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Relatórios | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/relatorios.css">

</head>

<body>

    <main class="admin-container">

        <header class="admin-header">

            <div>

                <h1>Gerenciamento de relatórios</h1>

                <p>
                    Consulte os resultados, as vendas e o desempenho da cantina.
                </p>

            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>

        <!-- CONTEÚDO PRINCIPAL -->

        <div class="container">

            <!-- FILTRO POR PERÍODO -->

            <section class="painel">

                <h2>Período de consulta</h2>

                <form method="GET" class="relatorios-filtro">

                    <div class="relatorios-campo">

                        <label for="data_inicial">Data inicial</label>

                        <input type="date" id="data_inicial" name="data_inicial"
                            value="<?= htmlspecialchars($dataInicial, ENT_QUOTES, 'UTF-8') ?>" required>

                    </div>

                    <div class="relatorios-campo">

                        <label for="data_final">Data final</label>

                        <input type="date" id="data_final" name="data_final"
                            value="<?= htmlspecialchars($dataFinal, ENT_QUOTES, 'UTF-8') ?>" required>

                    </div>

                    <button type="submit" class="relatorios-botao-consultar">
                        Consultar
                    </button>

                </form>

            </section>

            <!-- RESUMO DE VENDAS -->

            <section class="painel">

                <h2>Resumo de vendas</h2>

                <div class="relatorios-resumo">

                    <div class="relatorios-card">

                        <h3>Total vendido</h3>

                        <p>
                            R$ <?= number_format($totalVendido, 2, ',', '.') ?>
                        </p>

                    </div>

                    <div class="relatorios-card">

                        <h3>Pedidos concluídos</h3>

                        <p><?= $totalPedidos ?></p>

                    </div>

                    <div class="relatorios-card">

                        <h3>Ticket médio</h3>

                        <p>
                            R$ <?= number_format($ticketMedio, 2, ',', '.') ?>
                        </p>

                    </div>

                    <div class="relatorios-card">

                        <h3>Unidades vendidas</h3>

                        <p><?= $totalUnidades ?></p>

                    </div>

                </div>

            </section>

            <!-- PRODUTOS MAIS VENDIDOS -->

            <section class="painel">

                <h2>Produtos mais vendidos</h2>

                <p>
                    Os cinco produtos com maior quantidade vendida no período.
                </p>

                <div class="relatorios-produtos">

                    <?php if (empty($produtosMaisVendidos)): ?>

                    <p class="grafico-vazio">
                        Não há produtos vendidos neste período.
                    </p>

                    <?php else: ?>

                    <?php foreach ($produtosMaisVendidos as $produto): ?>

                    <div class="relatorios-produto-card">

                        <h3>
                            <?= htmlspecialchars(
                                    $produto['nome_produto'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                        </h3>

                        <p class="relatorios-produto-quantidade">
                            <?= (int) $produto['quantidade_vendida'] ?>
                            unidades vendidas
                        </p>

                        <span class="relatorios-produto-valor">
                            R$ <?= number_format(
                                    (float) $produto['total_vendido'],
                                    2,
                                    ',',
                                    '.'
                                ) ?>
                        </span>

                    </div>

                    <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </section>

            <!-- GRÁFICO DE VENDAS POR DIA -->

            <section class="painel">

                <h2>Vendas por dia</h2>

                <p>
                    Acompanhe o total vendido em cada dia do período selecionado.
                </p>

                <div class="relatorios-grafico">

                    <div id="grafico-vendas" class="grafico-vendas"></div>

                </div>

                <script type="application/json" id="dados-vendas">
                <?= json_encode(
                    $vendasPorDia,
                    JSON_HEX_TAG |
                    JSON_HEX_AMP |
                    JSON_HEX_APOS |
                    JSON_HEX_QUOT
                ) ?>
                </script>

            </section>

            <!-- PEDIDOS POR STATUS -->

            <section class="painel">

                <h2>Pedidos por status</h2>

                <div class="relatorios-status">

                    <?php foreach ($pedidosPorStatus as $pedidoStatus): ?>

                    <div class="relatorios-status-card">

                        <h3>
                            <?= htmlspecialchars(
                                $nomesStatus[$pedidoStatus['status']] ?? $pedidoStatus['status'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </h3>

                        <p><?= (int) $pedidoStatus['quantidade'] ?></p>

                        <span>pedidos</span>

                    </div>

                    <?php endforeach; ?>

                </div>

            </section>

        </div>

        <script src="../assets/js/administrador/relatorios.js"></script>

</body>

</html>