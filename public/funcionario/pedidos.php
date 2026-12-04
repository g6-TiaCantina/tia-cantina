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
   MENSAGENS
===================================== */

$mensagem = $_SESSION['flash_mensagem'] ?? '';
$tipoMensagem = $_SESSION['flash_tipo'] ?? '';

unset(
    $_SESSION['flash_mensagem'],
    $_SESSION['flash_tipo']
);

/* =====================================
   FLUXO DE STATUS
===================================== */

$fluxo = [
    'recebido' => 'em_preparacao',
    'em_preparacao' => 'pronto_retirada',
    'pronto_retirada' => 'entregue'
];

/* =====================================
   TOKEN CSRF
===================================== */

if (empty($_SESSION['token_pedidos_funcionario'])) {
    $_SESSION['token_pedidos_funcionario'] =
        bin2hex(random_bytes(32));
}

/* =====================================
   FILTROS E BUSCA
===================================== */

$filtro = $_GET['status'] ?? 'todos';
$busca = trim($_GET['busca'] ?? '');

$filtrosPermitidos = [
    'todos',
    'recebido',
    'em_preparacao',
    'pronto_retirada',
    'entregue',
    'cancelado'
];

if (!in_array($filtro, $filtrosPermitidos, true)) {
    $filtro = 'todos';
}

/* =====================================
   ATUALIZAÇÃO DE STATUS
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $mensagem = '';
    $tipoMensagem = 'erro';

    $token = $_POST['token'] ?? '';
    $pedidoId = $_POST['pedido_id'] ?? '';
    $novoStatus = $_POST['novo_status'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['token_pedidos_funcionario'],
            $token
        )
    ) {

        $mensagem = 'Token de segurança inválido.';

    } elseif (
        !filter_var($pedidoId, FILTER_VALIDATE_INT) ||
        !is_string($novoStatus)
    ) {

        $mensagem = 'Dados inválidos.';

    } elseif (!isset($fluxo[$novoStatus])) {

        $mensagem = 'Status não permitido.';

    } else {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id, status
                 FROM pedidos
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$pedidoId]);

            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pedido) {

                $mensagem = 'Pedido não encontrado.';

            } elseif ($pedido['status'] !== $novoStatus) {

                $mensagem = 'Atualização inválida.';

            } else {

                $statusDestino = $fluxo[$novoStatus];

                $stmt = $pdo->prepare(
                    "UPDATE pedidos
                     SET status = ?,
                         atualizado_em = NOW()
                     WHERE id = ?"
                );

                $stmt->execute([
                    $statusDestino,
                    $pedidoId
                ]);

                if ($statusDestino === 'entregue') {

                    // Registra a data da entrega.

                    $stmt = $pdo->prepare(
                        "UPDATE pedidos
                        SET entregue_em = NOW()
                        WHERE id = ?"
                    );

                    $stmt->execute([$pedidoId]);

                    // Confirma o pagamento em dinheiro.

                    $stmt = $pdo->prepare(
                        "UPDATE pagamentos
                        SET status = 'confirmado',
                            confirmado_por = ?,
                            confirmado_em = NOW()
                        WHERE pedido_id = ?
                        AND metodo = 'dinheiro'
                        AND status = 'pendente'"
                    );

                    $stmt->execute([
                        (int) $usuario['id'],
                        $pedidoId
                    ]);
                }

                $mensagem = 'Pedido atualizado com sucesso!';
                $tipoMensagem = 'sucesso';
            }

            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $mensagem = 'Erro ao atualizar o pedido.';
            $tipoMensagem = 'erro';
        }
    }

    /* =====================================
       REDIRECIONAMENTO
    ====================================== */

    $_SESSION['flash_mensagem'] = $mensagem;
    $_SESSION['flash_tipo'] = $tipoMensagem;

    $statusRedirecionamento = $_POST['filtro_atual'] ?? 'todos';
    $buscaRedirecionamento = $_POST['busca_atual'] ?? '';

    if (
        !in_array(
            $statusRedirecionamento,
            $filtrosPermitidos,
            true
        )
    ) {
        $statusRedirecionamento = 'todos';
    }

    if (!is_string($buscaRedirecionamento)) {
        $buscaRedirecionamento = '';
    }

    $url = 'pedidos.php?status=' .
        urlencode($statusRedirecionamento) .
        '&busca=' .
        urlencode($buscaRedirecionamento);

    header('Location: ' . $url);
    exit;
}

/* =====================================
   CONSULTA DE PEDIDOS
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
        p.atualizado_em,
        p.entregue_em,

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
        ) AS produtos,

        (
            SELECT pg.metodo
            FROM pagamentos pg
            WHERE pg.pedido_id = p.id
            ORDER BY pg.id DESC
            LIMIT 1
        ) AS metodo_pagamento,

        (
            SELECT pg.status
            FROM pagamentos pg
            WHERE pg.pedido_id = p.id
            ORDER BY pg.id DESC
            LIMIT 1
        ) AS status_pagamento

    FROM pedidos p

    INNER JOIN usuarios u
        ON u.id = p.usuario_id

    WHERE 1 = 1
";

/* =====================================
   FILTRO DE STATUS
===================================== */

$parametros = [];

if ($filtro !== 'todos') {

    $sql .= " AND p.status = ? ";

    $parametros[] = $filtro;
}

/* =====================================
   BUSCA
===================================== */

if ($busca !== '') {

    $sql .= "
        AND (
            u.nome LIKE ?
            OR p.codigo_retirada LIKE ?
        )
    ";

    $parametros[] = '%' . $busca . '%';
    $parametros[] = '%' . $busca . '%';
}

/* =====================================
   ORDEM DE PRIORIDADE
===================================== */

$sql .= "

    ORDER BY
        CASE p.status
            WHEN 'recebido' THEN 1
            WHEN 'em_preparacao' THEN 2
            WHEN 'pronto_retirada' THEN 3
            WHEN 'entregue' THEN 4
            ELSE 5
        END,
        p.criado_em DESC
";

/* =====================================
   EXECUÇÃO
===================================== */

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalPedidos = count($pedidos);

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

function nomeStatus($status)
{
    $nomes = [
        'recebido' => 'Recebido',
        'em_preparacao' => 'Em preparação',
        'pronto_retirada' => 'Pronto para retirada',
        'entregue' => 'Entregue',
        'cancelado' => 'Cancelado'
    ];

    return $nomes[$status] ?? $status;
}

function proximoStatus($status, $fluxo)
{
    return $fluxo[$status] ?? null;
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pedidos - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/funcionario/pedidos.css">

</head>

<body>

    <div class="pagina-pedidos">

        <header class="cabecalho-pedidos">

            <div class="cabecalho-titulo">

                <h1>Pedidos</h1>

                <p>Gerencie os pedidos da cantina.</p>

            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>

        <!-- =====================================
         MENSAGENS
    ====================================== -->

        <?php if ($mensagem !== ''): ?>

        <div class="mensagem <?= escapar($tipoMensagem) ?>">

            <?= escapar($mensagem) ?>

        </div>

        <?php endif; ?>

        <!-- =====================================
         FILTROS E BUSCA
    ====================================== -->

        <section class="filtros-pedidos">

            <form method="GET" action="pedidos.php">

                <div class="campo-busca">

                    <input type="text" name="busca" placeholder="Buscar cliente ou código"
                        value="<?= escapar($busca) ?>">

                </div>

                <div class="campo-filtro">

                    <select name="status">

                        <option value="todos" <?= $filtro === 'todos' ? 'selected' : '' ?>>
                            Todos os pedidos
                        </option>

                        <option value="recebido" <?= $filtro === 'recebido' ? 'selected' : '' ?>>
                            Recebido
                        </option>

                        <option value="em_preparacao" <?= $filtro === 'em_preparacao' ? 'selected' : '' ?>>
                            Em preparação
                        </option>

                        <option value="pronto_retirada" <?= $filtro === 'pronto_retirada' ? 'selected' : '' ?>>
                            Pronto para retirada
                        </option>

                        <option value="entregue" <?= $filtro === 'entregue' ? 'selected' : '' ?>>
                            Entregue
                        </option>

                        <option value="cancelado" <?= $filtro === 'cancelado' ? 'selected' : '' ?>>
                            Cancelado
                        </option>

                    </select>

                </div>

                <button type="submit">
                    Buscar
                </button>

                <a href="pedidos.php" class="limpar-filtros">
                    Limpar
                </a>

            </form>

        </section>

        <!-- =====================================
         CONTAGEM
    ====================================== -->

        <div class="contador-pedidos">

            <?= $totalPedidos ?>

            <?= $totalPedidos === 1
            ? 'pedido encontrado'
            : 'pedidos encontrados' ?>

        </div>

        <!-- =====================================
         LISTAGEM
    ====================================== -->

        <section class="lista-pedidos">

            <?php if (empty($pedidos)): ?>

            <div class="nenhum-pedido">

                <p>Nenhum pedido encontrado.</p>

            </div>

            <?php else: ?>

            <?php foreach ($pedidos as $pedido): ?>

            <?php

                $statusAtual = $pedido['status'];

                $proximo = proximoStatus(
                    $statusAtual,
                    $fluxo
                );

                $classeStatus = str_replace(
                    '_',
                    '-',
                    $statusAtual
                );

                ?>

            <div class="pedido-card
                    <?= escapar($classeStatus) ?>
                    <?= $statusAtual === 'recebido'
                        ? 'pedido-atencao'
                        : '' ?>">

                <!-- =====================================
                         CABEÇALHO DO PEDIDO
                    ====================================== -->

                <div class="pedido-cabecalho">

                    <div>

                        <h2>
                            Pedido #<?= escapar($pedido['id']) ?>
                        </h2>

                        <p>
                            Cliente:
                            <?= escapar($pedido['cliente_nome']) ?>
                        </p>

                    </div>

                    <div class="pedido-status">

                        <?= escapar(nomeStatus($statusAtual)) ?>

                    </div>

                </div>

                <!-- =====================================
                         INFORMAÇÕES
                    ====================================== -->

                <div class="pedido-informacoes">

                    <p>

                        <strong>Código de retirada:</strong>

                        <?= escapar($pedido['codigo_retirada']) ?>

                    </p>

                    <p>

                        <strong>Data:</strong>

                        <?= escapar($pedido['criado_em']) ?>

                    </p>

                    <p>

                        <strong>Produtos:</strong>

                        <?= escapar(
                                $pedido['produtos'] ?? 'Nenhum produto'
                            ) ?>

                    </p>

                    <p>

                        <strong>Total:</strong>

                        R$ <?= number_format(
                                (float) $pedido['total'],
                                2,
                                ',',
                                '.'
                            ) ?>

                    </p>

                    <p>

                        <strong>Pagamento:</strong>

                        <?= escapar(
                                $pedido['metodo_pagamento']
                                    ? ucfirst($pedido['metodo_pagamento'])
                                    : 'Não informado'
                            ) ?>

                    </p>

                    <p>

                        <strong>Status do pagamento:</strong>

                        <?= escapar(
                                $pedido['status_pagamento']
                                    ? ucfirst($pedido['status_pagamento'])
                                    : 'Não informado'
                            ) ?>

                    </p>

                    <?php if (!empty($pedido['observacao'])): ?>

                    <p>

                        <strong>Observação:</strong>

                        <?= escapar($pedido['observacao']) ?>

                    </p>

                    <?php endif; ?>

                    <?php if (
                            $statusAtual === 'entregue' &&
                            !empty($pedido['entregue_em'])
                        ): ?>

                    <p>

                        <strong>Entregue em:</strong>

                        <?= escapar($pedido['entregue_em']) ?>

                    </p>

                    <?php endif; ?>

                </div>

                <!-- =====================================
                         ATUALIZAÇÃO DE STATUS
                    ====================================== -->

                <?php if ($proximo !== null): ?>

                <form method="POST" action="pedidos.php" class="form-atualizar-pedido">

                    <input type="hidden" name="pedido_id" value="<?= escapar($pedido['id']) ?>">

                    <input type="hidden" name="novo_status" value="<?= escapar($statusAtual) ?>">

                    <input type="hidden" name="token" value="<?= escapar(
                                    $_SESSION['token_pedidos_funcionario']
                                ) ?>">

                    <input type="hidden" name="filtro_atual" value="<?= escapar($filtro) ?>">

                    <input type="hidden" name="busca_atual" value="<?= escapar($busca) ?>">

                    <button type="submit">

                        <?php if ($statusAtual === 'recebido'): ?>

                        Iniciar preparação

                        <?php elseif (
                                    $statusAtual === 'em_preparacao'
                                ): ?>

                        Marcar como pronto

                        <?php elseif (
                                    $statusAtual === 'pronto_retirada'
                                ): ?>

                        Marcar como entregue

                        <?php endif; ?>

                    </button>

                </form>

                <?php endif; ?>

            </div>

            <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </div>

    <script src="../assets/js/funcionario/atualizar-pedidos.js"></script>

</body>

</html>