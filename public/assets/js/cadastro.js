const formulario = document.getElementById('formCadastro');
const mensagemErro = document.getElementById('mensagemErro');

if (formulario && mensagemErro) {

    function exibirErro(mensagem) {
        mensagemErro.textContent = mensagem;
        mensagemErro.hidden = false;

        mensagemErro.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    }

    formulario.addEventListener('submit', function (evento) {

        const senha = document.getElementById('senha').value;
        const confirmarSenha = document.getElementById('confirmar_senha').value;

        // Verifica se possui pelo menos 8 caracteres.
        if (senha.length < 8) {
            evento.preventDefault();

            exibirErro('A senha precisa ter pelo menos 8 caracteres.');

            return;
        }

        // Verifica se possui pelo menos uma letra.
        if (!/\p{L}/u.test(senha)) {
            evento.preventDefault();

            exibirErro('A senha deve possuir pelo menos uma letra.');

            return;
        }

        // Verifica se possui pelo menos um número.
        if (!/[0-9]/.test(senha)) {
            evento.preventDefault();

            exibirErro('A senha deve possuir pelo menos um número.');

            return;
        }

        // Verifica se possui pelo menos um caractere especial.
        if (!/[^\p{L}\p{N}\s]/u.test(senha)) {
            evento.preventDefault();

            exibirErro('A senha deve possuir pelo menos um caractere especial, como @, #, ! ou $.');

            return;
        }

        // Verifica se as senhas coincidem.
        if (senha !== confirmarSenha) {
            evento.preventDefault();

            exibirErro('As senhas não coincidem.');

            return;
        }

    });

    // Esconde a mensagem quando o usuário começa a corrigir os campos.
    formulario.addEventListener('input', function () {
        mensagemErro.hidden = true;
    });
}