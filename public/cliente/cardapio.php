<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Produto.php';
require_once __DIR__ . '/../../app/models/Categoria.php';


Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    header('Location: /login.php');
    exit;
}

// Gera o token de segurança, caso ainda não exista.
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Instancia os modelos.
$produtoModel = new Produto();
$categoriaModel = new Categoria();

// Busca os dados.
$categorias = $categoriaModel->listarAtivas();
$produtos = $produtoModel->listarDisponiveis();

// Recebe os filtros.
$pesquisa = isset($_GET['busca']) && is_string($_GET['busca'])
    ? trim($_GET['busca'])
    : '';

$categoriaId = filter_input(INPUT_GET, 'categoria', FILTER_VALIDATE_INT);

if ($categoriaId === false || $categoriaId <= 0) {
    $categoriaId = null;
}

// Filtra pela pesquisa.
if ($pesquisa !== '') {
    $termo = mb_strtolower($pesquisa);

    $produtos = array_filter($produtos, function ($produto) use ($termo) {
        return str_contains(
            mb_strtolower($produto['nome']),
            $termo
        );
    });
}

// Filtra pela categoria.
if ($categoriaId !== null) {
    $produtos = array_filter($produtos, function ($produto) use ($categoriaId) {
        return (int) $produto['categoria_id'] === $categoriaId;
    });
}

// Reorganiza os índices dos produtos.
$produtos = array_values($produtos);

// Quantidade de produtos encontrados.
$totalProdutos = count($produtos);

// Monta os links preservando a pesquisa.
$parametrosPesquisa = [];

if ($pesquisa !== '') {
    $parametrosPesquisa['busca'] = $pesquisa;
}

$linkTodos = 'cardapio.php';

if (!empty($parametrosPesquisa)) {
    $linkTodos .= '?' . http_build_query($parametrosPesquisa);
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cardápio | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/cliente/cardapio.css">

</head>

<body>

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

    <div class="fundo-menu" id="fundoMenu"></div>

    <main class="conteudo">

        <section class="boas-vindas">

            <h1>Nosso cardápio</h1>

            <p>Confira nossos produtos e encontre o que deseja!</p>

        </section>

        <section class="pesquisa">

            <form method="GET" action="cardapio.php">

                <input type="search" name="busca" placeholder="O que você está procurando?"
                    value="<?= htmlspecialchars($pesquisa, ENT_QUOTES, 'UTF-8') ?>">

                <?php if ($categoriaId !== null): ?>
                <input type="hidden" name="categoria" value="<?= (int) $categoriaId ?>">
                <?php endif; ?>

                <button type="submit">Pesquisar</button>

            </form>

        </section>

        <section class="secao">

            <h2>Categorias</h2>

            <div class="categorias">

                <a href="<?= htmlspecialchars($linkTodos, ENT_QUOTES, 'UTF-8') ?>"
                    class="categoria-card <?= $categoriaId === null ? 'categoria-ativa' : '' ?>">
                    Todos
                </a>

                <?php foreach ($categorias as $categoria): ?>

                <?php
                    $parametrosCategoria = $parametrosPesquisa;
                    $parametrosCategoria['categoria'] = (int) $categoria['id'];

                    $linkCategoria = 'cardapio.php?' . http_build_query($parametrosCategoria);

                    $categoriaSelecionada = $categoriaId === (int) $categoria['id'];
                    ?>

                <a href="<?= htmlspecialchars($linkCategoria, ENT_QUOTES, 'UTF-8') ?>"
                    class="categoria-card <?= $categoriaSelecionada ? 'categoria-ativa' : '' ?>">
                    <?= htmlspecialchars($categoria['nome'], ENT_QUOTES, 'UTF-8') ?>
                </a>

                <?php endforeach; ?>

            </div>

        </section>

        <section class="secao">

            <h2>Produtos disponíveis</h2>

            <p class="quantidade-produtos">
                <?= $totalProdutos ?>
                <?= $totalProdutos === 1 ? 'produto encontrado' : 'produtos encontrados' ?>
            </p>

            <div class="produtos">

                <?php if (empty($produtos)): ?>

                <p class="sem-produtos">
                    Não encontramos produtos com esses critérios.
                </p>

                <?php else: ?>

                <?php foreach ($produtos as $produto): ?>

                <article class="produto-card">

                    <?php if (!empty($produto['imagem'])): ?>

                    <img src="../uploads/<?= rawurlencode(basename($produto['imagem'])) ?>"
                        alt="<?= htmlspecialchars($produto['nome'], ENT_QUOTES, 'UTF-8') ?>">

                    <?php else: ?>

                    <div class="imagem-indisponivel">
                        Sem imagem
                    </div>

                    <?php endif; ?>

                    <div class="produto-info">

                        <h3>
                            <?= htmlspecialchars($produto['nome'], ENT_QUOTES, 'UTF-8') ?>
                        </h3>

                        <p>
                            <?= htmlspecialchars($produto['descricao'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <strong>
                            R$ <?= number_format((float) $produto['preco'], 2, ',', '.') ?>
                        </strong>

                        <form method="POST" action="adicionar_carrinho.php">

                            <input type="hidden" name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                            <input type="hidden" name="produto_id" value="<?= (int) $produto['id'] ?>">

                            <input type="hidden" name="quantidade" value="1">

                            <button type="submit" class="botao-produto">
                                Adicionar ao carrinho
                            </button>

                        </form>

                    </div>

                </article>

                <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </section>

    </main>

    <footer>
        <p>Tia Cantina — Mais praticidade para o seu intervalo!</p>
    </footer>

    <script src="../assets/js/menu.js" defer></script>
</body>

</html>