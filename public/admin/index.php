<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'administrador') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Painel Administrativo | Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/administrador/admin.css">

</head>

<body>

    <!-- CABEÇALHO -->

    <header class="cabecalho">

        <div class="cabecalho-esquerdo">

            <img src="../assets/img/logo.png" alt="Logo Tia Cantina" class="logo-imagem">

            <div class="identidade">
                <h1>Tia Cantina</h1>
                <p>Painel administrativo</p>
            </div>

        </div>

        <a href="../logout.php" class="botao-sair">
            Sair
        </a>

    </header>

    <!-- CONTEÚDO PRINCIPAL -->

    <main class="container">

        <!-- BOAS-VINDAS -->

        <section class="boas-vindas">

            <h2>
                Bem-vindo(a),
                <?= htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8') ?>!
            </h2>

            <p>
                Gerencie as atividades da cantina por aqui.
            </p>

        </section>

        <!-- GERENCIAMENTO -->

        <section class="painel">

            <h2>Gerenciamento</h2>

            <div class="grade">

                <a href="produtos.php" class="card">
                    <h3>Produtos</h3>
                    <p>Cadastrar, consultar e editar produtos.</p>
                </a>

                <a href="categorias.php" class="card">
                    <h3>Categorias</h3>
                    <p>Organizar as categorias do cardápio.</p>
                </a>

                <a href="pedidos.php" class="card">
                    <h3>Pedidos</h3>
                    <p>Consultar e acompanhar os pedidos.</p>
                </a>

                <a href="avaliacoes.php" class="card">
                    <h3>Avaliações</h3>
                    <p>Visualizar, aprovar e rejeitar avaliações dos clientes.</p>
                </a>

                <a href="estoque.php" class="card">
                    <h3>Estoque</h3>
                    <p>Consultar produtos e movimentações.</p>
                </a>

                <a href="funcionarios.php" class="card">
                    <h3>Funcionários</h3>
                    <p>Gerenciar os funcionários da cantina.</p>
                </a>

                <a href="relatorios.php" class="card">
                    <h3>Relatórios</h3>
                    <p>Consultar informações e resultados.</p>
                </a>

            </div>

        </section>

    </main>

</body>

</html>