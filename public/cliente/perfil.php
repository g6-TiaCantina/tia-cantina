<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/services/CadastroService.php';

Auth::exigirLogin();

$usuarioLogado = Auth::usuario();

if (!$usuarioLogado || $usuarioLogado['perfil'] !== 'cliente') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$usuarioModel = new Usuario();

$usuario = $usuarioModel->buscarPorId(
    (int) $usuarioLogado['id']
);

if (!$usuario) {
    http_response_code(404);
    exit('Usuário não encontrado.');
}

$mensagem = '';
$tipoMensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::exigirPost();

    if (!Security::validarToken()) {
        http_response_code(403);
        exit('Token de segurança inválido. Atualize a página e tente novamente.');
    }

    $acao = $_POST['acao'] ?? '';

    /* =====================================
       ATUALIZAR DADOS PESSOAIS
    ===================================== */

    if ($acao === 'atualizar_perfil') {

        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');

        if ($nome === '' || $email === '') {

            $mensagem = 'Preencha todos os campos obrigatórios.';
            $tipoMensagem = 'erro';

        } elseif (mb_strlen($nome) < 3) {

            $mensagem = 'O nome deve possuir pelo menos 3 caracteres.';
            $tipoMensagem = 'erro';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $mensagem = 'Informe um e-mail válido.';
            $tipoMensagem = 'erro';

        } else {

            $usuarioExistente = $usuarioModel->buscarPorEmail($email);

            if (
                $usuarioExistente &&
                (int) $usuarioExistente['id'] !== (int) $usuario['id']
            ) {

                $mensagem = 'Este e-mail já está cadastrado em outra conta.';
                $tipoMensagem = 'erro';

            } else {

                $atualizado = $usuarioModel->atualizar(
                    (int) $usuario['id'],
                    [
                        'nome' => $nome,
                        'email' => $email,
                        'telefone' => $telefone
                    ]
                );

                if ($atualizado) {

                    header('Location: perfil.php?sucesso=perfil');
                    exit;

                } else {

                    $mensagem = 'Não foi possível atualizar seus dados.';
                    $tipoMensagem = 'erro';
                }
            }
        }

        $usuario['nome'] = $nome;
        $usuario['email'] = $email;
        $usuario['telefone'] = $telefone;
    }

    /* =====================================
       ALTERAR SENHA
    ===================================== */

    elseif ($acao === 'alterar_senha') {

        $senhaAtual = $_POST['senha_atual'] ?? '';
        $novaSenha = $_POST['nova_senha'] ?? '';
        $confirmarSenha = $_POST['confirmar_senha'] ?? '';

        $dadosComSenha = $usuarioModel->buscarPorEmail(
            $usuario['email']
        );

        if (
            !$dadosComSenha ||
            !password_verify($senhaAtual, $dadosComSenha['senha_hash'])
        ) {

            $mensagem = 'A senha atual está incorreta.';
            $tipoMensagem = 'erro';

        } elseif ($senhaAtual === $novaSenha) {

            $mensagem = 'A nova senha deve ser diferente da senha atual.';
            $tipoMensagem = 'erro';

        } elseif ($novaSenha !== $confirmarSenha) {

            $mensagem = 'A confirmação da nova senha não corresponde.';
            $tipoMensagem = 'erro';

        } else {

            try {

                // Valida a nova senha utilizando o CadastroService.
                $cadastro = new CadastroService();
                $cadastro->validarSenha($novaSenha);

                // Altera a senha no banco de dados.
                $alterada = $usuarioModel->alterarSenha(
                    (int) $usuario['id'],
                    $novaSenha
                );

                if ($alterada) {

                    header('Location: perfil.php?sucesso=senha');
                    exit;

                } else {

                    $mensagem = 'Não foi possível alterar sua senha.';
                    $tipoMensagem = 'erro';
                }

            } catch (InvalidArgumentException $e) {

                $mensagem = $e->getMessage();
                $tipoMensagem = 'erro';

            } catch (Throwable $e) {

                error_log($e->getMessage());

                $mensagem = 'Ocorreu um erro ao alterar sua senha.';
                $tipoMensagem = 'erro';
            }
        }
    }

    else {

        $mensagem = 'Ação inválida.';
        $tipoMensagem = 'erro';
    }
}

/* =====================================
   MENSAGENS DE SUCESSO
===================================== */

if (isset($_GET['sucesso'])) {

    if ($_GET['sucesso'] === 'perfil') {
        $mensagem = 'Seus dados foram atualizados com sucesso!';
        $tipoMensagem = 'sucesso';
    }

    if ($_GET['sucesso'] === 'senha') {
        $mensagem = 'Sua senha foi alterada com sucesso!';
        $tipoMensagem = 'sucesso';
    }
}

$token = Security::gerarToken();

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Meu perfil - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="/assets/css/cliente/meu_perfil.css">

</head>

<body>

    <main class="pagina-perfil">

        <header class="perfil-cabecalho">

            <div class="perfil-icone">👤</div>

            <div>
                <h1>Meu perfil</h1>

                <p>
                    Consulte e atualize suas informações pessoais.
                </p>
            </div>

        </header>

        <?php if ($mensagem !== ''): ?>

        <div class="mensagem <?= Security::escapar($tipoMensagem) ?>">
            <?= Security::escapar($mensagem) ?>
        </div>

        <?php endif; ?>

        <!-- DADOS PESSOAIS -->

        <section class="perfil-card">

            <div class="perfil-card-titulo">
                <h2>Dados pessoais</h2>

                <p>
                    Mantenha seus dados cadastrais atualizados.
                </p>
            </div>

            <form method="POST" action="perfil.php">

                <input type="hidden" name="csrf_token" value="<?= Security::escapar($token) ?>">

                <input type="hidden" name="acao" value="atualizar_perfil">

                <div class="campo-perfil">

                    <label for="nome">Nome completo</label>

                    <input type="text" id="nome" name="nome" value="<?= Security::escapar($usuario['nome']) ?>"
                        minlength="3" maxlength="150" required>

                </div>

                <div class="campo-perfil">

                    <label for="email">E-mail</label>

                    <input type="email" id="email" name="email" value="<?= Security::escapar($usuario['email']) ?>"
                        maxlength="150" required>

                </div>

                <div class="campo-perfil">

                    <label for="telefone">Telefone</label>

                    <input type="tel" id="telefone" name="telefone"
                        value="<?= Security::escapar($usuario['telefone']) ?>" maxlength="20"
                        placeholder="Digite seu telefone">

                </div>

                <button type="submit" class="botao-salvar">
                    Salvar alterações
                </button>

            </form>

        </section>

        <!-- ALTERAÇÃO DE SENHA -->

        <section class="perfil-card">

            <div class="perfil-card-titulo">
                <h2>Segurança</h2>

                <p>
                    Altere sua senha para proteger sua conta.
                </p>
            </div>

            <form method="POST" action="perfil.php">

                <input type="hidden" name="csrf_token" value="<?= Security::escapar($token) ?>">

                <input type="hidden" name="acao" value="alterar_senha">

                <div class="campo-perfil">

                    <label for="senha_atual">Senha atual</label>

                    <input type="password" id="senha_atual" name="senha_atual" autocomplete="current-password" required>

                </div>

                <div class="campo-perfil">

                    <label for="nova_senha">Nova senha</label>

                    <input type="password" id="nova_senha" name="nova_senha" minlength="8" autocomplete="new-password"
                        required>

                    <small>
                        Pelo menos 8 caracteres, incluindo uma letra, um número
                        e um caractere especial (@, #, ! ou $).
                    </small>

                </div>

                <div class="campo-perfil">

                    <label for="confirmar_senha">
                        Confirmar nova senha
                    </label>

                    <input type="password" id="confirmar_senha" name="confirmar_senha" minlength="8"
                        autocomplete="new-password" required>

                </div>

                <button type="submit" class="botao-salvar">
                    Alterar senha
                </button>

            </form>

        </section>

        <div class="perfil-voltar">

            <a href="index.php">
                Voltar ao início
            </a>

        </div>

    </main>

</body>

</html>