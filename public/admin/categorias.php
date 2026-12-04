<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Categoria.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$categoriaModel = new Categoria();

$erro = '';
$mensagem = '';
$acao = '';

if (empty($_SESSION['csrf_categorias'])) {
    $_SESSION['csrf_categorias'] = bin2hex(random_bytes(32));
}

function escaparCategoria(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

// Processamento dos formulários
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $acao = $_POST['acao'] ?? '';

    try {

        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_categorias'], $_POST['csrf_token'])
        ) {
            throw new RuntimeException('Sessão inválida. Atualize a página.');
        }

        // CADASTRAR OU EDITAR
        if ($acao === 'salvar') {

            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');

            if ($nome === '' || mb_strlen($nome) > 80) {
                throw new RuntimeException('Informe um nome válido de até 80 caracteres.');
            }

            if (mb_strlen($descricao) > 255) {
                throw new RuntimeException('A descrição deve ter no máximo 255 caracteres.');
            }

            if ($id) {

                if (!$categoriaModel->buscarPorId($id)) {
                    throw new RuntimeException('Categoria não encontrada.');
                }

                $categoriaModel->atualizar($id, [
                    'nome' => $nome,
                    'descricao' => $descricao
                ]);

                header('Location: categorias.php?sucesso=editado');
                exit;

            } else {

                $categoriaModel->cadastrar([
                    'nome' => $nome,
                    'descricao' => $descricao
                ]);

                header('Location: categorias.php?sucesso=cadastrado');
                exit;
            }
        }

        // ALTERAR STATUS
        if ($acao === 'status') {

            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $ativa = filter_input(INPUT_POST, 'ativa', FILTER_VALIDATE_INT);

            if (!$id || !in_array($ativa, [0, 1], true)) {
                throw new RuntimeException('Dados inválidos.');
            }

            if (!$categoriaModel->buscarPorId($id)) {
                throw new RuntimeException('Categoria não encontrada.');
            }

            $categoriaModel->alterarStatus($id, $ativa);

            header('Location: categorias.php?sucesso=status');
            exit;
        }

        // EXCLUIR CATEGORIA
        if ($acao === 'excluir') {

            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

            if (!$id) {
                throw new RuntimeException('Categoria inválida.');
            }

            if (!$categoriaModel->buscarPorId($id)) {
                throw new RuntimeException('Categoria não encontrada.');
            }

            if (!$categoriaModel->excluir($id)) {
                throw new RuntimeException(
                    'Não é possível excluir esta categoria porque ela possui produtos vinculados.'
                );
            }

            header('Location: categorias.php?sucesso=excluido');
            exit;
        }

        throw new RuntimeException('Ação não reconhecida.');

    } catch (PDOException $e) {

        if ($e->getCode() === '23000') {

            if ($acao === 'excluir') {
                $erro = 'Não foi possível excluir a categoria porque existem registros vinculados a ela.';
            } else {
                $erro = 'Já existe uma categoria com esse nome.';
            }

        } else {
            error_log($e->getMessage());
            $erro = 'Não foi possível processar os dados.';
        }

    } catch (Throwable $e) {

        $erro = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Ocorreu um erro inesperado.';

        if (!($e instanceof RuntimeException)) {
            error_log($e->getMessage());
        }
    }
}

// Mensagens de sucesso
$mensagens = [
    'cadastrado' => 'Categoria cadastrada com sucesso!',
    'editado' => 'Categoria atualizada com sucesso!',
    'status' => 'Status alterado com sucesso!',
    'excluido' => 'Categoria excluída com sucesso!'
];

if (isset($_GET['sucesso'])) {
    $mensagem = $mensagens[$_GET['sucesso']] ?? '';
}

// Pesquisa de categorias
$busca = trim($_GET['busca'] ?? '');

if (mb_strlen($busca) > 80) {
    $busca = mb_substr($busca, 0, 80);
}

// Categoria selecionada para edição
$categoriaEdicao = null;

if (isset($_GET['editar'])) {

    $idEdicao = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);

    if ($idEdicao) {
        $categoriaEdicao = $categoriaModel->buscarPorId($idEdicao);
    }
}

// Lista de categorias, com ou sem pesquisa
$categorias = $categoriaModel->listarTodas($busca);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gerenciar categorias | Tia Cantina</title>


    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/categorias.css">

</head>

<body>

    <main class="admin-container">

        <header class="admin-header">
            <div>
                <h1>Gerenciar categorias</h1>
                <p>Organize os produtos da cantina por categorias.</p>
            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>
        </header>

        <?php if ($mensagem): ?>
        <div class="mensagem sucesso">
            <?= escaparCategoria($mensagem) ?>
        </div>
        <?php endif; ?>

        <?php if ($erro): ?>
        <div class="mensagem erro">
            <?= escaparCategoria($erro) ?>
        </div>
        <?php endif; ?>

        <section class="admin-card">

            <h2>
                <?= $categoriaEdicao ? 'Editar categoria' : 'Cadastrar categoria' ?>
            </h2>

            <form method="POST" action="categorias.php">

                <input type="hidden" name="csrf_token" value="<?= escaparCategoria($_SESSION['csrf_categorias']) ?>">

                <input type="hidden" name="acao" value="salvar">

                <?php if ($categoriaEdicao): ?>
                <input type="hidden" name="id" value="<?= (int) $categoriaEdicao['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">

                    <div class="form-group">
                        <label for="nome">Nome da categoria</label>

                        <input type="text" id="nome" name="nome" maxlength="80" required
                            value="<?= escaparCategoria($categoriaEdicao['nome'] ?? '') ?>"
                            placeholder="Ex.: Salgados e lanches">
                    </div>

                    <div class="form-group">
                        <label for="descricao">Descrição</label>

                        <input type="text" id="descricao" name="descricao" maxlength="255"
                            value="<?= escaparCategoria($categoriaEdicao['descricao'] ?? '') ?>"
                            placeholder="Descreva a categoria">
                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit" class="btn-principal">
                        <?= $categoriaEdicao ? 'Salvar alterações' : 'Cadastrar categoria' ?>
                    </button>

                    <?php if ($categoriaEdicao): ?>
                    <a href="categorias.php" class="btn-voltar">
                        Cancelar
                    </a>
                    <?php endif; ?>

                </div>

            </form>

        </section>

        <section class="admin-card">

            <h2>Categorias cadastradas</h2>

            <!-- PESQUISA -->
            <form method="GET" action="categorias.php" class="form-pesquisa">

                <div class="campo-pesquisa">
                    <label for="busca">Pesquisar categoria</label>

                    <input type="search" id="busca" name="busca" maxlength="80" value="<?= escaparCategoria($busca) ?>"
                        placeholder="Digite o nome da categoria">
                </div>

                <div class="acoes-pesquisa">
                    <button type="submit" class="btn-principal">
                        Pesquisar
                    </button>

                    <?php if ($busca !== ''): ?>
                    <a href="categorias.php" class="btn-voltar">
                        Limpar
                    </a>
                    <?php endif; ?>
                </div>

            </form>

            <div class="tabela-container">

                <table class="tabela-admin">

                    <thead>
                        <tr>
                            <th>Categoria</th>
                            <th>Descrição</th>
                            <th>Produtos</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($categorias)): ?>

                        <tr>
                            <td colspan="5">
                                <?= $busca !== ''
                                        ? 'Nenhuma categoria encontrada para essa pesquisa.'
                                        : 'Nenhuma categoria cadastrada.' ?>
                            </td>
                        </tr>

                        <?php else: ?>

                        <?php foreach ($categorias as $categoria): ?>

                        <tr>

                            <td>
                                <?= escaparCategoria($categoria['nome']) ?>
                            </td>

                            <td>
                                <?= escaparCategoria($categoria['descricao'] ?? '—') ?>
                            </td>

                            <td>
                                <?= (int) $categoria['total_produtos'] ?>
                            </td>

                            <td>
                                <?php if ((int) $categoria['ativa'] === 1): ?>
                                <span class="status ativo">Ativa</span>
                                <?php else: ?>
                                <span class="status inativo">Inativa</span>
                                <?php endif; ?>
                            </td>

                            <td>

                                <div class="acoes-produto">

                                    <a href="categorias.php?editar=<?= (int) $categoria['id'] ?>" class="btn-editar">
                                        Editar
                                    </a>

                                    <form method="POST" action="categorias.php">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= escaparCategoria($_SESSION['csrf_categorias']) ?>">

                                        <input type="hidden" name="acao" value="status">

                                        <input type="hidden" name="id" value="<?= (int) $categoria['id'] ?>">

                                        <input type="hidden" name="ativa"
                                            value="<?= (int) $categoria['ativa'] === 1 ? 0 : 1 ?>">

                                        <button type="submit" class="btn-status">
                                            <?= (int) $categoria['ativa'] === 1
                                                        ? 'Desativar'
                                                        : 'Ativar' ?>
                                        </button>

                                    </form>

                                    <form method="POST" action="categorias.php">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= escaparCategoria($_SESSION['csrf_categorias']) ?>">

                                        <input type="hidden" name="acao" value="excluir">

                                        <input type="hidden" name="id" value="<?= (int) $categoria['id'] ?>">

                                        <button type="submit" class="btn-excluir">
                                            Excluir
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                        <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</body>

</html>