<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';
require_once __DIR__ . '/../../app/models/Produto.php';
require_once __DIR__ . '/../../app/models/Categoria.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$produtoModel = new Produto();
$categoriaModel = new Categoria();

$produtos = $produtoModel->listarTodos();
$categorias = $categoriaModel->listarAtivas();

$mensagem = '';
$erro = '';

if (empty($_SESSION['csrf_produtos'])) {
    $_SESSION['csrf_produtos'] = bin2hex(random_bytes(32));
}

function escapar(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function salvarImagem(array $arquivo): ?string
{
    if ($arquivo['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($arquivo['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Não foi possível enviar a imagem.');
    }

    if ($arquivo['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('A imagem deve ter no máximo 3 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($arquivo['tmp_name']);

    $tiposPermitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($tiposPermitidos[$mime])) {
        throw new RuntimeException('Formato inválido. Use JPG, PNG ou WEBP.');
    }

    if (getimagesize($arquivo['tmp_name']) === false) {
        throw new RuntimeException('O arquivo enviado não é uma imagem válida.');
    }

    $nomeArquivo = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$mime];

    $pasta = __DIR__ . '/../uploads/';

    if (!is_dir($pasta) && !mkdir($pasta, 0755, true)) {
        throw new RuntimeException('Não foi possível acessar a pasta de imagens.');
    }

    if (!move_uploaded_file($arquivo['tmp_name'], $pasta . $nomeArquivo)) {
        throw new RuntimeException('Não foi possível salvar a imagem.');
    }

    return $nomeArquivo;
}

function removerImagem(?string $nomeArquivo): void
{
    if (!$nomeArquivo) {
        return;
    }

    $nomeArquivo = basename($nomeArquivo);
    $caminho = __DIR__ . '/../uploads/' . $nomeArquivo;

    if (is_file($caminho)) {
        unlink($caminho);
    }
}

/* =====================================
   PROCESSAMENTO DO FORMULÁRIO
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_produtos'], $_POST['csrf_token'])
        ) {
            throw new RuntimeException(
                'Sessão inválida. Atualize a página e tente novamente.'
            );
        }

        $acao = $_POST['acao'] ?? '';

        /* CADASTRAR OU EDITAR */

        if ($acao === 'salvar') {

            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');

            $categoriaId = filter_input(
                INPUT_POST,
                'categoria_id',
                FILTER_VALIDATE_INT
            );

            $precoTexto = str_replace(
                ',',
                '.',
                trim($_POST['preco'] ?? '')
            );

            $estoqueMinimo = filter_input(
                INPUT_POST,
                'estoque_minimo',
                FILTER_VALIDATE_INT
            );

            if ($nome === '' || mb_strlen($nome) > 120) {
                throw new RuntimeException(
                    'Informe um nome válido para o produto.'
                );
            }

            if (
                !$categoriaId ||
                $estoqueMinimo === false ||
                $estoqueMinimo === null ||
                $estoqueMinimo < 0
            ) {
                throw new RuntimeException(
                    'Confira a categoria e o estoque mínimo.'
                );
            }

            if (
                !is_numeric($precoTexto) ||
                (float) $precoTexto <= 0 ||
                (float) $precoTexto > 99999999.99
            ) {
                throw new RuntimeException('Informe um preço válido.');
            }

            $categoriaValida = false;

            foreach ($categorias as $categoria) {
                if ((int) $categoria['id'] === (int) $categoriaId) {
                    $categoriaValida = true;
                    break;
                }
            }

            if (!$categoriaValida) {
                throw new RuntimeException('Selecione uma categoria válida.');
            }

            $produtoExistente = null;

            if ($id) {
                $produtoExistente = $produtoModel->buscarPorId($id);

                if (!$produtoExistente) {
                    throw new RuntimeException('Produto não encontrado.');
                }
            }

            $imagemNova = null;

            if (isset($_FILES['imagem'])) {
                $imagemNova = salvarImagem($_FILES['imagem']);
            }

            $dados = [
                'nome' => $nome,
                'descricao' => $descricao,
                'categoria_id' => $categoriaId,
                'preco' => (float) $precoTexto,
                'estoque_minimo' => $estoqueMinimo,
                'imagem' => $imagemNova ?? ($produtoExistente['imagem'] ?? null)
            ];

            if ($produtoExistente) {

                $produtoModel->atualizar($id, $dados);

                if ($imagemNova) {
                    removerImagem($produtoExistente['imagem'] ?? null);
                }

                header('Location: produtos.php?sucesso=editado');
                exit;
            }

            try {
                $produtoModel->cadastrar($dados);
            } catch (Throwable $e) {
                removerImagem($imagemNova);
                throw $e;
            }

            header('Location: produtos.php?sucesso=cadastrado');
            exit;
        }

        /* ALTERAR STATUS */

        if ($acao === 'status') {

            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $ativo = filter_input(INPUT_POST, 'ativo', FILTER_VALIDATE_INT);

            if (!$id || !in_array($ativo, [0, 1], true)) {
                throw new RuntimeException(
                    'Dados inválidos para alterar o status.'
                );
            }

            if (!$produtoModel->buscarPorId($id)) {
                throw new RuntimeException('Produto não encontrado.');
            }

            $produtoModel->alterarStatus($id, $ativo);

            header('Location: produtos.php?sucesso=status');
            exit;
        }

        throw new RuntimeException('Ação não reconhecida.');

    } catch (Throwable $e) {

        $erro = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Ocorreu um erro ao processar a operação.';

        if (!($e instanceof RuntimeException)) {
            error_log($e->getMessage());
        }
    }
}

/* =====================================
   MENSAGENS
===================================== */

if (isset($_GET['sucesso'])) {

    $mensagens = [
        'cadastrado' => 'Produto cadastrado com sucesso!',
        'editado' => 'Produto atualizado com sucesso!',
        'status' => 'Status do produto alterado com sucesso!'
    ];

    $mensagem = $mensagens[$_GET['sucesso']] ?? '';
}

/* =====================================
   PRODUTO EM EDIÇÃO
===================================== */

$produtoEdicao = null;

if (isset($_GET['editar'])) {

    $idEdicao = filter_input(
        INPUT_GET,
        'editar',
        FILTER_VALIDATE_INT
    );

    if ($idEdicao) {
        $produtoEdicao = $produtoModel->buscarPorId($idEdicao);
    }
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gerenciar produtos | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">
    <link rel="stylesheet" href="../assets/css/administrador/produtos.css">

</head>

<body>

    <main class="admin-container">

        <!-- CABEÇALHO -->

        <header class="admin-header">

            <div>
                <h1>Gerenciar produtos</h1>
                <p>Cadastre, consulte e atualize os produtos da cantina.</p>
            </div>

            <a href="index.php" class="botao-voltar-padrao">
                Voltar ao painel
            </a>

        </header>

        <!-- MENSAGENS -->

        <?php if ($mensagem): ?>

        <div class="mensagem sucesso">
            <?= escapar($mensagem) ?>
        </div>

        <?php endif; ?>

        <?php if ($erro): ?>

        <div class="mensagem erro">
            <?= escapar($erro) ?>
        </div>

        <?php endif; ?>

        <!-- FORMULÁRIO -->

        <section class="admin-card">

            <h2>
                <?= $produtoEdicao
                    ? 'Editar produto'
                    : 'Cadastrar novo produto' ?>
            </h2>

            <form method="POST" action="produtos.php<?= $produtoEdicao
                    ? '?editar=' . (int) $produtoEdicao['id']
                    : '' ?>" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token" value="<?= escapar($_SESSION['csrf_produtos']) ?>">

                <input type="hidden" name="acao" value="salvar">

                <?php if ($produtoEdicao): ?>

                <input type="hidden" name="id" value="<?= (int) $produtoEdicao['id'] ?>">

                <?php endif; ?>

                <div class="form-grid">

                    <div class="form-group">

                        <label for="nome">Nome do produto</label>

                        <input type="text" id="nome" name="nome" maxlength="120" required
                            value="<?= escapar($produtoEdicao['nome'] ?? '') ?>">

                    </div>

                    <div class="form-group">

                        <label for="categoria_id">Categoria</label>

                        <select id="categoria_id" name="categoria_id" required>

                            <option value="">Selecione uma categoria</option>

                            <?php foreach ($categorias as $categoria): ?>

                            <option value="<?= (int) $categoria['id'] ?>" <?= isset($produtoEdicao['categoria_id']) &&
                                    (int) $produtoEdicao['categoria_id'] ===
                                    (int) $categoria['id']
                                        ? 'selected'
                                        : '' ?>>
                                <?= escapar($categoria['nome']) ?>
                            </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="preco">Preço (R$)</label>

                        <input type="number" id="preco" name="preco" min="0.01" step="0.01" required
                            value="<?= escapar($produtoEdicao['preco'] ?? '') ?>">

                    </div>

                    <div class="form-group">

                        <label for="estoque_minimo">Estoque mínimo</label>

                        <input type="number" id="estoque_minimo" name="estoque_minimo" min="0" required
                            value="<?= escapar($produtoEdicao['estoque_minimo'] ?? 0) ?>">

                    </div>

                    <div class="form-group form-full">

                        <label for="descricao">Descrição</label>

                        <textarea id="descricao" name="descricao"
                            rows="3"><?= escapar($produtoEdicao['descricao'] ?? '') ?></textarea>

                    </div>

                    <div class="form-group form-full">

                        <label for="imagem">Foto do produto</label>

                        <input type="file" id="imagem" name="imagem" accept="image/jpeg,image/png,image/webp">

                        <small>
                            Formatos permitidos: JPG, PNG e WEBP.
                            Máximo de 3 MB.
                        </small>

                        <?php if (!empty($produtoEdicao['imagem'])): ?>

                        <p>Imagem atual:</p>

                        <img src="../uploads/<?= rawurlencode($produtoEdicao['imagem']) ?>"
                            alt="Imagem atual do produto" class="imagem-atual">

                        <?php endif; ?>

                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit" class="botao-padrao btn-principal">
                        <?= $produtoEdicao
                            ? 'Salvar alterações'
                            : 'Cadastrar produto' ?>
                    </button>

                    <?php if ($produtoEdicao): ?>

                    <a href="produtos.php" class="botao-voltar-padrao">
                        Cancelar edição
                    </a>

                    <?php endif; ?>

                </div>

            </form>

        </section>

        <!-- TABELA DE PRODUTOS -->

        <section class="admin-card">

            <h2>Produtos cadastrados</h2>

            <div class="tabela-container">

                <table class="tabela-admin">

                    <thead>

                        <tr>
                            <th>Produto</th>
                            <th>Categoria</th>
                            <th>Preço</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($produtos)): ?>

                        <tr>
                            <td colspan="5">
                                Nenhum produto cadastrado.
                            </td>
                        </tr>

                        <?php else: ?>

                        <?php foreach ($produtos as $produto): ?>

                        <tr>

                            <td>

                                <div class="produto-identificacao">

                                    <?php if (!empty($produto['imagem'])): ?>

                                    <img src="../uploads/<?= rawurlencode($produto['imagem']) ?>"
                                        alt="<?= escapar($produto['nome']) ?>">

                                    <?php endif; ?>

                                    <span>
                                        <?= escapar($produto['nome']) ?>
                                    </span>

                                </div>

                            </td>

                            <td>
                                <?= escapar($produto['categoria'] ?? 'Sem categoria') ?>
                            </td>

                            <td>
                                R$ <?= number_format(
                                            (float) $produto['preco'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?>
                            </td>

                            <td>

                                <?php if ((int) $produto['ativo'] === 1): ?>

                                <span class="status ativo">Ativo</span>

                                <?php else: ?>

                                <span class="status inativo">Inativo</span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="acoes-produto">

                                    <a class="btn-editar" href="produtos.php?editar=<?= (int) $produto['id'] ?>">
                                        Editar
                                    </a>

                                    <form method="POST" action="produtos.php">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= escapar($_SESSION['csrf_produtos']) ?>">

                                        <input type="hidden" name="acao" value="status">

                                        <input type="hidden" name="id" value="<?= (int) $produto['id'] ?>">

                                        <input type="hidden" name="ativo"
                                            value="<?= (int) $produto['ativo'] === 1 ? 0 : 1 ?>">

                                        <button type="submit" class="btn-status"
                                            onclick="return confirm('Deseja alterar o status deste produto?')">
                                            <?= (int) $produto['ativo'] === 1
                                                        ? 'Desativar'
                                                        : 'Ativar' ?>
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