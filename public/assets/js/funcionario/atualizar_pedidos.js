document.addEventListener('DOMContentLoaded', function () {

    const intervalo = 30000;

    setInterval(function () {

        const elementoAtivo = document.activeElement;

        const estaEditando =
            elementoAtivo &&
            (
                elementoAtivo.tagName === 'INPUT' ||
                elementoAtivo.tagName === 'TEXTAREA' ||
                elementoAtivo.tagName === 'SELECT' ||
                elementoAtivo.tagName === 'BUTTON'
            );

        if (
            document.visibilityState === 'visible' &&
            !estaEditando
        ) {
            window.location.reload();
        }

    }, intervalo);


    /* =====================================
       PROTEÇÃO CONTRA CLIQUES DUPLICADOS
    ====================================== */

    const formularios = document.querySelectorAll(
        '.form-atualizar-pedido'
    );

    formularios.forEach(function (formulario) {

        formulario.addEventListener('submit', function () {

            const botao = formulario.querySelector(
                'button[type="submit"]'
            );

            if (botao) {

                botao.disabled = true;

                botao.textContent = 'Atualizando...';

            }

        });

    });

});