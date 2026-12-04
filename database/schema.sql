CREATE DATABASE IF NOT EXISTS tiacantina
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE tiacantina;

-- 1. USUÁRIOS
CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    telefone VARCHAR(20),
    senha_hash VARCHAR(255) NOT NULL,

    perfil ENUM(
        'cliente',
        'funcionario',
        'administrador'
    ) NOT NULL DEFAULT 'cliente',

    ativo TINYINT(1) NOT NULL DEFAULT 1,
    trocar_senha TINYINT(1) NOT NULL DEFAULT 0,

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP
);

-- 2. CATEGORIAS
CREATE TABLE categorias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL UNIQUE,
    descricao VARCHAR(255),
    ativa TINYINT(1) DEFAULT 1,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- 3. PRODUTOS
CREATE TABLE produtos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT UNSIGNED NOT NULL,
    nome VARCHAR(120) NOT NULL,
    descricao TEXT,
    preco DECIMAL(10,2) NOT NULL,
    imagem VARCHAR(255),
    ativo TINYINT(1) DEFAULT 1,
    estoque_minimo INT UNSIGNED DEFAULT 0,

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (categoria_id)
    REFERENCES categorias(id)
);

-- 4. LOTES DE ESTOQUE
CREATE TABLE lotes_estoque (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produto_id INT UNSIGNED NOT NULL,
    quantidade_inicial INT UNSIGNED NOT NULL,
    quantidade_disponivel INT UNSIGNED NOT NULL,
    data_entrada DATE NOT NULL,
    data_validade DATE,
    custo_unitario DECIMAL(10,2),
    criado_por INT UNSIGNED NOT NULL,

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (produto_id)
    REFERENCES produtos(id),

    FOREIGN KEY (criado_por)
    REFERENCES usuarios(id)
);

-- 5. PEDIDOS
CREATE TABLE pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    codigo_retirada VARCHAR(12) NOT NULL UNIQUE,

    status ENUM(
        'recebido',
        'em_preparacao',
        'pronto_retirada',
        'entregue',
        'cancelado'
    ) NOT NULL DEFAULT 'recebido',

    subtotal DECIMAL(10,2) NOT NULL,
    desconto DECIMAL(10,2) DEFAULT 0,
    total DECIMAL(10,2) NOT NULL,
    observacao VARCHAR(255),

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,

    entregue_em DATETIME,

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id)
);

-- 6. ITENS DOS PEDIDOS
CREATE TABLE itens_pedido (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NOT NULL,
    nome_produto VARCHAR(120) NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    preco_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,

    FOREIGN KEY (pedido_id)
    REFERENCES pedidos(id),

    FOREIGN KEY (produto_id)
    REFERENCES produtos(id)
);

-- 7. MOVIMENTAÇÕES DO ESTOQUE
CREATE TABLE movimentacoes_estoque (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produto_id INT UNSIGNED NOT NULL,
    lote_id INT UNSIGNED NOT NULL,
    pedido_id INT UNSIGNED,
    tipo ENUM(
        'entrada',
        'venda',
        'perda',
        'avaria',
        'vencimento',
        'ajuste'
    ) NOT NULL,

    quantidade INT NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (produto_id)
    REFERENCES produtos(id),

    FOREIGN KEY (lote_id)
    REFERENCES lotes_estoque(id),

    FOREIGN KEY (pedido_id)
    REFERENCES pedidos(id),

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id)
);

-- 8. PAGAMENTOS
CREATE TABLE pagamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,

    metodo ENUM(
        'pix',
        'cartao',
        'dinheiro'
    ) NOT NULL,

    status ENUM(
        'pendente',
        'confirmado',
        'cancelado'
    ) DEFAULT 'pendente',

    valor DECIMAL(10,2) NOT NULL,
    referencia_externa VARCHAR(100),

    confirmado_por INT UNSIGNED,
    confirmado_em DATETIME,

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (pedido_id)
    REFERENCES pedidos(id),

    FOREIGN KEY (confirmado_por)
    REFERENCES usuarios(id)
);

-- 9. HISTÓRICO DOS PEDIDOS
CREATE TABLE historico_pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    status_anterior VARCHAR(30),
    status_novo VARCHAR(30) NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    observacao VARCHAR(255),

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (pedido_id)
    REFERENCES pedidos(id),

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id)
);

-- 10. AVALIAÇÕES
CREATE TABLE avaliacoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED,
    pedido_id INT UNSIGNED NOT NULL,

    nota TINYINT UNSIGNED NOT NULL,
    comentario VARCHAR(500),

    status ENUM(
        'pendente',
        'aprovada',
        'rejeitada'
    ) DEFAULT 'pendente',

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    CHECK (nota BETWEEN 1 AND 5),

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id),

    FOREIGN KEY (produto_id)
    REFERENCES produtos(id),

    FOREIGN KEY (pedido_id)
    REFERENCES pedidos(id),

    UNIQUE KEY uq_avaliacao (
        usuario_id,
        pedido_id,
        produto_id
    )
);

-- 11. PERMISSÕES
CREATE TABLE permissoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(60) NOT NULL UNIQUE,
    descricao VARCHAR(160) NOT NULL
);

-- 12. PERMISSÕES DOS USUÁRIOS
CREATE TABLE usuario_permissoes (
    usuario_id INT UNSIGNED NOT NULL,
    permissao_id INT UNSIGNED NOT NULL,

    PRIMARY KEY (usuario_id, permissao_id),

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id),

    FOREIGN KEY (permissao_id)
    REFERENCES permissoes(id)
);

-- 13. AUDITORIA
CREATE TABLE auditoria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED,
    acao VARCHAR(60) NOT NULL,
    entidade VARCHAR(60) NOT NULL,
    entidade_id INT UNSIGNED,
    detalhes TEXT,
    ip VARCHAR(45),

    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id)
);

-- 14. TENTATIVAS DE LOGIN
CREATE TABLE tentativas_login (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(160) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_tentativas (email, ip, criado_em)
);