<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$estoqueModel = new Estoque();
$produtoModel = new Produto();
$estoqueService = new EstoqueService();

if (empty($_SESSION['csrf_estoque'])) {
    $_SESSION['csrf_estoque'] = bin2hex(random_bytes(32));
}

$mensagem = '';
$tipoMensagem = '';

/* =====================================
   ATUALIZAR ESTOQUE MÍNIMO
===================================== */

/* =====================================
   AJUSTAR QUANTIDADE DO ESTOQUE
===================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['acao'] ?? '') === 'ajustar'
) {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_estoque'], $token)
        ) {
            throw new Exception(
                'Solicitação inválida. Atualize a página.'
            );
        }

        $produtoId = filter_var(
            $_POST['produto_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $quantidadeFisica = filter_var(
            $_POST['quantidade_fisica'] ?? null,
            FILTER_VALIDATE_INT
        );

        $motivo = trim($_POST['motivo'] ?? '');

        $dataValidade = trim($_POST['data_validade'] ?? '');

        if (
            $produtoId === false ||
            $produtoId === null ||
            $produtoId <= 0 ||
            $quantidadeFisica === false ||
            $quantidadeFisica === null ||
            $quantidadeFisica < 0
        ) {
            throw new Exception(
                'Informe um produto e uma quantidade válida.'
            );
        }

        if ($motivo === '' || mb_strlen($motivo) > 255) {
            throw new Exception(
                'Informe um motivo com até 255 caracteres.'
            );
        }

        $resultado = $estoqueService->ajustarQuantidade(
            $produtoId,
            $quantidadeFisica,
            $motivo,
            (int) $usuario['id'],
            $dataValidade !== '' ? $dataValidade : null
        );

        $_SESSION['csrf_estoque'] = bin2hex(random_bytes(32));

        header('Location: estoque.php?ajuste=1');
        exit;

    } catch (Throwable $erro) {

        $mensagem = $erro->getMessage();
        $tipoMensagem = 'erro';
    }
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['acao'] ?? '') !== 'ajustar'
) {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_estoque'], $token)
    ) {
        $mensagem = 'Solicitação inválida. Atualize a página.';
        $tipoMensagem = 'erro';

    } else {

        $produtoId = filter_var(
            $_POST['produto_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $novoMinimo = filter_var(
            $_POST['estoque_minimo'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$produtoId ||
            $novoMinimo === false ||
            $novoMinimo < 0
        ) {
            $mensagem = 'Informe uma quantidade válida.';
            $tipoMensagem = 'erro';

        } else {

            $produto = $produtoModel->buscarPorId($produtoId);

            if (!$produto) {
                $mensagem = 'Produto não encontrado.';
                $tipoMensagem = 'erro';

            } else {

                $anterior = (int) $produto['estoque_minimo'];

                if ($novoMinimo !== $anterior) {

                    try {

                        $atualizado = $produtoModel
                            ->atualizarEstoqueMinimo(
                                $produtoId,
                                $novoMinimo
                            );

                        if (!$atualizado) {
                            throw new Exception(
                                'Não foi possível atualizar o produto.'
                            );
                        }

                        Auditoria::registrar(
                            (int) $usuario['id'],
                            'atualizar',
                            'produto_estoque_minimo',
                            $produtoId,
                            "Estoque mínimo alterado de {$anterior} para {$novoMinimo}."
                        );

                        $_SESSION['csrf_estoque'] =
                            bin2hex(random_bytes(32));

                        header('Location: estoque.php?alterado=1');
                        exit;

                    } catch (Throwable $erro) {

                        $mensagem = 'Não foi possível salvar a alteração.';
                        $tipoMensagem = 'erro';
                    }

                } else {

                    header('Location: estoque.php');
                    exit;
                }
            }
        }
    }
}

if (isset($_GET['alterado'])) {
    $mensagem = 'Estoque mínimo atualizado com sucesso!';
    $tipoMensagem = 'sucesso';
}

if (isset($_GET['ajuste'])) {
    $mensagem = 'Estoque ajustado com sucesso!';
    $tipoMensagem = 'sucesso';
}

/* =====================================
   CONSULTAR ESTOQUE
===================================== */

$produtos = $estoqueModel->listarEstoque();

$estoqueBaixo = $estoqueModel->listarEstoqueBaixo();

$lotesVencidos = $estoqueModel->listarLotesVencidos();

$movimentacoes = $estoqueModel->listarMovimentacoes();

$produtoEditando = filter_var(
    $_GET['editar'] ?? null,
    FILTER_VALIDATE_INT
);

function escapar(mixed $valor): string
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

    <title>Controle de Estoque | Tia Cantina</title>


    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/estoque.css">

</head>

<body>

    <div class="admin-container">

        <header class="admin-header">

            <div class="estoque-cabecalho-titulo">

                <h1>Controle de Estoque</h1>

                <p>Consulte os produtos e acompanhe as quantidades disponíveis.</p>

            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>


        <?php if ($mensagem !== ''): ?>
        <div class="estoque-mensagem <?= escapar($tipoMensagem) ?>">
            <?= escapar($mensagem) ?>
        </div>
        <?php endif; ?>

        <!-- AJUSTE DE ESTOQUE -->

        <section class="estoque-bloco">

            <h2>Ajustar quantidade do estoque</h2>

            <p>
                Informe a quantidade física encontrada após a conferência.
            </p>

            <form method="POST" action="estoque.php" class="estoque-form-ajuste">

                <input type="hidden" name="csrf_token" value="<?= escapar($_SESSION['csrf_estoque']) ?>">

                <input type="hidden" name="acao" value="ajustar">

                <div class="estoque-campo">

                    <label for="produto_ajuste">Produto</label>

                    <select name="produto_id" id="produto_ajuste" required>

                        <option value="">Selecione um produto</option>

                        <?php foreach ($produtoModel->listarTodos() as $item): ?>

                        <?php if ((int) $item['ativo'] === 1): ?>

                        <option value="<?= (int) $item['id'] ?>">
                            <?= escapar($item['nome']) ?>
                        </option>

                        <?php endif; ?>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="estoque-campo">

                    <label for="quantidade_fisica">
                        Quantidade física encontrada
                    </label>

                    <input type="number" name="quantidade_fisica" id="quantidade_fisica" min="0" step="1" required>

                </div>

                <div class="estoque-campo">

                    <label for="motivo">Motivo do ajuste</label>

                    <input type="text" name="motivo" id="motivo" maxlength="255" placeholder="Ex.: Conferência física"
                        required>

                </div>

                <div class="estoque-campo">

                    <label for="data_validade_ajuste">
                        Validade do novo lote (somente se houver aumento)
                    </label>

                    <input type="date" name="data_validade" id="data_validade_ajuste">

                </div>

                <div class="form-actions">

                    <button type="submit" class="estoque-botao">
                        Ajustar estoque
                    </button>

                </div>

            </form>

        </section>

        <!-- ESTOQUE GERAL -->

        <section class="estoque-bloco">

            <h2>Estoque dos produtos</h2>

            <?php if (empty($produtos)): ?>

            <p class="estoque-vazio">
                Nenhum produto encontrado no estoque.
            </p>

            <?php else: ?>

            <table class="estoque-tabela">

                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Quantidade</th>
                        <th>Estoque mínimo</th>
                        <th>Ação</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($produtos as $produto): ?>

                    <?php
                        $quantidade = (int) $produto['quantidade'];
                        $minimo = (int) $produto['estoque_minimo'];
                        $baixo = $quantidade <= $minimo;
                        $editando = $produtoEditando === (int) $produto['id'];
                        ?>

                    <tr>

                        <td>
                            <?= escapar($produto['nome']) ?>
                        </td>

                        <td class="<?= $baixo ? 'estoque-alerta' : '' ?>">
                            <?= $quantidade ?>
                        </td>

                        <td>
                            <?= $minimo ?>
                        </td>

                        <td>

                            <?php if ($editando): ?>

                            <form method="POST" action="estoque.php" class="estoque-form-edicao">

                                <input type="hidden" name="csrf_token"
                                    value="<?= escapar($_SESSION['csrf_estoque']) ?>">

                                <input type="hidden" name="produto_id" value="<?= (int) $produto['id'] ?>">

                                <input type="number" name="estoque_minimo" min="0" step="1" value="<?= $minimo ?>"
                                    required>

                                <button type="submit" class="estoque-botao">
                                    Salvar
                                </button>

                                <a href="estoque.php" class="estoque-botao estoque-cancelar">
                                    Cancelar
                                </a>

                            </form>

                            <?php else: ?>

                            <a href="estoque.php?editar=<?= (int) $produto['id'] ?>" class="estoque-botao">
                                Editar
                            </a>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

            <?php endif; ?>

        </section>

        <!-- ESTOQUE BAIXO -->

        <section class="estoque-bloco">

            <h2>Produtos com estoque baixo</h2>

            <?php if (empty($estoqueBaixo)): ?>

            <p class="estoque-vazio">
                Nenhum produto com estoque baixo.
            </p>

            <?php else: ?>

            <table class="estoque-tabela">

                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Quantidade disponível</th>
                        <th>Estoque mínimo</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($estoqueBaixo as $produto): ?>

                    <tr>
                        <td><?= escapar($produto['nome']) ?></td>

                        <td class="estoque-alerta">
                            <?= (int) $produto['quantidade'] ?>
                        </td>

                        <td>
                            <?= (int) $produto['estoque_minimo'] ?>
                        </td>
                    </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

            <?php endif; ?>

        </section>

        <!-- LOTES VENCIDOS -->

        <section class="estoque-bloco">

            <h2>Produtos com lotes vencidos</h2>

            <?php if (empty($lotesVencidos)): ?>

            <p class="estoque-vazio">
                Nenhum lote vencido encontrado.
            </p>

            <?php else: ?>

            <table class="estoque-tabela">

                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Quantidade disponível</th>
                        <th>Data de validade</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($lotesVencidos as $lote): ?>

                    <tr>
                        <td><?= escapar($lote['produto']) ?></td>

                        <td>
                            <?= (int) $lote['quantidade_disponivel'] ?>
                        </td>

                        <td>
                            <?= escapar(
                                    date(
                                        'd/m/Y',
                                        strtotime($lote['data_validade'])
                                    )
                                ) ?>
                        </td>
                    </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

            <?php endif; ?>

        </section>

        <!-- HISTÓRICO DE MOVIMENTAÇÕES -->

        <section class="estoque-bloco">

            <h2>Histórico de movimentações</h2>

            <?php if (empty($movimentacoes)): ?>

            <p class="estoque-vazio">
                Nenhuma movimentação registrada.
            </p>

            <?php else: ?>

            <table class="estoque-tabela">

                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Tipo</th>
                        <th>Quantidade</th>
                        <th>Motivo</th>
                        <th>Responsável</th>
                        <th>Data</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($movimentacoes as $movimentacao): ?>

                    <tr>

                        <td>
                            <?= escapar($movimentacao['produto']) ?>
                        </td>

                        <td>
                            <?= escapar(ucfirst($movimentacao['tipo'])) ?>
                        </td>

                        <td>
                            <?= (int) $movimentacao['quantidade'] ?>
                        </td>

                        <td>
                            <?= escapar($movimentacao['motivo'] ?? '—') ?>
                        </td>

                        <td>
                            <?= escapar($movimentacao['responsavel'] ?? 'Não identificado') ?>
                        </td>

                        <td>
                            <?= date(
                                'd/m/Y H:i',
                                strtotime($movimentacao['criado_em'])
                            ) ?>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

            <?php endif; ?>

        </section>

    </div>

</body>

</html>