<?php

require_once __DIR__ . '/../../app/core/Bootstrap.php';

Auth::exigirLogin();

$usuario = Auth::usuario();

if (!$usuario || $usuario['perfil'] !== 'funcionario') {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Painel do Funcionário - Tia Cantina</title>

    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/funcionario/funcionario.css">

</head>

<body>

    <main class="funcionario-container">

        <!-- CABEÇALHO -->
        <header class="funcionario-header">

            <div class="cabecalho-esquerdo">

                <div class="logo-titulo">

                    <img src="../assets/img/logo.png" alt="Logo Tia Cantina">

                    <div>
                        <h1>Tia Cantina</h1>
                        <p>Área do funcionário</p>
                    </div>

                </div>

            </div>

            <a href="../logout.php" class="botao-sair">Sair</a>

        </header>

        <!-- BOAS-VINDAS -->
        <section class="boas-vindas">

            <h2>
                Bem-vindo(a), <?= Security::escapar($usuario['nome']) ?>!
            </h2>

            <p>
                Gerencie as atividades da cantina por aqui.
            </p>

        </section>

        <!-- GERENCIAMENTO -->
        <section class="gerenciamento">

            <h2>Gerenciamento</h2>

            <div class="gerenciamento-grid">

                <a href="pedidos.php" class="gerenciamento-card">

                    <h3>Pedidos</h3>

                    <p>
                        Consultar pedidos e atualizar o andamento das solicitações.
                    </p>

                </a>

                <a href="preparacao.php" class="gerenciamento-card">

                    <h3>Preparação</h3>

                    <p>
                        Acompanhar os pedidos em preparação e os pedidos prontos.
                    </p>

                </a>

                <a href="pagamentos.php" class="gerenciamento-card">

                    <h3>Pagamentos</h3>

                    <p>
                        Conferir e acompanhar os pagamentos dos pedidos.
                    </p>

                </a>

            </div>

        </section>

    </main>

</body>

</html>