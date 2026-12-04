const botaoMenu =document.getElementById('botaoMenu');
const menuNavegacao = document.getElementById('menuNavegacao');
const fundoMenu = document.getElementById('fundoMenu');

function abrirMenu() {
    menuNavegacao.classList.add('aberto');
    fundoMenu.classList.add('ativo');

    botaoMenu.setAttribute('aria-expanded', 'true');
}

function fecharMenu() {
    menuNavegacao.classList.remove('aberto');
    fundoMenu.classList.remove('ativo');

    botaoMenu.setAttribute('aria-expanded', 'false');
}

botaoMenu.addEventListener('click', () => {
    const menuEstaAberto = menuNavegacao.classList.contains('aberto');

    if (menuEstaAberto) {
        fecharMenu();
    } else {
        abrirMenu();
    }
});

fundoMenu.addEventListener('click', fecharMenu);

menuNavegacao.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', fecharMenu);
});

document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape') {
        fecharMenu();
    }
});