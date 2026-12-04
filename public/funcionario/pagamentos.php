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
   TOKEN CSRF
===================================== */

if (empty($_SESSION['token_pagamentos_funcionario'])) {
    $_SESSION['token_pagamentos_funcionario'] = bin2hex(random_bytes(32));
}

/* =====================================
   MENSAGENS
===================================== */

$mensagem = $_SESSION['flash_mensagem'] ?? '';
$tipoMensagem = $_SESSION['flash_tipo'] ?? '';

unset(
    $_SESSION['flash_mensagem'],
    $_SESSION['flash_tipo']
);

/* =====================================
   PROCESSAMENTO DO PAGAMENTO EM DINHEIRO
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token'] ?? '';
    $pedidoId = filter_input(INPUT_POST, 'pedido_id', FILTER_VALIDATE_INT);

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_pagamentos_funcionario'], $token)
    ) {

        $_SESSION['flash_mensagem'] = 'Solicitação inválida. Atualize a página e tente novamente.';
        $_SESSION['flash_tipo'] = 'erro';

        header('Location: pagamentos.php');
        exit;
    }

    if (!$pedidoId || $pedidoId <= 0) {

        $_SESSION['flash_mensagem'] = 'Pedido inválido.';
        $_SESSION['flash_tipo'] = 'erro';

        header('Location: pagamentos.php');
        exit;
    }

    try {

        $pdo->beginTransaction();

        /* BLOQUEIA O PEDIDO */

        $stmtPedido = $pdo->prepare("
            SELECT id, status
            FROM pedidos
            WHERE id = ?
            FOR UPDATE
        ");

        $stmtPedido->execute([$pedidoId]);

        $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

        /* BLOQUEIA O PAGAMENTO */

        $stmtPagamento = $pdo->prepare("
            SELECT id, metodo, status
            FROM pagamentos
            WHERE pedido_id = ?
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");

        $stmtPagamento->execute([$pedidoId]);

        $pagamento = $stmtPagamento->fetch(PDO::FETCH_ASSOC);

        /* VALIDACOES */

        if (!$pedido || !$pagamento) {
            throw new Exception('Pedido ou pagamento não encontrado.');
        }

        if ($pagamento['metodo'] !== 'dinheiro') {
            throw new Exception('Somente pagamentos em dinheiro podem ser confirmados nesta página.');
        }

        if ($pagamento['status'] !== 'pendente') {
            throw new Exception('Este pagamento já foi processado.');
        }

        if ($pedido['status'] !== 'pronto_retirada') {
            throw new Exception('O pedido precisa estar pronto para retirada para confirmar o pagamento em dinheiro.');
        }

        /* CONFIRMA O PAGAMENTO */

        $stmtAtualizarPagamento = $pdo->prepare("
            UPDATE pagamentos
            SET status = 'confirmado'
            WHERE id = ?
              AND status = 'pendente'
        ");

        $stmtAtualizarPagamento->execute([
            $pagamento['id']
        ]);

        if ($stmtAtualizarPagamento->rowCount() !== 1) {
            throw new Exception('Não foi possível confirmar o pagamento.');
        }

        /* FINALIZA A TRANSAÇÃO */

        $pdo->commit();

        $_SESSION['flash_mensagem'] = 'Pagamento em dinheiro confirmado com sucesso!';
        $_SESSION['flash_tipo'] = 'sucesso';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['flash_mensagem'] = $e->getMessage();
        $_SESSION['flash_tipo'] = 'erro';

    }

    header('Location: pagamentos.php');
    exit;
}

/* =====================================
   PESQUISA E FILTRO
===================================== */

$pesquisa = trim($_GET['pesquisa'] ?? '');

$filtroStatus = $_GET['status'] ?? 'todos';

$statusPermitidos = [
    'todos',
    'pendente',
    'confirmado',
    'cancelado'
];

if (!in_array($filtroStatus, $statusPermitidos, true)) {
    $filtroStatus = 'todos';
}

/* =====================================
   CONSULTA DOS PAGAMENTOS
===================================== */

$sql = "
    SELECT
        p.id,
        p.codigo_retirada,
        p.status AS status_pedido,
        p.total,
        p.criado_em,
        u.nome AS cliente_nome,
        pg.metodo,
        pg.status AS status_pagamento

    FROM pedidos p

    INNER JOIN usuarios u
        ON u.id = p.usuario_id

    INNER JOIN pagamentos pg
        ON pg.pedido_id = p.id
";

$condicoes = [];
$parametros = [];

/* PESQUISA */

if ($pesquisa !== '') {

    $condicoes[] = "
        (
            p.id LIKE ?
            OR u.nome LIKE ?
            OR p.codigo_retirada LIKE ?
        )
    ";

    $termo = '%' . $pesquisa . '%';

    $parametros[] = $termo;
    $parametros[] = $termo;
    $parametros[] = $termo;
}

/* FILTRO DE STATUS */

if ($filtroStatus !== 'todos') {

    $condicoes[] = "pg.status = ?";

    $parametros[] = $filtroStatus;
}

/* APLICA AS CONDIÇÕES */

if (!empty($condicoes)) {

    $sql .= " WHERE " . implode(" AND ", $condicoes);

}

/* =====================================
   ORDENACAO
===================================== */

$sql .= "
    ORDER BY
        CASE pg.status
            WHEN 'pendente' THEN 1
            WHEN 'confirmado' THEN 2
            WHEN 'cancelado' THEN 3
            ELSE 4
        END,
        p.criado_em DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$pagamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   FUNÇÕES AUXILIARES
===================================== */

function escaparPagamento($valor)
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

function nomeMetodoPagamento($metodo)
{
    $nomes = [
        'pix' => 'Pix',
        'cartao' => 'Cartão',
        'dinheiro' => 'Dinheiro'
    ];

    return $nomes[$metodo] ?? $metodo;
}

function nomeStatusPagamento($status)
{
    $nomes = [
        'pendente' => 'Pendente',
        'confirmado' => 'Confirmado',
        'cancelado' => 'Cancelado',
    ];

    return $nomes[$status] ?? $status;
}

function nomeStatusPedidoPagamento($status)
{
    $nomes = [
        'recebido' => 'Recebido',
        'em_preparacao' => 'Em preparação',
        'pronto_retirada' => 'Pronto para retirada',
        'entregue' => 'Entregue',
    ];

    return $nomes[$status] ?? $status;
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pagamentos - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/funcionario/pagamentos.css">

</head>

<body>

    <!-- CABEÇALHO -->

    <header class="cabecalho-pagamentos">

        <div class="cabecalho-pagamentos-texto">

            <h1>Pagamentos</h1>

            <p>
                Consulte e acompanhe os pagamentos dos pedidos.
            </p>

        </div>

        <a href="index.php" class="botao-voltar-padrao">
            Voltar ao painel
        </a>

    </header>

    <!-- CONTEÚDO PRINCIPAL -->

    <main class="conteudo-pagamentos">

        <h2 class="titulo-listagem-pagamentos">
            Lista de pagamentos
        </h2>

        <!-- MENSAGENS -->

        <?php if (!empty($mensagem)): ?>

        <div class="mensagem-pagamento <?= escaparPagamento($tipoMensagem) ?>">

            <?= escaparPagamento($mensagem) ?>

        </div>

        <?php endif; ?>

        <!-- PESQUISA -->

        <form method="GET" class="form-pesquisa-pagamentos">

            <input type="text" name="pesquisa" value="<?= escaparPagamento($pesquisa) ?>"
                placeholder="Buscar pedido, cliente ou código de retirada..." class="campo-pesquisa-pagamentos">

            <select name="status" class="filtro-status-pagamentos">

                <option value="todos" <?= $filtroStatus === 'todos' ? 'selected' : '' ?>>
                    Todos os pagamentos
                </option>

                <option value="pendente" <?= $filtroStatus === 'pendente' ? 'selected' : '' ?>>
                    Pendentes
                </option>

                <option value="confirmado" <?= $filtroStatus === 'confirmado' ? 'selected' : '' ?>>
                    Confirmados
                </option>

            </select>

            <button type="submit" class="botao-pesquisar-pagamentos">
                Pesquisar
            </button>

            <?php if ($pesquisa !== '' || $filtroStatus !== 'todos'): ?>

            <a href="pagamentos.php" class="botao-limpar-pesquisa">
                Limpar
            </a>

            <?php endif; ?>

        </form>

        <!-- RESULTADOS -->

        <?php if (empty($pagamentos)): ?>

        <div class="mensagem-vazia-pagamentos">

            <p>
                <?php if ($pesquisa !== ''): ?>

                Nenhum pagamento encontrado para essa pesquisa.

                <?php else: ?>

                Nenhum pagamento encontrado.

                <?php endif; ?>
            </p>

        </div>

        <?php else: ?>

        <div class="lista-pagamentos">

            <?php foreach ($pagamentos as $pagamento): ?>

            <article class="pagamento-card">

                <h3>
                    Pedido #<?= escaparPagamento($pagamento['id']) ?>
                </h3>

                <div class="informacoes-pagamento">

                    <p>
                        <strong>Cliente:</strong>
                        <?= escaparPagamento($pagamento['cliente_nome']) ?>
                    </p>

                    <p>
                        <strong>Código de retirada:</strong>
                        <?= escaparPagamento($pagamento['codigo_retirada']) ?>
                    </p>

                    <p>
                        <strong>Valor:</strong>
                        R$ <?= number_format((float) $pagamento['total'], 2, ',', '.') ?>
                    </p>

                    <p>
                        <strong>Método:</strong>
                        <?= escaparPagamento(nomeMetodoPagamento($pagamento['metodo'])) ?>
                    </p>

                    <p class="status-pagamento">

                        <strong>Pagamento:</strong>

                        <span class="status-<?= escaparPagamento($pagamento['status_pagamento']) ?>">

                            <?= escaparPagamento(nomeStatusPagamento($pagamento['status_pagamento'])) ?>

                        </span>

                    </p>

                    <p>
                        <strong>Status do pedido:</strong>
                        <?= escaparPagamento(nomeStatusPedidoPagamento($pagamento['status_pedido'])) ?>
                    </p>

                    <p>
                        <strong>Data:</strong>
                        <?= escaparPagamento($pagamento['criado_em']) ?>
                    </p>

                </div>

                <!-- CONFIRMAÇÃO EM DINHEIRO -->

                <?php if (
                            $pagamento['metodo'] === 'dinheiro' &&
                            $pagamento['status_pagamento'] === 'pendente' &&
                            $pagamento['status_pedido'] === 'pronto_retirada'
                        ): ?>

                <form method="POST" class="form-confirmar-pagamento">

                    <input type="hidden" name="pedido_id" value="<?= escaparPagamento($pagamento['id']) ?>">

                    <input type="hidden" name="token"
                        value="<?= escaparPagamento($_SESSION['token_pagamentos_funcionario']) ?>">

                    <button type="submit" class="botao-confirmar-pagamento">

                        Confirmar recebimento em dinheiro

                    </button>

                </form>

                <?php endif; ?>

            </article>

            <?php endforeach; ?>

        </div>

        <?php endif; ?>

    </main>

</body>

</html>