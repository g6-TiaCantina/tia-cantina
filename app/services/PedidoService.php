<?php

class PedidoService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    public function criarPedido(
        int $usuarioId,
        array $carrinho,
        string $metodoPagamento,
        ?string $observacao = null
    ): int {

        $metodosPermitidos = ['pix', 'cartao', 'dinheiro'];

        if (!in_array($metodoPagamento, $metodosPermitidos, true)) {
            throw new InvalidArgumentException(
                'Método de pagamento inválido.'
            );
        }

        if (empty($carrinho)) {
            throw new InvalidArgumentException(
                'O carrinho está vazio.'
            );
        }

        // Confere se o usuário existe e está ativo.
        $stmt = $this->db->prepare(
            "SELECT id, perfil, ativo
             FROM usuarios
             WHERE id = :id
             LIMIT 1"
        );

        $stmt->execute(['id' => $usuarioId]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$usuario ||
            !$usuario['ativo'] ||
            $usuario['perfil'] !== 'cliente'
        ) {
            throw new RuntimeException(
                'Usuário não autorizado a realizar pedidos.'
            );
        }

        // Agrupa produtos repetidos no carrinho.
        $quantidades = [];

        foreach ($carrinho as $item) {
            $produtoId = (int) ($item['produto_id'] ?? 0);
            $quantidade = (int) ($item['quantidade'] ?? 0);

            if ($produtoId <= 0 || $quantidade <= 0 || $quantidade > 50) {
                throw new InvalidArgumentException(
                    'Produto ou quantidade inválida.'
                );
            }

            $quantidades[$produtoId] =
                ($quantidades[$produtoId] ?? 0) + $quantidade;
        }

        foreach ($quantidades as $quantidade) {
            if ($quantidade > 50) {
                throw new InvalidArgumentException(
                    'Quantidade máxima por produto excedida.'
                );
            }
        }

        try {
            $this->db->beginTransaction();

            $itens = [];
            $subtotal = 0;

            // Busca os produtos e os preços verdadeiros no banco.
            foreach ($quantidades as $produtoId => $quantidade) {

                $stmt = $this->db->prepare(
                    "SELECT p.id, p.nome, p.preco
                     FROM produtos p
                     INNER JOIN categorias c
                        ON c.id = p.categoria_id
                     WHERE p.id = :id
                       AND p.ativo = 1
                       AND c.ativa = 1
                     LIMIT 1"
                );

                $stmt->execute(['id' => $produtoId]);

                $produto = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$produto) {
                    throw new RuntimeException(
                        'Um produto do carrinho não está disponível.'
                    );
                }

                $preco = (float) $produto['preco'];
                $totalItem = round($preco * $quantidade, 2);

                $itens[] = [
                    'produto_id' => (int) $produto['id'],
                    'nome' => $produto['nome'],
                    'quantidade' => $quantidade,
                    'preco' => $preco,
                    'subtotal' => $totalItem
                ];

                $subtotal += $totalItem;
            }

            $subtotal = round($subtotal, 2);
            $desconto = 0;
            $total = $subtotal;

            // Dinheiro na retirada não exige pagamento antecipado.
            $statusPedido = $metodoPagamento === 'dinheiro'
                ? 'recebido'
                : 'aguardando_pagamento';

            $codigoRetirada = strtoupper(bin2hex(random_bytes(3)));

            // Cria o pedido.
            $stmt = $this->db->prepare(
                "INSERT INTO pedidos
                 (
                    usuario_id,
                    codigo_retirada,
                    status,
                    subtotal,
                    desconto,
                    total,
                    observacao
                 )
                 VALUES
                 (
                    :usuario,
                    :codigo,
                    :status,
                    :subtotal,
                    :desconto,
                    :total,
                    :observacao
                 )"
            );

            $stmt->execute([
                'usuario' => $usuarioId,
                'codigo' => $codigoRetirada,
                'status' => $statusPedido,
                'subtotal' => $subtotal,
                'desconto' => $desconto,
                'total' => $total,
                'observacao' => $observacao
            ]);

            $pedidoId = (int) $this->db->lastInsertId();

            // Registra cada item e baixa o estoque pelo PEPS.
            foreach ($itens as $item) {

                $this->descontarEstoque(
                    $item['produto_id'],
                    $item['quantidade'],
                    $pedidoId,
                    $usuarioId
                );

                $stmt = $this->db->prepare(
                    "INSERT INTO itens_pedido
                     (
                        pedido_id,
                        produto_id,
                        nome_produto,
                        quantidade,
                        preco_unitario,
                        subtotal
                     )
                     VALUES
                     (
                        :pedido,
                        :produto,
                        :nome,
                        :quantidade,
                        :preco,
                        :subtotal
                     )"
                );

                $stmt->execute([
                    'pedido' => $pedidoId,
                    'produto' => $item['produto_id'],
                    'nome' => $item['nome'],
                    'quantidade' => $item['quantidade'],
                    'preco' => $item['preco'],
                    'subtotal' => $item['subtotal']
                ]);
            }

            // Registra o pagamento como pendente.
            $stmt = $this->db->prepare(
                "INSERT INTO pagamentos
                 (pedido_id, metodo, status, valor)
                 VALUES
                 (:pedido, :metodo, 'pendente', :valor)"
            );

            $stmt->execute([
                'pedido' => $pedidoId,
                'metodo' => $metodoPagamento,
                'valor' => $total
            ]);

            // Registra o primeiro status do pedido.
            $stmt = $this->db->prepare(
                "INSERT INTO historico_pedidos
                 (
                    pedido_id,
                    status_anterior,
                    status_novo,
                    usuario_id,
                    observacao
                 )
                 VALUES
                 (:pedido, NULL, :status, :usuario, :observacao)"
            );

            $stmt->execute([
                'pedido' => $pedidoId,
                'status' => $statusPedido,
                'usuario' => $usuarioId,
                'observacao' => 'Pedido criado.'
            ]);

            $this->db->commit();

            return $pedidoId;

        } catch (Throwable $erro) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }

    /**
     * Desconta o estoque seguindo o PEPS:
     * primeiro utiliza os lotes que devem sair antes.
     */
    private function descontarEstoque(
        int $produtoId,
        int $quantidade,
        int $pedidoId,
        int $usuarioId
    ): void {

        $stmt = $this->db->prepare(
            "SELECT id, quantidade_disponivel
             FROM lotes_estoque
             WHERE produto_id = :produto
               AND quantidade_disponivel > 0
               AND (
                    data_validade IS NULL
                    OR data_validade >= CURDATE()
               )
             ORDER BY
                data_validade IS NULL ASC,
                data_validade ASC,
                data_entrada ASC,
                id ASC
             FOR UPDATE"
        );

        $stmt->execute(['produto' => $produtoId]);

        $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $estoqueDisponivel = 0;

        foreach ($lotes as $lote) {
            $estoqueDisponivel += (int) $lote['quantidade_disponivel'];
        }

        if ($estoqueDisponivel < $quantidade) {
            throw new RuntimeException(
                'Estoque insuficiente para um dos produtos.'
            );
        }

        $restante = $quantidade;

        foreach ($lotes as $lote) {

            if ($restante <= 0) {
                break;
            }

            $disponivel = (int) $lote['quantidade_disponivel'];

            $desconto = min($disponivel, $restante);

            // Atualiza o lote.
            $stmt = $this->db->prepare(
                "UPDATE lotes_estoque
                 SET quantidade_disponivel =
                     quantidade_disponivel - :quantidade
                 WHERE id = :id"
            );

            $stmt->execute([
                'quantidade' => $desconto,
                'id' => $lote['id']
            ]);

            // Registra a movimentação.
            $stmt = $this->db->prepare(
                "INSERT INTO movimentacoes_estoque
                 (
                    produto_id,
                    lote_id,
                    pedido_id,
                    tipo,
                    quantidade,
                    motivo,
                    usuario_id
                 )
                 VALUES
                 (
                    :produto,
                    :lote,
                    :pedido,
                    'venda',
                    :quantidade,
                    :motivo,
                    :usuario
                 )"
            );

            $stmt->execute([
                'produto' => $produtoId,
                'lote' => $lote['id'],
                'pedido' => $pedidoId,
                'quantidade' => $desconto,
                'motivo' => 'Saída por pedido',
                'usuario' => $usuarioId
            ]);

            $restante -= $desconto;
        }
    }
}