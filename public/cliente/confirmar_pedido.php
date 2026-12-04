<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Pedido.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

// Aceita somente requisições POST.
Security::exigirPost();

// Valida o token de segurança.
if (!Security::validarToken()) {
    http_response_code(403);
    exit('Solicitação inválida. Atualize a página e tente novamente.');
}

// Verifica a forma de pagamento.
$metodoPagamento = $_POST['metodo_pagamento'] ?? '';

$metodosPermitidos = ['pix', 'cartao', 'dinheiro'];

if (
    !is_string($metodoPagamento) ||
    !in_array($metodoPagamento, $metodosPermitidos, true)
) {
    header('Location: finalizar_pedido.php?erro=pagamento');
    exit;
}

// Recebe telefone e CPF.
$telefone = $_POST['telefone'] ?? '';
$cpf = $_POST['cpf'] ?? '';

if (!is_string($telefone) || !is_string($cpf)) {
    header('Location: finalizar_pedido.php?erro=dados');
    exit;
}

// Remove espaços e caracteres especiais.
$telefone = preg_replace('/\D/', '', $telefone);
$cpf = preg_replace('/\D/', '', $cpf);

// Valida o telefone.
if (
    strlen($telefone) < 10 ||
    strlen($telefone) > 11
) {
    header('Location: finalizar_pedido.php?erro=dados');
    exit;
}

// Valida o formato do CPF.
if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
    header('Location: finalizar_pedido.php?erro=dados');
    exit;
}

// Verifica os dígitos verificadores do CPF.
function cpfValido(string $cpf): bool
{
    for ($i = 9; $i <= 10; $i++) {
        $soma = 0;

        for ($j = 0; $j < $i; $j++) {
            $soma += (int) $cpf[$j] * (($i + 1) - $j);
        }

        $digito = ($soma * 10) % 11;

        if ($digito === 10) {
            $digito = 0;
        }

        if ($digito !== (int) $cpf[$i]) {
            return false;
        }
    }

    return true;
}

if (!cpfValido($cpf)) {
    header('Location: finalizar_pedido.php?erro=dados');
    exit;
}

// Verifica se existe um carrinho.
$carrinho = $_SESSION['carrinho'] ?? [];

if (!is_array($carrinho) || empty($carrinho)) {
    header('Location: carrinho.php');
    exit;
}

try {

    $pedidoModel = new Pedido();

    $resultado = $pedidoModel->criarComCarrinho(
        (int) $usuario['id'],
        $carrinho,
        $metodoPagamento
    );

    // Limpa o carrinho após o registro bem-sucedido.
    $_SESSION['carrinho'] = [];

    // Guarda os dados do pedido para a próxima página.
    $_SESSION['pedido_confirmado'] = [
        'id' => $resultado['pedido_id'],
        'codigo_retirada' => $resultado['codigo_retirada'],
        'total' => $resultado['total']
    ];

    header('Location: pedido_confirmado.php');
    exit;

} catch (Throwable $erro) {

    error_log('Erro ao criar pedido: ' . $erro->getMessage());

    http_response_code(500);

    exit(
        'Erro ao registrar pedido: ' .
        htmlspecialchars(
            $erro->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        )
    );
}