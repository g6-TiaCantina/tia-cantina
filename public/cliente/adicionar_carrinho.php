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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cardapio.php');
    exit;
}

// Validação CSRF.
$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    exit('Solicitação inválida. Atualize a página e tente novamente.');
}

// Validação dos dados.
$produtoId = filter_input(INPUT_POST, 'produto_id', FILTER_VALIDATE_INT);
$quantidade = filter_input(INPUT_POST, 'quantidade', FILTER_VALIDATE_INT);

if (
    !$produtoId ||
    !$quantidade ||
    $quantidade < 1 ||
    $quantidade > 50
) {
    header('Location: cardapio.php');
    exit;
}

// Instancia os modelos.
$produtoModel = new Produto();
$estoqueModel = new Estoque();

// Busca o produto.
$produto = $produtoModel->buscarPorId($produtoId);

if (!$produto || (int) $produto['ativo'] !== 1) {
    $_SESSION['mensagem_carrinho'] = 'Este produto está indisponível.';
    header('Location: carrinho.php');
    exit;
}

// Inicializa o carrinho.
if (!isset($_SESSION['carrinho']) || !is_array($_SESSION['carrinho'])) {
    $_SESSION['carrinho'] = [];
}

// Consulta o estoque disponível.
$estoqueDisponivel = $estoqueModel->consultarPorProduto($produtoId);

// Quantidade que já está no carrinho.
$quantidadeAtual = (int) ($_SESSION['carrinho'][$produtoId] ?? 0);

// Quantidade total após adicionar.
$novaQuantidade = $quantidadeAtual + $quantidade;

// Verifica se existe estoque suficiente.
if ($estoqueDisponivel <= 0) {
    $_SESSION['mensagem_carrinho'] = 'Este produto está sem estoque.';
    header('Location: carrinho.php');
    exit;
}

if ($novaQuantidade > $estoqueDisponivel) {
    $_SESSION['mensagem_carrinho'] =
        'Estoque insuficiente! Disponível: ' . $estoqueDisponivel . ' unidade(s).';

    header('Location: carrinho.php');
    exit;
}

// Verifica também o limite máximo do carrinho.
if ($novaQuantidade > 50) {
    $_SESSION['mensagem_carrinho'] =
        'Você pode adicionar no máximo 50 unidades por produto.';

    header('Location: carrinho.php');
    exit;
}

// Adiciona o produto.
$_SESSION['carrinho'][$produtoId] = $novaQuantidade;

$_SESSION['mensagem_carrinho'] = 'Produto adicionado ao carrinho com sucesso!';

header('Location: carrinho.php');
exit;