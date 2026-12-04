document.addEventListener('DOMContentLoaded', function () {

    const elementoGrafico = document.getElementById('grafico-vendas');
    const elementoDados = document.getElementById('dados-vendas');

    if (!elementoGrafico || !elementoDados) {
        return;
    }

    const vendas = JSON.parse(elementoDados.textContent);

    if (vendas.length === 0) {

        elementoGrafico.innerHTML = `
            <p class="grafico-vazio">
                Não há vendas concluídas neste período.
            </p>
        `;

        return;
    }

    const maiorVenda = Math.max(
        ...vendas.map(venda => Number(venda.total_vendido))
    );

    vendas.forEach(function (venda) {

        const valor = Number(venda.total_vendido);

        const altura = maiorVenda > 0
            ? (valor / maiorVenda) * 100
            : 0;

        const coluna = document.createElement('div');
        coluna.classList.add('grafico-coluna');

        const barra = document.createElement('div');
        barra.classList.add('grafico-barra');
        barra.style.height = altura + '%';

        barra.title = 'R$ ' + valor.toFixed(2).replace('.', ',');

        const valorBarra = document.createElement('span');
        valorBarra.classList.add('grafico-valor');

        valorBarra.textContent =
            'R$ ' + valor.toFixed(2).replace('.', ',');

        const data = document.createElement('span');
        data.classList.add('grafico-data');

        const partesData = venda.dia.split('-');

        data.textContent =
            partesData[2] + '/' + partesData[1];

        coluna.appendChild(valorBarra);
        coluna.appendChild(barra);
        coluna.appendChild(data);

        elementoGrafico.appendChild(coluna);

    });

});