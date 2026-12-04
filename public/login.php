<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Bootstrap.php';

$erro = '';

if (empty($_SESSION['token_login'])) {
    $_SESSION['token_login'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_login'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_login'], $token)
    ) {
        $erro = 'Sessão inválida. Atualize a página e tente novamente.';
    } else {

        $email = $_POST['email'] ?? '';
        $senha = $_POST['senha'] ?? '';

        if (!is_string($email) || !is_string($senha)) {
            $erro = 'Informe um e-mail e uma senha válidos.';
        } else {

            $email = trim($email);

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
                $erro = 'Informe um e-mail e uma senha válidos.';
            } else {
                // Continua aqui o seu bloco try/catch atual.
            }
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($senha) || $senha === '') {
            $erro = 'Informe um e-mail e uma senha válidos.';
        } else {
            try {
                $pdo = Database::conectar();

                $stmt = $pdo->prepare(
                    "SELECT id, nome, email, senha_hash, perfil, ativo
                     FROM usuarios
                     WHERE email = ?
                     LIMIT 1"
                );

                $stmt->execute([$email]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

                if (
                    !$usuario ||
                    (int) $usuario['ativo'] !== 1 ||
                    !password_verify($senha, $usuario['senha_hash'])
                ) {
                    $erro = 'E-mail ou senha incorretos.';
                } else {

                    Auth::login((int) $usuario['id']);

                    unset($_SESSION['token_login']);

                    switch ($usuario['perfil']) {
                        case 'cliente':
                            header('Location: /cliente/index.php');
                            exit;

                        case 'funcionario':
                            header('Location: /funcionario/index.php');
                            exit;

                        case 'administrador':
                            header('Location: /admin/index.php');
                            exit;

                        default:
                            Session::destruir();
                            $erro = 'Perfil de usuário inválido.';
                    }
                }

            } catch (Throwable $e) {
                error_log($e->getMessage());
                $erro = 'Não foi possível realizar o login. Tente novamente.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Entrar | Tia Cantina</title>

    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>

    <main class="login-container">

        <section class="login-card">

            <div class="logo">
                <h1>Tia Cantina</h1>
                <p>Bem-vindo de volta!</p>
            </div>

            <?php if ($erro !== ''): ?>
            <div class="mensagem-erro">
                <?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endif; ?>

            <?php if (isset($_GET['cadastro']) && $_GET['cadastro'] === 'sucesso'): ?>
            <div class="mensagem-sucesso">
                Cadastro realizado com sucesso! Faça seu login.
            </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <input type="hidden" name="token_login"
                    value="<?= htmlspecialchars($_SESSION['token_login'], ENT_QUOTES, 'UTF-8') ?>">

                <label for="email">E-mail</label>

                <input type="email" id="email" name="email" placeholder="Digite seu e-mail" autocomplete="username"
                    required>

                <label for="senha">Senha</label>

                <input type="password" id="senha" name="senha" placeholder="Digite sua senha"
                    autocomplete="current-password" required>

                <button type="submit">Entrar</button>

            </form>

            <p class="cadastro-link">
                Ainda não tem uma conta?
                <a href="cadastro.php">Cadastre-se</a>
            </p>

        </section>

    </main>

</body>

</html>