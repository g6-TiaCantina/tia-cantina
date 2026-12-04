<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pdo = Database::conectar();

/* =====================================
   STATUS DOS PEDIDOS
===================================== */

$statusPedidos = [
    'recebido' => 'Recebido',
    'em_preparacao' => 'Em preparação',
    'pronto_retirada' => 'Pronto para retirada',
    'entregue' => 'Entregue',
    'cancelado' => 'Cancelado'
];

$mensagem = '';
$tipoMensagem = '';

/* =====================================
   TOKEN CSRF
===================================== */

if (empty($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}

/* =====================================
   ATUALIZAR STATUS DO PEDIDO
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_pedidos'], $token)
    ) {

        $mensagem = 'Solicitação inválida. Atualize a página.';
        $tipoMensagem = 'erro';

    } else {

        $pedidoId = filter_var(
            $_POST['pedido_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $novoStatus = $_POST['status'] ?? '';

        if (
            !$pedidoId ||
            !is_string($novoStatus) ||
            !array_key_exists($novoStatus, $statusPedidos)
        ) {

            $mensagem = 'Dados do pedido inválidos.';
            $tipoMensagem = 'erro';

        } else {

            try {

                $consulta = $pdo->prepare(
                    "SELECT id, status
                     FROM pedidos
                     WHERE id = ?
                     LIMIT 1"
                );

                $consulta->execute([$pedidoId]);

                $pedido = $consulta->fetch(PDO::FETCH_ASSOC);

                if (!$pedido) {

                    $mensagem = 'Pedido não encontrado.';
                    $tipoMensagem = 'erro';

                } else {

                    $statusAnterior = $pedido['status'];

                    if ($statusAnterior !== $novoStatus) {

                        $pdo->beginTransaction();

                        try {

                            /* Atualizar pedido */

                            if ($novoStatus === 'entregue') {

                                $sql = "
                                    UPDATE pedidos
                                    SET
                                        status = ?,
                                        entregue_em = COALESCE(entregue_em, NOW())
                                    WHERE id = ?
                                ";

                            } else {

                                $sql = "
                                    UPDATE pedidos
                                    SET
                                        status = ?,
                                        entregue_em = NULL
                                    WHERE id = ?
                                ";
                            }

                            $atualizar = $pdo->prepare($sql);

                            $atualizar->execute([
                                $novoStatus,
                                $pedidoId
                            ]);


                            // Confirma Pix e cartão quando o pedido
                            // chega ao status recebido ou posterior.

                            if (in_array($novoStatus, [
                                'recebido',
                                'em_preparacao',
                                'pronto_retirada',
                                'entregue'
                            ], true)) {

                                $stmtPagamento = $pdo->prepare(
                                    "UPDATE pagamentos
                                    SET status = 'confirmado',
                                        confirmado_por = ?,
                                        confirmado_em = NOW()
                                    WHERE pedido_id = ?
                                    AND metodo IN ('pix', 'cartao')
                                    AND status = 'pendente'"
                                );

                                $stmtPagamento->execute([
                                    (int) $usuario['id'],
                                    $pedidoId
                                ]);
                            }

                            // Dinheiro só é confirmado na entrega.

                            if ($novoStatus === 'entregue') {

                                $stmtPagamento = $pdo->prepare(
                                    "UPDATE pagamentos
                                    SET status = 'confirmado',
                                        confirmado_por = ?,
                                        confirmado_em = NOW()
                                    WHERE pedido_id = ?
                                    AND metodo = 'dinheiro'
                                    AND status = 'pendente'"
                                );

                                $stmtPagamento->execute([
                                    (int) $usuario['id'],
                                    $pedidoId
                                ]);
                            }

                            /* Registrar auditoria */

                            Auditoria::registrar(
                                (int) $usuario['id'],
                                'atualizar',
                                'pedido',
                                $pedidoId,
                                "Status alterado de {$statusAnterior} para {$novoStatus}."
                            );

                            $pdo->commit();

                        } catch (Throwable $erro) {

                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }

                            throw $erro;
                        }
                    }

                    /* Gerar novo token */

                    $_SESSION['csrf_pedidos'] =
                        bin2hex(random_bytes(32));

                    header('Location: pedidos.php?atualizado=1');
                    exit;
                }

            } catch (Throwable $erro) {

                $mensagem = 'Não foi possível atualizar o pedido.';
                $tipoMensagem = 'erro';
            }
        }
    }
}

/* =====================================
   MENSAGEM DE ATUALIZAÇÃO
===================================== */

if (isset($_GET['atualizado'])) {

    $mensagem = 'Pedido atualizado com sucesso!';
    $tipoMensagem = 'sucesso';
}

/* =====================================
   FILTRO DE STATUS
===================================== */

$filtroStatus = $_GET['status'] ?? '';

if (
    !is_string($filtroStatus) ||
    !array_key_exists($filtroStatus, $statusPedidos)
) {
    $filtroStatus = '';
}

/* =====================================
   CONSULTAR PEDIDOS E ITENS
===================================== */

$sql = "
    SELECT
        p.id,
        p.usuario_id,
        p.codigo_retirada,
        p.status,
        p.subtotal,
        p.desconto,
        p.total,
        p.observacao,
        p.criado_em,
        p.entregue_em,

        u.nome AS cliente_nome,
        u.email AS cliente_email,

        ip.id AS item_id,
        ip.nome_produto,
        ip.quantidade,
        ip.preco_unitario,
        ip.subtotal AS item_subtotal

    FROM pedidos p

    INNER JOIN usuarios u
        ON u.id = p.usuario_id

    LEFT JOIN itens_pedido ip
        ON ip.pedido_id = p.id
";

$parametros = [];

if ($filtroStatus !== '') {

    $sql .= " WHERE p.status = ?";

    $parametros[] = $filtroStatus;
}

$sql .= "
    ORDER BY
        p.criado_em DESC,
        p.id DESC,
        ip.id ASC
";

$stmt = $pdo->prepare($sql);

$stmt->execute($parametros);

$resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================
   ORGANIZAR PEDIDOS E PRODUTOS
===================================== */

$pedidos = [];

foreach ($resultados as $linha) {

    $id = (int) $linha['id'];

    if (!isset($pedidos[$id])) {

        $pedidos[$id] = [

            'id' => $id,
            'codigo_retirada' => $linha['codigo_retirada'],
            'status' => $linha['status'],

            'subtotal' => $linha['subtotal'],
            'desconto' => $linha['desconto'],
            'total' => $linha['total'],

            'observacao' => $linha['observacao'],

            'criado_em' => $linha['criado_em'],
            'entregue_em' => $linha['entregue_em'],

            'cliente_nome' => $linha['cliente_nome'],
            'cliente_email' => $linha['cliente_email'],

            'itens' => []
        ];
    }

    if ($linha['item_id'] !== null) {

        $pedidos[$id]['itens'][] = [

            'nome' => $linha['nome_produto'],
            'quantidade' => $linha['quantidade'],
            'preco' => $linha['preco_unitario'],
            'subtotal' => $linha['item_subtotal']
        ];
    }
}

/* =====================================
   FUNÇÃO DE SEGURANÇA
===================================== */

function escaparPedido(mixed $valor): string
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pedidos | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/pedidos.css">

</head>

<body>

    <main class="admin-container">

        <header class="admin-header">

            <div>
                <h1>Gerenciamento de pedidos</h1>

                <p>
                    Consulte os pedidos e acompanhe o andamento das compras.
                </p>
            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>
        </header>

        </div>

        </header>

        <!-- MENSAGENS -->

        <?php if ($mensagem !== ''): ?>

        <div class="pedidos-mensagem <?= escaparPedido($tipoMensagem) ?>">

            <?= escaparPedido($mensagem) ?>

        </div>

        <?php endif; ?>

        <!-- FILTRO -->

        <section class="pedidos-filtros">

            <form method="GET" action="pedidos.php">

                <label for="status">
                    Filtrar pedidos por status:
                </label>

                <select name="status" id="status">

                    <option value="">
                        Todos os pedidos
                    </option>

                    <?php foreach ($statusPedidos as $valor => $nome): ?>

                    <option value="<?= escaparPedido($valor) ?>" <?= $filtroStatus === $valor ? 'selected' : '' ?>>

                        <?= escaparPedido($nome) ?>

                    </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="pedidos-botao">
                    Filtrar
                </button>

                <a href="pedidos.php" class="pedidos-botao pedidos-botao-secundario">
                    Limpar filtro
                </a>

            </form>

        </section>

        <!-- LISTAGEM DE PEDIDOS -->

        <section class="pedidos-listagem">

            <h2>Pedidos cadastrados</h2>

            <?php if (empty($pedidos)): ?>

            <div class="pedidos-vazio">

                <p>Nenhum pedido encontrado.</p>

            </div>

            <?php else: ?>

            <?php foreach ($pedidos as $pedido): ?>

            <article class="pedido-card">

                <!-- INFORMAÇÕES PRINCIPAIS -->

                <div class="pedido-topo">

                    <div>

                        <h3>
                            Pedido #<?= $pedido['id'] ?>
                        </h3>

                        <p class="pedido-codigo">

                            Código de retirada:

                            <strong>
                                <?= escaparPedido($pedido['codigo_retirada']) ?>
                            </strong>

                        </p>

                    </div>

                    <span class="pedido-status status-<?= escaparPedido($pedido['status']) ?>">

                        <?= escaparPedido(
                                $statusPedidos[$pedido['status']] ?? $pedido['status']
                            ) ?>

                    </span>

                </div>

                <!-- DADOS DO CLIENTE -->

                <div class="pedido-cliente">

                    <h4>Informações do cliente</h4>

                    <p>
                        <strong>Nome:</strong>

                        <?= escaparPedido($pedido['cliente_nome']) ?>
                    </p>

                    <p>
                        <strong>E-mail:</strong>

                        <?= escaparPedido($pedido['cliente_email']) ?>
                    </p>

                    <p>
                        <strong>Data do pedido:</strong>

                        <?= escaparPedido(
                                date(
                                    'd/m/Y H:i',
                                    strtotime($pedido['criado_em'])
                                )
                            ) ?>
                    </p>

                    <?php if (!empty($pedido['entregue_em'])): ?>

                    <p>

                        <strong>Data da entrega:</strong>

                        <?= escaparPedido(
                                    date(
                                        'd/m/Y H:i',
                                        strtotime($pedido['entregue_em'])
                                    )
                                ) ?>

                    </p>

                    <?php endif; ?>

                </div>

                <!-- PRODUTOS -->

                <div class="pedido-itens">

                    <h4>Produtos do pedido</h4>

                    <?php if (empty($pedido['itens'])): ?>

                    <p>
                        Nenhum item encontrado para este pedido.
                    </p>

                    <?php else: ?>

                    <div class="tabela-responsiva">

                        <table class="pedido-tabela">

                            <thead>

                                <tr>

                                    <th>Produto</th>

                                    <th>Quantidade</th>

                                    <th>Preço unitário</th>

                                    <th>Subtotal</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($pedido['itens'] as $item): ?>

                                <tr>

                                    <td>
                                        <?= escaparPedido($item['nome']) ?>
                                    </td>

                                    <td>
                                        <?= (int) $item['quantidade'] ?>
                                    </td>

                                    <td>

                                        R$

                                        <?= number_format(
                                                        (float) $item['preco'],
                                                        2,
                                                        ',',
                                                        '.'
                                                    ) ?>

                                    </td>

                                    <td>

                                        R$

                                        <?= number_format(
                                                        (float) $item['subtotal'],
                                                        2,
                                                        ',',
                                                        '.'
                                                    ) ?>

                                    </td>

                                </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <?php endif; ?>

                </div>

                <!-- OBSERVAÇÕES -->

                <div class="pedido-observacao">

                    <h4>Observações</h4>

                    <p>

                        <?= !empty($pedido['observacao'])
                                ? escaparPedido($pedido['observacao'])
                                : 'Nenhuma observação.' ?>

                    </p>

                </div>

                <!-- VALORES -->

                <div class="pedido-valores">

                    <p>

                        Subtotal:

                        <strong>

                            R$

                            <?= number_format(
                                    (float) $pedido['subtotal'],
                                    2,
                                    ',',
                                    '.'
                                ) ?>

                        </strong>

                    </p>

                    <p>

                        Desconto:

                        <strong>

                            R$

                            <?= number_format(
                                    (float) $pedido['desconto'],
                                    2,
                                    ',',
                                    '.'
                                ) ?>

                        </strong>

                    </p>

                    <p class="pedido-total">

                        Total:

                        <strong>

                            R$

                            <?= number_format(
                                    (float) $pedido['total'],
                                    2,
                                    ',',
                                    '.'
                                ) ?>

                        </strong>

                    </p>

                </div>

                <!-- ATUALIZAÇÃO DE STATUS -->

                <div class="pedido-atualizacao">

                    <form method="POST" action="pedidos.php">

                        <input type="hidden" name="csrf_token" value="<?= escaparPedido($_SESSION['csrf_pedidos']) ?>">

                        <input type="hidden" name="pedido_id" value="<?= $pedido['id'] ?>">

                        <label for="status-<?= $pedido['id'] ?>">

                            Atualizar status:

                        </label>

                        <select name="status" id="status-<?= $pedido['id'] ?>" required>

                            <?php foreach ($statusPedidos as $valor => $nome): ?>

                            <option value="<?= escaparPedido($valor) ?>"
                                <?= $pedido['status'] === $valor ? 'selected' : '' ?>>

                                <?= escaparPedido($nome) ?>

                            </option>

                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="pedidos-botao">

                            Salvar status

                        </button>

                    </form>

                </div>

            </article>

            <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</body>

</html>