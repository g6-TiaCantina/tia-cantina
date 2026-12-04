<?php

require_once __DIR__ . '/../app/core/Bootstrap.php';
require_once __DIR__ . '/../app/models/Usuario.php';
require_once __DIR__ . '/../app/services/CadastroService.php';

$erro = '';
$nome = '';
$email = '';
$telefone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');

    try {

        // Verifica a proteção CSRF
        if (!Security::validarToken()) {
            throw new RuntimeException(
                'Sua sessão expirou. Atualize a página e tente novamente.'
            );
        }

        $senha = $_POST['senha'] ?? '';
        $confirmarSenha = $_POST['confirmar_senha'] ?? '';

        // Valida os campos
        if ($nome === '' || $email === '' || $senha === '') {
            throw new InvalidArgumentException(
                'Preencha todos os campos obrigatórios.'
            );
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Informe um e-mail válido.'
            );
        }

        if ($senha !== $confirmarSenha) {
            throw new InvalidArgumentException(
                'As senhas não coincidem.'
            );
        }

        // Cria o cadastro
        $cadastro = new CadastroService();

        $cadastro->cadastrarCliente([
            'nome' => $nome,
            'email' => $email,
            'telefone' => $telefone,
            'senha' => $senha
        ]);

        // Redireciona após o cadastro
        header('Location: login.php?cadastro=sucesso');
        exit;

    } catch (InvalidArgumentException | RuntimeException $e) {

        $erro = $e->getMessage();

    } catch (PDOException $e) {

        // Registra o erro técnico sem exibi-lo ao usuário
        error_log($e->getMessage());

        $erro = 'Não foi possível concluir o cadastro. Verifique os dados e tente novamente.';

    } catch (Throwable $e) {

        error_log($e->getMessage());

        $erro = 'Ocorreu um erro inesperado. Tente novamente.';
    }
}

$token = Security::gerarToken();

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Criar conta | Tia Cantina</title>

    <link rel="stylesheet" href="assets/css/cadastro.css">
    <script src="assets/js/cadastro.js" defer></script>
</head>

<body>

    <main class="pagina-cadastro">

        <section class="cartao-cadastro">

            <div class="cabecalho-cadastro">

                <h1>Tia Cantina</h1>



            </div>

            <div class="conteudo-cadastro">

                <div id="mensagemErro" class="mensagem erro" role="alert" aria-live="assertive"
                    <?= $erro === '' ? 'hidden' : '' ?>>
                    <?= Security::escapar($erro) ?>
                </div>

                <form method="POST" action="cadastro.php" id="formCadastro">

                    <input type="hidden" name="csrf_token" value="<?= Security::escapar($token) ?>">

                    <div class="campo">
                        <label for="nome">Nome completo</label>

                        <input type="text" id="nome" name="nome" placeholder="Digite seu nome completo"
                            value="<?= Security::escapar($nome) ?>" maxlength="120" autocomplete="name" required>
                    </div>

                    <div class="campo">
                        <label for="email">E-mail</label>

                        <input type="email" id="email" name="email" placeholder="exemplo@email.com"
                            value="<?= Security::escapar($email) ?>" maxlength="160" autocomplete="email" required>
                    </div>

                    <div class="campo">
                        <label for="telefone">Telefone</label>

                        <input type="tel" id="telefone" name="telefone" placeholder="(00) 00000-0000"
                            value="<?= Security::escapar($telefone) ?>" maxlength="20" autocomplete="tel">
                    </div>

                    <div class="campo">
                        <label for="senha">Senha</label>

                        <input type="password" id="senha" name="senha" placeholder="Crie uma senha" minlength="8"
                            autocomplete="new-password" required>

                        <small>
                            A senha deve ter pelo menos 8 caracteres, incluindo, uma letra, um número e um
                            caractere especial (@, #, ! ou $).
                        </small>

                    </div>

                    <div class="campo">
                        <label for="confirmar_senha">
                            Confirmar senha
                        </label>

                        <input type="password" id="confirmar_senha" name="confirmar_senha"
                            placeholder="Digite a senha novamente" minlength="8" autocomplete="new-password" required>
                    </div>

                    <button type="submit" class="botao-cadastrar">
                        Criar conta
                    </button>

                </form>

                <p class="link-login">
                    Já possui uma conta?
                    <a href="login.php">Entrar</a>
                </p>

            </div>

        </section>

    </main>

</body>

</html>
