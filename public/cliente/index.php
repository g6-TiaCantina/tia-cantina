<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/models/Avaliacao.php';
require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Produto.php';
require_once __DIR__ . '/../../app/models/Categoria.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    header('Location: /login.php');
    exit;
}

// Conexão com o banco de dados
$pdo = Database::conectar();

// Carregamento dos modelos
$produtoModel = new Produto();
$categoriaModel = new Categoria();
$avaliacaoModel = new Avaliacao();

// Listagem das categorias
$categorias = $categoriaModel->listarAtivas();

// Listagem dos produtos disponíveis
$produtos = $produtoModel->listarDisponiveis();

// Listagem das avaliações aprovadas
$avaliacoes = $avaliacaoModel->listarAprovadas();

// Busca dos produtos mais vendidos
$sql = "
    SELECT
        p.id,
        p.nome,
        p.descricao,
        p.preco,
        p.imagem,
        SUM(ip.quantidade) AS quantidade_vendida
    FROM produtos p
    INNER JOIN itens_pedido ip
        ON ip.produto_id = p.id
    INNER JOIN pedidos ped
        ON ped.id = ip.pedido_id
    WHERE p.ativo = 1
      AND ped.status <> 'cancelado'
    GROUP BY
        p.id,
        p.nome,
        p.descricao,
        p.preco,
        p.imagem
    ORDER BY quantidade_vendida DESC
    LIMIT 4
";

$stmt = $pdo->query($sql);
$maisVendidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Caso ainda não existam vendas, exibe produtos disponíveis
if (empty($maisVendidos)) {
    $maisVendidos = array_slice($produtos, 0, 4);
}

// Função para escapar textos
function escaparInicio(?string $texto): string
{
    return htmlspecialchars(
        $texto ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Início | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/cliente/inicio.css">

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

            <nav>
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

        <!-- BOAS-VINDAS -->

        <section class="boas-vindas">

            <div class="texto-boas-vindas">

                <span class="subtitulo">
                    BEM-VINDO(A) À TIA CANTINA
                </span>

                <h1>
                    Olá, <?= escaparInicio($usuario['nome']) ?>!
                </h1>

                <p>
                    Seu intervalo mais prático começa aqui.
                    Confira nossos produtos e faça seu pedido sem enfrentar filas!
                </p>

                <a href="cardapio.php" class="botao-principal">
                    Explorar cardápio
                </a>

            </div>

            <div class="imagem-boas-vindas">
                <span>Seu intervalo merece algo especial!</span>
            </div>

        </section>

        <!-- AVISO -->

        <section class="aviso">

            <div class="aviso-icone">
                <span>!</span>
            </div>

            <div>
                <h2>Faça seu pedido pelo aplicativo!</h2>

                <p>
                    Escolha seus produtos com antecedência e acompanhe
                    o andamento do pedido pelo próprio aplicativo.
                </p>
            </div>

        </section>

        <!-- CATEGORIAS -->

        <section class="secao">

            <div class="titulo-secao">

                <div>
                    <h2>Explore nossas categorias</h2>

                    <p>
                        Encontre seus produtos favoritos.
                    </p>
                </div>

            </div>

            <div class="categorias">

                <?php foreach ($categorias as $categoria): ?>

                <a href="cardapio.php?categoria=<?= (int) $categoria['id'] ?>" class="categoria-card">

                    <?= escaparInicio($categoria['nome']) ?>

                </a>

                <?php endforeach; ?>

            </div>

        </section>

        <!-- MAIS VENDIDOS -->

        <section class="secao">

            <div class="titulo-secao">

                <div>
                    <h2>Mais vendidos</h2>

                    <p>
                        Confira os produtos mais procurados da cantina.
                    </p>
                </div>

            </div>

            <div class="produtos">

                <?php if (empty($maisVendidos)): ?>

                <p class="sem-produtos">
                    Ainda não temos produtos disponíveis.
                </p>

                <?php else: ?>

                <?php foreach ($maisVendidos as $produto): ?>

                <article class="produto-card">

                    <?php if (!empty($produto['imagem'])): ?>

                    <img src="../uploads/<?= rawurlencode(basename($produto['imagem'])) ?>"
                        alt="<?= escaparInicio($produto['nome']) ?>">

                    <?php else: ?>

                    <div class="imagem-indisponivel">
                        Sem imagem
                    </div>

                    <?php endif; ?>

                    <div class="produto-info">

                        <h3>
                            <?= escaparInicio($produto['nome']) ?>
                        </h3>

                        <p>
                            <?= escaparInicio($produto['descricao'] ?? '') ?>
                        </p>

                        <strong>
                            R$ <?= number_format(
                                        (float) $produto['preco'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                        </strong>

                    </div>

                </article>

                <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </section>
        <!-- AVALIAÇÕES DOS CLIENTES -->

        <section class="secao secao-avaliacoes">

            <div class="titulo-secao">

                <div>
                    <h2>O que dizem sobre a Tia Cantina</h2>

                    <p>
                        Confira as opiniões de quem já fez um pedido!
                    </p>
                </div>

            </div>

            <div class="lista-avaliacoes">

                <?php if (empty($avaliacoes)): ?>

                <p class="sem-avaliacoes">
                    Ainda não temos avaliações publicadas.
                </p>

                <?php else: ?>

                <?php foreach ($avaliacoes as $avaliacao): ?>

                <article class="avaliacao-cliente-card">

                    <div class="avaliacao-cliente-topo">

                        <h3>
                            <?= escaparInicio($avaliacao['cliente']) ?>
                        </h3>

                        <span class="avaliacao-estrelas">
                            <?= str_repeat('★', (int) $avaliacao['nota']) ?><?= str_repeat('☆', 5 - (int) $avaliacao['nota']) ?>
                        </span>

                    </div>

                    <?php if (!empty($avaliacao['comentario'])): ?>

                    <p class="avaliacao-comentario">
                        <?= escaparInicio($avaliacao['comentario']) ?>
                    </p>

                    <?php else: ?>

                    <p class="avaliacao-comentario">
                        Avaliação sem comentário.
                    </p>

                    <?php endif; ?>

                    <small>
                        <?= date(
                            'd/m/Y',
                            strtotime($avaliacao['criado_em'])
                        ) ?>
                    </small>

                </article>

                <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </section>
        <!-- ACOMPANHAMENTO DE PEDIDOS -->

        <section class="acompanhar-pedido">

            <div>
                <h2>Já fez seu pedido?</h2>

                <p>
                    Acompanhe o andamento e veja quando ele estará
                    pronto para retirada.
                </p>
            </div>

            <a href="pedidos.php" class="botao-acompanhar">
                Acompanhar pedidos
            </a>

        </section>

    </main>

    <!-- RODAPÉ -->

    <footer>

        <p>
            Tia Cantina — Mais praticidade para o seu intervalo!
        </p>

    </footer>

</body>

<script src="../assets/js/menu.js" defer></script>

</html>