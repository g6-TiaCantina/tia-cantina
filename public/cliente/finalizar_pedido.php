<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Produto.php';
require_once __DIR__ . '/../../app/models/Pedido.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

// Verifica se o carrinho está vazio.
$carrinho = $_SESSION['carrinho'] ?? [];

if (!is_array($carrinho) || empty($carrinho)) {
    header('Location: carrinho.php');
    exit;
}

// Token de segurança.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$produtoModel = new Produto();

$produtos = [];
$total = 0;

foreach ($carrinho as $produtoId => $quantidade) {

    $produto = $produtoModel->buscarPorId((int) $produtoId);

    if (!$produto || (int) $produto['ativo'] !== 1) {
        continue;
    }

    $quantidade = (int) $quantidade;

    if ($quantidade < 1 || $quantidade > 50) {
        continue;
    }

    $preco = (float) $produto['preco'];
    $subtotal = $preco * $quantidade;

    $total += $subtotal;

    $produtos[] = [
        'nome' => $produto['nome'],
        'preco' => $preco,
        'quantidade' => $quantidade,
        'subtotal' => $subtotal
    ];
}

if (empty($produtos)) {
    header('Location: carrinho.php');
    exit;
}

// Mensagens de erro.
$erro = $_GET['erro'] ?? '';

$mensagensErro = [
    'pagamento' => 'Selecione uma forma de pagamento válida.',
    'dados' => 'Confira o telefone e o CPF informados.',
    'pedido' => 'Não foi possível registrar seu pedido. Tente novamente.'
];

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Finalizar pedido | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/cliente/finalizar_pedido.css">

</head>

<body>

    <header class="cabecalho">

        <a href="index.php" class="logo">
            Tia Cantina
        </a>

        <nav>
            <a href="index.php">Início</a>
            <a href="cardapio.php">Cardápio</a>
            <a href="carrinho.php">Carrinho</a>
            <a href="pedidos.php">Meus pedidos</a>
            <a href="../logout.php" class="sair">Sair</a>
        </nav>

    </header>

    <main class="conteudo">

        <section class="boas-vindas">

            <h1>Finalizar pedido</h1>

            <p>
                Confira seus dados e escolha como deseja realizar o pagamento.
            </p>

        </section>

        <?php if (isset($mensagensErro[$erro])): ?>

        <div class="mensagem-erro" role="alert">
            <?= Security::escapar($mensagensErro[$erro]) ?>
        </div>

        <?php endif; ?>

        <div class="area-finalizacao">

            <div class="coluna-finalizacao">

                <!-- FORMULÁRIO ÚNICO DA FINALIZAÇÃO -->

                <form action="confirmar_pedido.php" method="POST" id="form-pagamento">

                    <input type="hidden" name="csrf_token" value="<?= Security::escapar($_SESSION['csrf_token']) ?>">

                    <!-- DADOS DO CLIENTE -->

                    <section class="cartao-finalizacao">

                        <h2>Dados do cliente</h2>

                        <p class="descricao-secao">
                            Confira suas informações e preencha os campos abaixo.
                        </p>

                        <div class="dados-cliente">

                            <div class="campo-dado">

                                <label for="nome">Nome</label>

                                <input type="text" id="nome" value="<?= Security::escapar($usuario['nome'] ?? '') ?>"
                                    readonly>

                            </div>

                            <div class="campo-dado">

                                <label for="email">E-mail</label>

                                <input type="email" id="email" value="<?= Security::escapar($usuario['email'] ?? '') ?>"
                                    readonly>

                            </div>

                            <div class="campo-dado">

                                <label for="telefone">Telefone</label>

                                <input type="tel" id="telefone" name="telefone" placeholder="Digite seu telefone"
                                    maxlength="15" autocomplete="tel" required>

                            </div>

                            <div class="campo-dado">

                                <label for="cpf">CPF</label>

                                <input type="text" id="cpf" name="cpf" placeholder="000.000.000-00" maxlength="14"
                                    autocomplete="off" required>

                            </div>

                        </div>

                        <p class="aviso-dados">
                            Esses dados são utilizados para identificação do cliente.
                        </p>

                    </section>

                    <!-- FORMA DE PAGAMENTO -->

                    <section class="cartao-finalizacao">

                        <h2>Forma de pagamento</h2>

                        <p class="descricao-secao">
                            Escolha uma das opções disponíveis.
                        </p>

                        <div class="opcoes-pagamento">

                            <label class="opcao-pagamento">

                                <input type="radio" name="metodo_pagamento" value="pix" required>

                                <span class="icone-pagamento">✦</span>

                                <span class="texto-pagamento">
                                    <strong>Pix</strong>
                                    <small>Pagamento simulado por Pix</small>
                                </span>

                            </label>

                            <label class="opcao-pagamento">

                                <input type="radio" name="metodo_pagamento" value="cartao" required>

                                <span class="icone-pagamento">▣</span>

                                <span class="texto-pagamento">
                                    <strong>Cartão</strong>
                                    <small>Crédito ou débito — simulação</small>
                                </span>

                            </label>

                            <label class="opcao-pagamento">

                                <input type="radio" name="metodo_pagamento" value="dinheiro" required>

                                <span class="icone-pagamento">R$</span>

                                <span class="texto-pagamento">
                                    <strong>Dinheiro</strong>
                                    <small>Pagamento na retirada — simulação</small>
                                </span>

                            </label>

                        </div>

                        <div class="aviso-simulacao">

                            <strong>Pagamento demonstrativo</strong>

                            <p>
                                Este sistema está em fase de demonstração.
                                Nenhum pagamento real será realizado e nenhuma
                                cobrança será efetuada.
                            </p>

                        </div>

                        <button type="submit" class="botao-confirmar">
                            Confirmar pedido
                        </button>

                    </section>

                </form>

            </div>

            <!-- RESUMO DO PEDIDO -->

            <aside class="resumo-pedido">

                <h2>Resumo do pedido</h2>

                <?php foreach ($produtos as $produto): ?>

                <div class="produto-resumo">

                    <div class="informacoes-resumo">

                        <strong>
                            <?= Security::escapar($produto['nome']) ?>
                        </strong>

                        <span>
                            <?= $produto['quantidade'] ?> unidade(s)
                        </span>

                    </div>

                    <strong class="valor-produto">
                        R$ <?= number_format(
                                $produto['subtotal'],
                                2,
                                ',',
                                '.'
                            ) ?>
                    </strong>

                </div>

                <?php endforeach; ?>

                <div class="linha-resumo">

                    <span>Quantidade de produtos</span>

                    <strong>
                        <?= array_sum(array_column($produtos, 'quantidade')) ?>
                    </strong>

                </div>

                <div class="linha-resumo">

                    <span>Subtotal</span>

                    <strong>
                        R$ <?= number_format($total, 2, ',', '.') ?>
                    </strong>

                </div>

                <div class="linha-total">

                    <span>Total</span>

                    <strong>
                        R$ <?= number_format($total, 2, ',', '.') ?>
                    </strong>

                </div>

                <a href="carrinho.php" class="botao-voltar">
                    Voltar ao carrinho
                </a>

            </aside>

        </div>

    </main>

    <footer>

        <p>
            Tia Cantina — Mais praticidade para o seu intervalo!
        </p>

    </footer>

</body>

</html>