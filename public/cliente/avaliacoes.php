<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Pedido.php';
require_once __DIR__ . '/../../app/models/Avaliacao.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pedidoModel = new Pedido();
$avaliacaoModel = new Avaliacao();

$erro = '';
$sucesso = '';

$pedidoId = filter_input(INPUT_GET, 'pedido_id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pedidoId = filter_input(INPUT_POST, 'pedido_id', FILTER_VALIDATE_INT);
}

if (!$pedidoId || $pedidoId <= 0) {
    http_response_code(400);
    exit('Pedido inválido.');
}

// Buscar o pedido.
$pedido = $pedidoModel->buscarPorId((int) $pedidoId);

// Verificar se o pedido existe e pertence ao cliente.
if (
    !$pedido ||
    (int) $pedido['usuario_id'] !== (int) $usuario['id']
) {
    http_response_code(403);
    exit('Pedido não encontrado ou acesso não autorizado.');
}

// Somente pedidos entregues podem ser avaliados.
if ($pedido['status'] !== 'entregue') {
    http_response_code(403);
    exit('Somente pedidos entregues podem ser avaliados.');
}

// Verificar se já existe uma avaliação.
$avaliacaoExistente = $avaliacaoModel->buscarPorPedidoEUsuario(
    (int) $pedidoId,
    (int) $usuario['id']
);

// Processar o formulário.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        Security::exigirPost();
        Security::validarToken();

        if ($avaliacaoExistente) {
            throw new RuntimeException('Este pedido já possui uma avaliação.');
        }

        $nota = filter_input(INPUT_POST, 'nota', FILTER_VALIDATE_INT);
        $comentario = trim($_POST['comentario'] ?? '');

        if (!$nota || $nota < 1 || $nota > 5) {
            throw new InvalidArgumentException('Selecione uma nota de 1 a 5 estrelas.');
        }

        $avaliacaoModel->cadastrar([
            'usuario_id' => (int) $usuario['id'],
            'pedido_id' => (int) $pedidoId,
            'nota' => $nota,
            'comentario' => $comentario
        ]);

        header(
            'Location: avaliacoes.php?pedido_id=' . (int) $pedidoId . '&sucesso=1'
        );

        exit;

    } catch (InvalidArgumentException | RuntimeException $e) {

        $erro = $e->getMessage();

    } catch (Throwable $e) {

        error_log($e->getMessage());

        $erro = 'Não foi possível registrar sua avaliação. Tente novamente.';
    }
}

// Mensagem após o cadastro.
if (isset($_GET['sucesso']) && $_GET['sucesso'] === '1') {
    $sucesso = 'Avaliação enviada com sucesso! Ela será analisada pelo administrador.';
}

$avaliacaoExistente = $avaliacaoModel->buscarPorPedidoEUsuario(
    (int) $pedidoId,
    (int) $usuario['id']
);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Avaliar pedido - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="/assets/css/cliente/avaliacoes.css">

</head>

<body>

    <main class="pagina-avaliacoes">

        <header class="avaliacoes-cabecalho">

            <h1>Avalie seu pedido</h1>

            <p>
                Sua opinião é importante para melhorarmos a Tia Cantina!
            </p>

        </header>

        <section class="avaliacao-card">

            <h2>
                Pedido #<?= (int) $pedido['id'] ?>
            </h2>

            <p>
                Código de retirada:
                <strong>
                    <?= Security::escapar($pedido['codigo_retirada']) ?>
                </strong>
            </p>

            <?php if ($sucesso): ?>

            <div class="mensagem-sucesso">
                <?= Security::escapar($sucesso) ?>
            </div>

            <?php elseif ($avaliacaoExistente): ?>

            <div class="mensagem-avaliacao">
                Você já enviou uma avaliação para este pedido.

                <p>
                    Status:
                    <strong>
                        <?= Security::escapar($avaliacaoExistente['status']) ?>
                    </strong>
                </p>
            </div>

            <?php else: ?>

            <?php if ($erro): ?>

            <div class="mensagem-erro">
                <?= Security::escapar($erro) ?>
            </div>

            <?php endif; ?>

            <form method="POST" action="avaliacoes.php?pedido_id=<?= (int) $pedidoId ?>">

                <input type="hidden" name="csrf_token" value="<?= Security::escapar(Security::gerarToken()) ?>">

                <input type="hidden" name="pedido_id" value="<?= (int) $pedidoId ?>">

                <div class="campo-avaliacao">

                    <label>Como você avalia sua experiência?</label>

                    <div class="estrelas">

                        <?php for ($i = 5; $i >= 1; $i--): ?>

                        <input type="radio" name="nota" id="estrela<?= $i ?>" value="<?= $i ?>" required>

                        <label for="estrela<?= $i ?>" title="<?= $i ?> estrelas">
                            ★
                        </label>

                        <?php endfor; ?>

                    </div>

                </div>

                <div class="campo-avaliacao">

                    <label for="comentario">
                        Deixe um comentário (opcional)
                    </label>

                    <textarea name="comentario" id="comentario" maxlength="500" rows="5"
                        placeholder="Conte como foi sua experiência..."></textarea>

                    <small>Máximo de 500 caracteres.</small>

                </div>

                <button type="submit" class="botao-enviar-avaliacao">
                    Enviar avaliação
                </button>

            </form>

            <?php endif; ?>

        </section>

        <div class="voltar-pedidos">

            <a href="pedidos.php">
                Voltar para meus pedidos
            </a>

        </div>

    </main>

</body>

</html>