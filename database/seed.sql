USE tiacantina;

-- CATEGORIAS
INSERT INTO categorias (nome, descricao) VALUES
('Salgados e lanches', 'Salgados e lanches da cantina'),
('Doces e sobremesas', 'Doces e sobremesas'),
('Bebidas', 'Bebidas disponíveis'),
('Biscoitos', 'Biscoitos variados'),
('Sorvetes', 'Sorvetes e gelados'),
('Outros alimentos', 'Outros produtos');

-- PERMISSÕES
INSERT INTO permissoes (chave, descricao) VALUES
('pedidos.ver', 'Visualizar pedidos'),
('pedidos.atualizar', 'Atualizar pedidos'),
('pagamento.confirmar_presencial', 'Confirmar pagamentos presenciais'),
('estoque.consultar', 'Consultar estoque'),
('estoque.registrar', 'Registrar movimentações do estoque');

-- PRODUTOS DE EXEMPLO
INSERT INTO produtos
(categoria_id, nome, descricao, preco, ativo, estoque_minimo)
VALUES
(1, 'Coxinha', 'Coxinha de frango', 6.00, 1, 10),
(1, 'Pão de queijo', 'Pão de queijo tradicional', 4.00, 1, 10),
(3, 'Suco natural', 'Suco natural de frutas', 5.00, 1, 10),
(2, 'Bolo de chocolate', 'Fatia de bolo de chocolate', 4.00, 1, 10);