<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Produto.php';
require_once __DIR__ . '/../../app/models/Estoque.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    header('Location: /login.php');
    exit;
}

// INICIALIZAÇÃO DO CARRINHO

if (!isset($_SESSION['carrinho']) || !is_array($_SESSION['carrinho'])) {
    $_SESSION['carrinho'] = [];
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$produtoModel = new Produto();
$estoqueModel = new Estoque();
$mensagem = '';

// Verifica se a requisição veio do JavaScript
$requisicaoAjax = (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
);

// FUNÇÃO PARA ESCAPAR TEXTOS

function escaparCarrinho(?string $texto): string
{
    return htmlspecialchars(
        $texto ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// AÇÕES DO CARRINHO

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $mensagem = 'Sessão inválida. Atualize a página.';

    } else {

        $acao = $_POST['acao'] ?? '';

        $produtoId = filter_input(
            INPUT_POST,
            'produto_id',
            FILTER_VALIDATE_INT
        );

        // REMOVER PRODUTO
        if ($acao === 'remover' && $produtoId) {

            unset($_SESSION['carrinho'][$produtoId]);

        }

        // ATUALIZAR QUANTIDADE
        elseif ($acao === 'atualizar' && $produtoId) {

            $quantidade = filter_input(
                INPUT_POST,
                'quantidade',
                FILTER_VALIDATE_INT
            );

            if (
                $quantidade !== false &&
                $quantidade !== null &&
                $quantidade >= 1 &&
                $quantidade <= 50
            ) {

            if (isset($_SESSION['carrinho'][$produtoId])) {

                // Consulta o estoque disponível do produto.
                $estoqueDisponivel = $estoqueModel->consultarPorProduto($produtoId);

                if ($estoqueDisponivel <= 0) {

                    unset($_SESSION['carrinho'][$produtoId]);

                    $mensagem = 'Este produto está sem estoque e foi removido do carrinho.';

                } elseif ($quantidade > $estoqueDisponivel) {

                    $mensagem = 'Estoque insuficiente! Disponível: '
                        . $estoqueDisponivel . ' unidade(s).';

                } else {

                    $_SESSION['carrinho'][$produtoId] = $quantidade;

                }

            } else {

                $mensagem = 'Produto não encontrado no carrinho.';

            }
            
            } else {

                $mensagem = 'Informe uma quantidade entre 1 e 50.';

            }

        }

        // LIMPAR CARRINHO
        elseif ($acao === 'limpar') {

            $_SESSION['carrinho'] = [];

        } else {

            $mensagem = 'Ação inválida.';

        }
    }

    // =====================================
    // RESPOSTA PARA O JAVASCRIPT
    // =====================================

    if ($requisicaoAjax) {

        header('Content-Type: application/json; charset=utf-8');

        if ($mensagem !== '') {

            http_response_code(400);

            echo json_encode([
                'sucesso' => false,
                'mensagem' => $mensagem
            ]);

            exit;
        }

        echo json_encode([
            'sucesso' => true,
            'mensagem' => 'Quantidade atualizada.'
        ]);

        exit;
    }

    if ($mensagem === '') {

        header('Location: carrinho.php');
        exit;

    }
}

// =====================================
// CARREGAMENTO DOS PRODUTOS
// =====================================

$itens = [];
$total = 0;

foreach ($_SESSION['carrinho'] as $id => $quantidade) {

    $produto = $produtoModel->buscarPorId((int) $id);

    $estoqueDisponivel = $estoqueModel->consultarPorProduto((int) $id);

    // Remove produtos inexistentes ou inativos
    if (!$produto || (int) $produto['ativo'] !== 1) {

        unset($_SESSION['carrinho'][$id]);
        continue;

    }

    // Remove produtos que ficaram sem estoque.
    if ($estoqueDisponivel <= 0) {
        unset($_SESSION['carrinho'][$id]);

        $_SESSION['mensagem_carrinho'] =
        'Um produto foi removido porque ficou sem estoque.';

        continue;
    }

    // Limita a quantidade ao estoque disponível e ao máximo de 50.
    $quantidade = max(1, min(50, $estoqueDisponivel, (int) $quantidade));

    // Atualiza a quantidade salva na sessão.
    $_SESSION['carrinho'][$id] = $quantidade;

    $preco = (float) $produto['preco'];

    $subtotal = $preco * $quantidade;

    $itens[] = [
        'id' => (int) $produto['id'],
        'nome' => $produto['nome'],
        'imagem' => $produto['imagem'] ?? null,
        'preco' => $preco,
        'quantidade' => $quantidade,
        'subtotal' => $subtotal,
        'estoque' => $estoqueDisponivel
    ];

    $total += $subtotal;
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Meu carrinho | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/cliente/carrinho.css">

</head>

<body>
    <!-- CABEÇALHO -->

    <header class="cabecalho">

        <div class="cabecalho-esquerdo">

            <button type="button" class="botao-menu" id="botaoMenu" aria-label="Abrir menu" aria-expanded="false">
                ☰
            </button>

            <a href="index.php" class="logo">
                <img src="../assets/img/logo.png" alt="Logo Tia Cantina">
                <span>Tia Cantina</span>
            </a>

        </div>

        <nav id="menuNavegacao">
            <a href="index.php">Início</a>
            <a href="cardapio.php">Cardápio</a>
            <a href="pedidos.php">Meus pedidos</a>
            <a href="perfil.php">Meu perfil</a>
            <a href="carrinho.php">Carrinho</a>
            <a href="../logout.php" class="sair">Sair</a>
        </nav>

    </header>
    <!-- CONTEÚDO PRINCIPAL -->

    <main class="conteudo">

        <section class="boas-vindas">

            <h1>Meu carrinho</h1>

            <p>
                Confira seus produtos antes de finalizar o pedido.
            </p>

        </section>

        <?php if ($mensagem !== ''): ?>

        <div class="mensagem-erro">
            <?= escaparCarrinho($mensagem) ?>
        </div>

        <?php endif; ?>

        <?php if (empty($itens)): ?>

        <!-- CARRINHO VAZIO -->

        <section class="carrinho-vazio">

            <div class="icone-carrinho">
                🛒
            </div>

            <h2>Seu carrinho está vazio!</h2>

            <p>
                Que tal conferir as delícias disponíveis na cantina?
            </p>

            <a href="cardapio.php" class="botao-principal">
                Explorar cardápio
            </a>

        </section>

        <?php else: ?>

        <div class="area-carrinho">

            <!-- LISTA DE PRODUTOS -->

            <section class="lista-carrinho">

                <h2>Seus produtos</h2>

                <?php foreach ($itens as $item): ?>

                <article class="item-carrinho" data-preco="<?= escaparCarrinho((string) $item['preco']) ?>">

                    <?php if (!empty($item['imagem'])): ?>

                    <img src="../uploads/<?= rawurlencode(basename($item['imagem'])) ?>"
                        alt="<?= escaparCarrinho($item['nome']) ?>" class="imagem-produto">

                    <?php else: ?>

                    <div class="imagem-indisponivel">
                        Sem imagem
                    </div>

                    <?php endif; ?>

                    <div class="informacoes-produto">

                        <h3>
                            <?= escaparCarrinho($item['nome']) ?>
                        </h3>

                        <p class="preco-unitario">

                            R$ <?= number_format(
                                        $item['preco'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?> por unidade

                        </p>

                        <p class="estoque-disponivel">
                            <?= $item['estoque'] ?> unidade(s) disponíveis
                        </p>

                        <strong class="subtotal-produto">

                            R$ <?= number_format(
                                        $item['subtotal'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>

                        </strong>

                        <div class="acoes-produto">

                            <!-- ALTERAR QUANTIDADE -->

                            <form method="POST" action="carrinho.php" class="form-atualizar-quantidade">

                                <input type="hidden" name="csrf_token"
                                    value="<?= escaparCarrinho($_SESSION['csrf_token']) ?>">

                                <input type="hidden" name="produto_id" value="<?= $item['id'] ?>">

                                <input type="hidden" name="acao" value="atualizar">

                                <label for="quantidade-<?= $item['id'] ?>">
                                    Quantidade
                                </label>

                                <input type="number" id="quantidade-<?= $item['id'] ?>" name="quantidade" min="1"
                                    max="<?= min(50, $item['estoque']) ?>" value="<?= $item['quantidade'] ?>" required>

                            </form>

                            <!-- REMOVER PRODUTO -->

                            <form method="POST" action="carrinho.php">

                                <input type="hidden" name="csrf_token"
                                    value="<?= escaparCarrinho($_SESSION['csrf_token']) ?>">

                                <input type="hidden" name="produto_id" value="<?= $item['id'] ?>">

                                <input type="hidden" name="acao" value="remover">

                                <button type="submit" class="botao-remover">
                                    Remover
                                </button>

                            </form>

                        </div>

                    </div>

                </article>

                <?php endforeach; ?>

            </section>

            <!-- RESUMO DO PEDIDO -->

            <aside class="resumo-carrinho">

                <h2>Resumo do pedido</h2>

                <div class="linha-resumo">

                    <span>Quantidade de produtos</span>

                    <strong id="quantidade-total">

                        <?= array_sum(
                                array_column($itens, 'quantidade')
                            ) ?>

                    </strong>

                </div>

                <div class="linha-resumo">

                    <span>Subtotal</span>

                    <strong id="subtotal-total">

                        R$ <?= number_format(
                                $total,
                                2,
                                ',',
                                '.'
                            ) ?>

                    </strong>

                </div>

                <div class="linha-total">

                    <span>Total</span>

                    <strong id="valor-total">

                        R$ <?= number_format(
                                $total,
                                2,
                                ',',
                                '.'
                            ) ?>

                    </strong>

                </div>

                <a href="finalizar_pedido.php" class="botao-finalizar">
                    Finalizar pedido
                </a>

                <a href="cardapio.php" class="botao-continuar">
                    Continuar comprando
                </a>

                <!-- LIMPAR CARRINHO -->

                <form method="POST" action="carrinho.php">

                    <input type="hidden" name="csrf_token" value="<?= escaparCarrinho($_SESSION['csrf_token']) ?>">

                    <input type="hidden" name="acao" value="limpar">

                    <button type="submit" class="botao-limpar">
                        Limpar carrinho
                    </button>

                </form>

            </aside>

        </div>

        <?php endif; ?>

    </main>

    <!-- RODAPÉ -->

    <footer>

        <p>
            Tia Cantina — Mais praticidade para o seu intervalo!
        </p>

    </footer>

    <script src="../assets/js/carrinho.js" defer></script>

    <script src="../assets/js/menu.js" defer></script>

</body>

</html>