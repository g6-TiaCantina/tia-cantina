<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$produtoModel = new Produto();
$estoqueModel = new Estoque();

$produtos = array_filter(
    $produtoModel->listarTodos(),
    fn($produto) => (int) $produto['ativo'] === 1
);

if (empty($_SESSION['csrf_estoque'])) {
    $_SESSION['csrf_estoque'] = bin2hex(random_bytes(32));
}

$mensagem = '';
$tipoMensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (
            empty($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_estoque'], $_POST['csrf_token'])
        ) {
            throw new Exception('Solicitação inválida. Atualize a página.');
        }

        $produtoId = filter_input(INPUT_POST, 'produto_id', FILTER_VALIDATE_INT);
        $quantidade = filter_input(INPUT_POST, 'quantidade', FILTER_VALIDATE_INT);

        $dataEntrada = $_POST['data_entrada'] ?? '';
        $dataValidade = $_POST['data_validade'] ?? '';
        $custo = $_POST['custo_unitario'] ?? '';

        if (!$produtoId || !$quantidade || $quantidade <= 0) {
            throw new Exception('Selecione um produto e informe uma quantidade válida.');
        }

        if (!$produtoModel->buscarPorId($produtoId)) {
            throw new Exception('Produto não encontrado.');
        }

        if (!array_filter($produtos, fn($p) => (int) $p['id'] === $produtoId)) {
            throw new Exception('O produto selecionado não está ativo.');
        }

        $data = DateTime::createFromFormat('!Y-m-d', $dataEntrada);

        if (!$data || $data->format('Y-m-d') !== $dataEntrada) {
            throw new Exception('Informe uma data de entrada válida.');
        }

        if ($dataValidade !== '') {
            $validade = DateTime::createFromFormat('!Y-m-d', $dataValidade);

            if (!$validade || $validade->format('Y-m-d') !== $dataValidade) {
                throw new Exception('Informe uma data de validade válida.');
            }

            if ($dataValidade < $dataEntrada) {
                throw new Exception('A validade não pode ser anterior à entrada.');
            }
        }

        $custo = str_replace(',', '.', $custo);

        if ($custo !== '' && (!is_numeric($custo) || $custo < 0)) {
            throw new Exception('Informe um custo unitário válido.');
        }

        $estoqueModel->cadastrarLote([
            'produto_id' => $produtoId,
            'quantidade' => $quantidade,
            'data_entrada' => $dataEntrada,
            'data_validade' => $dataValidade !== '' ? $dataValidade : null,
            'custo_unitario' => $custo !== '' ? $custo : null,
            'criado_por' => $usuario['id']
        ]);

        $mensagem = 'Entrada de estoque registrada com sucesso!';
        $tipoMensagem = 'sucesso';

    } catch (Throwable $erro) {

        $mensagem = $erro->getMessage();
        $tipoMensagem = 'erro';
    }
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Entrada de estoque | Tia Cantina</title>


    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">

</head>

<body>

    <main class="admin-container">

        <header class="admin-header">
            <div>
                <h1>Entrada de estoque</h1>
                <p>Registre os produtos recebidos pela cantina.</p>
            </div>

            <a href="estoque.php" class="botao-voltar-padrao">
                Voltar
            </a>
        </header>

        <section class="admin-card">

            <?php if ($mensagem): ?>
            <div class="mensagem <?= htmlspecialchars($tipoMensagem) ?>">
                <?= htmlspecialchars($mensagem) ?>
            </div>
            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_estoque']) ?>">

                <div class="form-grid">

                    <div class="form-group">
                        <label for="produto_id">Produto</label>

                        <select name="produto_id" id="produto_id" required>
                            <option value="">Selecione um produto</option>

                            <?php foreach ($produtos as $produto): ?>
                            <option value="<?= (int) $produto['id'] ?>"
                                <?= (string) ($_POST['produto_id'] ?? '') === (string) $produto['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($produto['nome']) ?>
                            </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="quantidade">Quantidade recebida</label>

                        <input type="number" name="quantidade" id="quantidade" min="1" step="1"
                            value="<?= htmlspecialchars($_POST['quantidade'] ?? '') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="data_entrada">Data de entrada</label>

                        <input type="date" name="data_entrada" id="data_entrada"
                            value="<?= htmlspecialchars($_POST['data_entrada'] ?? date('Y-m-d')) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="data_validade">Data de validade</label>

                        <input type="date" name="data_validade" id="data_validade"
                            value="<?= htmlspecialchars($_POST['data_validade'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="custo_unitario">Custo unitário (R$)</label>

                        <input type="number" name="custo_unitario" id="custo_unitario" min="0" step="0.01"
                            value="<?= htmlspecialchars($_POST['custo_unitario'] ?? '') ?>">
                    </div>

                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-principal">
                        Registrar entrada
                    </button>
                </div>

            </form>

        </section>

    </main>

</body>

</html>