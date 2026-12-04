<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/services/CadastroService.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$pdo = Database::conectar();

$mensagem = '';
$tipoMensagem = '';

/* =====================================
   PROCESSAMENTO DOS FORMULÁRIOS
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    Security::exigirPost();

    if (!Security::validarToken()) {

        $mensagem = 'Token de segurança inválido.';
        $tipoMensagem = 'erro';

    } else {

        $acao = $_POST['acao'] ?? '';

        /* =====================================
           EXCLUIR FUNCIONÁRIO
        ===================================== */

        if ($acao === 'excluir_funcionario') {

            $funcionarioId = filter_input(
                INPUT_POST,
                'funcionario_id',
                FILTER_VALIDATE_INT
            );

            try {

                if (!$funcionarioId || $funcionarioId <= 0) {
                    throw new InvalidArgumentException(
                        'Funcionário inválido.'
                    );
                }

                $stmt = $pdo->prepare(
                    "UPDATE usuarios
                     SET ativo = 0
                     WHERE id = ?
                       AND perfil = 'funcionario'
                       AND ativo = 1"
                );

                $stmt->execute([$funcionarioId]);

                if ($stmt->rowCount() > 0) {

                    $mensagem = 'Funcionário desativado com sucesso!';
                    $tipoMensagem = 'sucesso';

                } else {

                    throw new RuntimeException(
                        'Não foi possível excluir o funcionário. Ele pode já estar inativo.'
                    );
                }

            } catch (InvalidArgumentException | RuntimeException $e) {

                $mensagem = $e->getMessage();
                $tipoMensagem = 'erro';

            } catch (Throwable $e) {

                error_log($e->getMessage());

                $mensagem = 'Ocorreu um erro ao excluir o funcionário.';
                $tipoMensagem = 'erro';
            }

        } else {

            /* =====================================
               CADASTRAR FUNCIONÁRIO
            ===================================== */

            $nome = trim($_POST['nome'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $telefone = trim($_POST['telefone'] ?? '');
            $senha = $_POST['senha'] ?? '';
            $confirmarSenha = $_POST['confirmar_senha'] ?? '';

            try {

                if (
                    $nome === '' ||
                    $email === '' ||
                    $senha === '' ||
                    $confirmarSenha === ''
                ) {
                    throw new InvalidArgumentException(
                        'Preencha todos os campos obrigatórios.'
                    );
                }

                if ($senha !== $confirmarSenha) {
                    throw new InvalidArgumentException(
                        'As senhas não coincidem.'
                    );
                }

                $cadastro = new CadastroService();

                $cadastro->criarUsuarioInterno(
                    [
                        'nome' => $nome,
                        'email' => $email,
                        'telefone' => $telefone,
                        'senha' => $senha,
                        'perfil' => 'funcionario'
                    ],
                    (int) $usuario['id']
                );

                $mensagem = 'Funcionário cadastrado com sucesso!';
                $tipoMensagem = 'sucesso';

            } catch (InvalidArgumentException $e) {

                $mensagem = $e->getMessage();
                $tipoMensagem = 'erro';

            } catch (Throwable $e) {

                error_log($e->getMessage());

                $mensagem = 'Não foi possível cadastrar o funcionário. Tente novamente.';
                $tipoMensagem = 'erro';
            }
        }
    }
}

/* =====================================
   LISTAR FUNCIONÁRIOS
===================================== */

$sql = "SELECT id, nome, email, telefone, ativo, criado_em
        FROM usuarios
        WHERE perfil = 'funcionario'
        ORDER BY nome ASC";

$stmt = $pdo->query($sql);

$funcionarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Funcionários - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/funcionarios.css">

</head>

<body>

    <main class="admin-container">

        <header class="admin-header">

            <div>

                <h1>Gerenciamento de Funcionários</h1>

                <p>
                    Gerencie os funcionários cadastrados no Tia Cantina.
                </p>

            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>

        <?php if ($mensagem !== ''): ?>

        <div class="mensagem <?= $tipoMensagem ?>">

            <?= Security::escapar($mensagem) ?>

        </div>

        <?php endif; ?>

        <!-- =====================================
             FORMULÁRIO DE CADASTRO
        ===================================== -->

        <section class="admin-card">

            <h2>Cadastrar funcionário</h2>

            <form method="POST">

                <input type="hidden" name="csrf_token" value="<?= Security::escapar(Security::gerarToken()) ?>">

                <div class="form-grid">

                    <div class="form-group">

                        <label for="nome">Nome completo *</label>

                        <input type="text" id="nome" name="nome" maxlength="120" required>

                    </div>

                    <div class="form-group">

                        <label for="email">E-mail *</label>

                        <input type="email" id="email" name="email" maxlength="160" required>

                    </div>

                    <div class="form-group">

                        <label for="telefone">Telefone</label>

                        <input type="tel" id="telefone" name="telefone" maxlength="20">

                    </div>

                    <div class="form-group">

                        <label for="senha">Senha *</label>

                        <input type="password" id="senha" name="senha" minlength="8" required>

                        <small>
                            Pelo menos 8 caracteres, incluindo uma letra, um número e um caractere especial (@, #, ! ou
                            $).
                        </small>

                    </div>

                    <div class="form-group">

                        <label for="confirmar_senha">
                            Confirmar senha *
                        </label>

                        <input type="password" id="confirmar_senha" name="confirmar_senha" minlength="8" required>

                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit" class="btn-principal">
                        Cadastrar funcionário
                    </button>

                </div>

            </form>

        </section>

        <!-- =====================================
             LISTAGEM
        ===================================== -->

        <section class="admin-card">

            <h2>Funcionários cadastrados</h2>

            <?php if (empty($funcionarios)): ?>

            <p>Nenhum funcionário cadastrado.</p>

            <?php else: ?>

            <div class="tabela-container">

                <table class="tabela-admin">

                    <thead>

                        <tr>
                            <th>Nome</th>
                            <th>E-mail</th>
                            <th>Telefone</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($funcionarios as $funcionario): ?>

                        <tr>

                            <td>
                                <?= Security::escapar($funcionario['nome']) ?>
                            </td>

                            <td>
                                <?= Security::escapar($funcionario['email']) ?>
                            </td>

                            <td>
                                <?= Security::escapar($funcionario['telefone']) ?>
                            </td>

                            <td>

                                <?php if ($funcionario['ativo']): ?>

                                <span class="status ativo">
                                    Ativo
                                </span>

                                <?php else: ?>

                                <span class="status inativo">
                                    Inativo
                                </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?php if ($funcionario['ativo']): ?>

                                <form method="POST"
                                    onsubmit="return confirm('Tem certeza de que deseja excluir este funcionário?');">

                                    <input type="hidden" name="csrf_token"
                                        value="<?= Security::escapar(Security::gerarToken()) ?>">

                                    <input type="hidden" name="acao" value="excluir_funcionario">

                                    <input type="hidden" name="funcionario_id" value="<?= (int) $funcionario['id'] ?>">

                                    <button type="submit" class="btn-excluir">
                                        Excluir
                                    </button>

                                </form>

                                <?php else: ?>

                                <span>Indisponível</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <?php endif; ?>

        </section>

    </main>

</body>

</html>