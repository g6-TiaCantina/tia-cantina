<?php

class CadastroService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    // Cadastro público: somente clientes.
    public function cadastrarCliente(array $dados): int
    {
        $this->validarDados($dados);

        $email = strtolower(trim($dados['email']));

        $stmt = $this->db->prepare(
            "SELECT id FROM usuarios WHERE email = :email LIMIT 1"
        );

        $stmt->execute(['email' => $email]);

        if ($stmt->fetch()) {
            throw new RuntimeException(
                'Este e-mail já está cadastrado.'
            );
        }

        $usuario = new Usuario();

        return $usuario->cadastrar([
            'nome' => trim($dados['nome']),
            'email' => $email,
            'telefone' => $dados['telefone'] ?? null,
            'senha' => $dados['senha'],
            'perfil' => 'cliente'
        ]);
    }

    // Criação de funcionário ou administrador.
    // Só deve ser chamada por um administrador autorizado.
    public function criarUsuarioInterno(
        array $dados,
        int $administradorId
    ): int {

        $this->validarDados($dados);

        $perfil = $dados['perfil'] ?? '';

        if (!in_array(
            $perfil,
            ['funcionario', 'administrador'],
            true
        )) {
            throw new InvalidArgumentException(
                'Perfil de usuário inválido.'
            );
        }

        $stmt = $this->db->prepare(
            "SELECT id
             FROM usuarios
             WHERE id = :id
               AND perfil = 'administrador'
               AND ativo = 1"
        );

        $stmt->execute(['id' => $administradorId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'Somente um administrador ativo pode criar essas contas.'
            );
        }

        $email = strtolower(trim($dados['email']));

        $stmt = $this->db->prepare(
            "SELECT id FROM usuarios WHERE email = :email LIMIT 1"
        );

        $stmt->execute(['email' => $email]);

        if ($stmt->fetch()) {
            throw new RuntimeException(
                'Este e-mail já está cadastrado.'
            );
        }

        $usuario = new Usuario();

        return $usuario->cadastrar([
            'nome' => trim($dados['nome']),
            'email' => $email,
            'telefone' => $dados['telefone'] ?? null,
            'senha' => $dados['senha'],
            'perfil' => $perfil
        ]);
    }

    // Validação dos dados recebidos.
    private function validarDados(array $dados): void
    {
        $nome = trim($dados['nome'] ?? '');
        $email = trim($dados['email'] ?? '');
        $senha = $dados['senha'] ?? '';
        $telefone = trim($dados['telefone'] ?? '');

        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new InvalidArgumentException(
                'Informe um nome válido.'
            );
        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($email) > 160
        ) {
            throw new InvalidArgumentException(
                'Informe um e-mail válido.'
            );
        }

       $this->validarSenha($senha);
        
        if ($telefone !== '' && mb_strlen($telefone) > 20) {
            throw new InvalidArgumentException(
                'O telefone informado é muito longo.'
            );
        }
    }

    public function validarSenha(string $senha): void
    {
        if (mb_strlen($senha, 'UTF-8') < 8) {
            throw new InvalidArgumentException(
                'A senha deve ter pelo menos 8 caracteres.'
            );
        }

        if (!preg_match('/\p{L}/u', $senha)) {
            throw new InvalidArgumentException(
                'A senha deve possuir pelo menos uma letra.'
            );
        }

        if (!preg_match('/[0-9]/', $senha)) {
            throw new InvalidArgumentException(
                'A senha deve possuir pelo menos um número.'
            );
        }

        if (!preg_match('/[^\p{L}\p{N}\s]/u', $senha)) {
            throw new InvalidArgumentException(
                'A senha deve possuir pelo menos um caractere especial, como @, #, ! ou $.'
            );
        }
    }
}