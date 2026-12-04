<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Avaliacao.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$avaliacaoModel = new Avaliacao();

$mensagem = '';
$erro = '';

// Processa aprovação ou rejeição.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::exigirPost();

    if (!Security::validarToken()) {
        http_response_code(403);
        exit('Token de segurança inválido.');
    }

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $acao = $_POST['acao'] ?? '';

    try {

        if (!$id || $id <= 0) {
            throw new InvalidArgumentException('Avaliação inválida.');
        }

        if ($acao === 'aprovar') {
            $avaliacaoModel->moderar($id, 'aprovada');
            $_SESSION['mensagem_avaliacoes'] = 'Avaliação aprovada com sucesso!';

        } elseif ($acao === 'rejeitar') {
            $avaliacaoModel->moderar($id, 'rejeitada');
            $_SESSION['mensagem_avaliacoes'] = 'Avaliação rejeitada com sucesso!';

        } else {
            throw new InvalidArgumentException('Ação inválida.');
        }

        header('Location: avaliacoes.php');
        exit;

    } catch (InvalidArgumentException | RuntimeException $e) {

        $erro = $e->getMessage();

    } catch (Throwable $e) {

        error_log($e->getMessage());
        $erro = 'Não foi possível atualizar a avaliação.';
    }
}

// Recupera mensagem após a ação.
if (isset($_SESSION['mensagem_avaliacoes'])) {
    $mensagem = $_SESSION['mensagem_avaliacoes'];
    unset($_SESSION['mensagem_avaliacoes']);
}

// Consulta as avaliações.
$pendentes = $avaliacaoModel->listarPendentes();
$aprovadas = $avaliacaoModel->listarAprovadas();
$rejeitadas = $avaliacaoModel->listarRejeitadas();

$token = Security::gerarToken();

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Moderação de Avaliações | Tia Cantina</title>


    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/avaliacoes_admin.css">
</head>

<body>

    <main class="admin-container">

        <header class="admin-header">

            <div>

                <h1>Gerenciamento de avaliações</h1>

                <p>
                    Consulte as avaliações feitas pelos clientes.
                </p>

            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>

        <div class="container">

            <?php if ($mensagem !== ''): ?>
            <div class="mensagem-sucesso">
                <?= Security::escapar($mensagem) ?>
            </div>
            <?php endif; ?>

            <?php if ($erro !== ''): ?>
            <div class="mensagem-erro">
                <?= Security::escapar($erro) ?>
            </div>
            <?php endif; ?>

            <!-- AVALIAÇÕES PENDENTES -->

            <section class="secao-avaliacoes">

                <h2>
                    Avaliações pendentes
                    (<?= count($pendentes) ?>)
                </h2>

                <?php if (empty($pendentes)): ?>

                <p class="sem-avaliacoes">
                    Não existem avaliações pendentes.
                </p>

                <?php else: ?>

                <div class="lista-avaliacoes-admin">

                    <?php foreach ($pendentes as $avaliacao): ?>

                    <article class="card-avaliacao-admin">

                        <h3>
                            <?= Security::escapar($avaliacao['cliente']) ?>
                        </h3>

                        <p class="estrelas-admin">
                            <?= str_repeat('★', (int) $avaliacao['nota']) ?>
                            <?= str_repeat('☆', max(0, 5 - (int) $avaliacao['nota'])) ?>
                        </p>

                        <p class="comentario-admin">
                            <?= $avaliacao['comentario']
                                    ? nl2br(Security::escapar($avaliacao['comentario']))
                                    : 'Avaliação sem comentário.' ?>
                        </p>

                        <span class="data-admin">
                            Enviada em:
                            <?= date('d/m/Y H:i', strtotime($avaliacao['criado_em'])) ?>
                        </span>

                        <span class="status-pendente">
                            Pendente
                        </span>

                        <div class="acoes-avaliacao">

                            <form method="POST" action="avaliacoes.php">

                                <input type="hidden" name="csrf_token" value="<?= Security::escapar($token) ?>">

                                <input type="hidden" name="id" value="<?= (int) $avaliacao['id'] ?>">

                                <button type="submit" name="acao" value="aprovar" class="botao-aprovar">
                                    Aprovar
                                </button>

                                <button type="submit" name="acao" value="rejeitar" class="botao-rejeitar">
                                    Rejeitar
                                </button>

                            </form>

                        </div>

                    </article>

                    <?php endforeach; ?>

                </div>

                <?php endif; ?>

            </section>

            <!-- AVALIAÇÕES APROVADAS -->

            <section class="secao-avaliacoes">

                <h2>
                    Avaliações aprovadas
                    (<?= count($aprovadas) ?>)
                </h2>

                <?php if (empty($aprovadas)): ?>

                <p class="sem-avaliacoes">
                    Ainda não existem avaliações aprovadas.
                </p>

                <?php else: ?>

                <div class="lista-avaliacoes-admin">

                    <?php foreach ($aprovadas as $avaliacao): ?>

                    <article class="card-avaliacao-admin">

                        <h3>
                            <?= Security::escapar($avaliacao['cliente']) ?>
                        </h3>

                        <p class="estrelas-admin">
                            <?= str_repeat('★', (int) $avaliacao['nota']) ?>
                            <?= str_repeat('☆', max(0, 5 - (int) $avaliacao['nota'])) ?>
                        </p>

                        <p class="comentario-admin">
                            <?= $avaliacao['comentario']
                                    ? nl2br(Security::escapar($avaliacao['comentario']))
                                    : 'Avaliação sem comentário.' ?>
                        </p>

                        <span class="data-admin">
                            Enviada em:
                            <?= date('d/m/Y H:i', strtotime($avaliacao['criado_em'])) ?>
                        </span>

                        <span class="status-aprovada">
                            Aprovada
                        </span>

                    </article>

                    <?php endforeach; ?>

                </div>

                <?php endif; ?>

            </section>

            <!-- AVALIAÇÕES REJEITADAS -->

            <section class="secao-avaliacoes">

                <h2>
                    Avaliações rejeitadas
                    (<?= count($rejeitadas) ?>)
                </h2>

                <?php if (empty($rejeitadas)): ?>

                <p class="sem-avaliacoes">
                    Não existem avaliações rejeitadas.
                </p>

                <?php else: ?>

                <div class="lista-avaliacoes-admin">

                    <?php foreach ($rejeitadas as $avaliacao): ?>

                    <article class="card-avaliacao-admin">

                        <h3>
                            <?= Security::escapar($avaliacao['cliente']) ?>
                        </h3>

                        <p class="estrelas-admin">
                            <?= str_repeat('★', (int) $avaliacao['nota']) ?>
                            <?= str_repeat('☆', max(0, 5 - (int) $avaliacao['nota'])) ?>
                        </p>

                        <p class="comentario-admin">
                            <?= $avaliacao['comentario']
                                    ? nl2br(Security::escapar($avaliacao['comentario']))
                                    : 'Avaliação sem comentário.' ?>
                        </p>

                        <span class="data-admin">
                            Enviada em:
                            <?= date('d/m/Y H:i', strtotime($avaliacao['criado_em'])) ?>
                        </span>

                        <span class="status-rejeitada">
                            Rejeitada
                        </span>

                    </article>

                    <?php endforeach; ?>

                </div>

                <?php endif; ?>

            </section>

        </div>

</body>

</html>