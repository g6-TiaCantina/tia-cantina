document.addEventListener('DOMContentLoaded', function () {

    const itens = document.querySelectorAll('.item-carrinho');

    const quantidadeTotal = document.getElementById('quantidade-total');
    const subtotalTotal = document.getElementById('subtotal-total');
    const valorTotal = document.getElementById('valor-total');

    const formatarMoeda = new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL'
    });

    // Atualiza os valores na tela
    function atualizarValores() {

        let total = 0;
        let quantidadeGeral = 0;

        itens.forEach(function (item) {

            const preco = Number(item.dataset.preco);

            const campoQuantidade = item.querySelector(
                'input[name="quantidade"]'
            );

            const quantidade = Number(campoQuantidade.value);

            if (
                !Number.isFinite(preco) ||
                !Number.isInteger(quantidade) ||
                quantidade < 1 ||
                quantidade > 50
            ) {
                return;
            }

            const subtotal = preco * quantidade;

            item.querySelector('.subtotal-produto').textContent =
                formatarMoeda.format(subtotal);

            total += subtotal;
            quantidadeGeral += quantidade;

        });

        quantidadeTotal.textContent = quantidadeGeral;

        subtotalTotal.textContent = formatarMoeda.format(total);

        valorTotal.textContent = formatarMoeda.format(total);
    }

    // Configura os campos de quantidade
    itens.forEach(function (item) {

        const formulario = item.querySelector(
            '.form-atualizar-quantidade'
        );

        const campoQuantidade = formulario.querySelector(
            'input[name="quantidade"]'
        );

        // Atualiza enquanto o usuário digita
        campoQuantidade.addEventListener('input', function () {

            atualizarValores();

        });

        // Salva a quantidade no PHP automaticamente
        campoQuantidade.addEventListener('change', async function () {

            let quantidade = Number(campoQuantidade.value);

            if (!Number.isInteger(quantidade)) {
                quantidade = 1;
            }

           const estoqueMaximo = Number(campoQuantidade.max) || 50;

            quantidade = Math.max(1, Math.min(estoqueMaximo, quantidade));

            campoQuantidade.value = quantidade;

            atualizarValores();

            try {

                const resposta = await fetch(formulario.action, {

                    method: 'POST',

                    body: new FormData(formulario),

                    credentials: 'same-origin',

                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }

                });

                const resultado = await resposta.json();

                if (!resposta.ok || !resultado.sucesso) {
                    throw new Error(
                        resultado.mensagem || 'Erro ao salvar a quantidade.'
                    );
                }

            } catch (erro) {

                alert(
                    erro.message || 'Não foi possível atualizar o carrinho.'
                );

                window.location.reload();

            }

        });

    });

});