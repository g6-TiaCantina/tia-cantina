<?php

class Pedido
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    /**
     * Criar pedido, itens, pagamento e baixa do estoque.
     * Todas as operações acontecem na mesma transação.
     */
    public function criarComCarrinho(
        int $usuarioId,
        array $carrinho,
        string $metodoPagamento
    ): array {

        $metodosPermitidos = ['pix', 'cartao', 'dinheiro'];

        if (!in_array($metodoPagamento, $metodosPermitidos, true)) {
            throw new InvalidArgumentException('Forma de pagamento inválida.');
        }

        if (empty($carrinho)) {
            throw new RuntimeException('O carrinho está vazio.');
        }

        try {
            $this->db->beginTransaction();

            $itens = [];
            $totalCentavos = 0;

            // Conferir produtos e quantidades.
            foreach ($carrinho as $produtoId => $quantidade) {

                error_log('Teste do carrinho: Produto ID = ' . $produtoId .' | Quantidade = ' . $quantidade
            );

                $produtoId = (int) $produtoId;
                $quantidade = (int) $quantidade;

                if ($produtoId <= 0 || $quantidade < 1 || $quantidade > 50) {
                    throw new RuntimeException('Produto ou quantidade inválida.');
                }

                // Bloquear o produto durante a compra.
                $stmt = $this->db->prepare(
                    "SELECT id, nome, preco, ativo
                     FROM produtos
                     WHERE id = :id
                     FOR UPDATE"
                );

                $stmt->execute(['id' => $produtoId]);

                $produto = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$produto || (int) $produto['ativo'] !== 1) {
                    throw new RuntimeException('Um produto do carrinho não está disponível.');
                }

                $precoCentavos = (int) round((float) $produto['preco'] * 100);
                $subtotalCentavos = $precoCentavos * $quantidade;

                // Buscar e bloquear os lotes válidos em ordem PEPS.
                $stmt = $this->db->prepare(
                    "SELECT id, quantidade_disponivel
                     FROM lotes_estoque
                     WHERE produto_id = :produto
                       AND quantidade_disponivel > 0
                       AND (
                           data_validade IS NULL
                           OR data_validade >= CURDATE()
                       )
                     ORDER BY data_entrada ASC, id ASC
                     FOR UPDATE"
                );

                $stmt->execute(['produto' => $produtoId]);

                $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $disponivel = 0;

                foreach ($lotes as $lote) {
                    $disponivel += (int) $lote['quantidade_disponivel'];
                }

                if ($disponivel < $quantidade) {
                    throw new RuntimeException(
                        'Estoque insuficiente para o produto: ' . $produto['nome']
                    );
                }

                $itens[] = [
                    'produto_id' => $produtoId,
                    'nome' => $produto['nome'],
                    'quantidade' => $quantidade,
                    'preco' => $precoCentavos,
                    'subtotal' => $subtotalCentavos,
                    'lotes' => $lotes
                ];

                $totalCentavos += $subtotalCentavos;
            }

            $total = number_format($totalCentavos / 100, 2, '.', '');

            // Gerar código de retirada.
            $codigoRetirada = strtoupper(bin2hex(random_bytes(4)));

            // Registrar o pedido.
            $stmt = $this->db->prepare(
                "INSERT INTO pedidos
                 (
                    usuario_id,
                    codigo_retirada,
                    status,
                    subtotal,
                    desconto,
                    total
                 )
                 VALUES
                 (
                    :usuario,
                    :codigo,
                    'recebido',
                    :subtotal,
                    0.00,
                    :total
                 )"
            );

            $stmt->execute([
                'usuario' => $usuarioId,
                'codigo' => $codigoRetirada,
                'subtotal' => $total,
                'total' => $total
            ]);

            $pedidoId = (int) $this->db->lastInsertId();

            // Preparar o cadastro dos itens.
            $stmtItem = $this->db->prepare(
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

            // Preparar a baixa dos lotes.
            $stmtBaixa = $this->db->prepare(
                "UPDATE lotes_estoque
                SET quantidade_disponivel =
                    quantidade_disponivel - :quantidade_retirada
                WHERE id = :lote
                AND quantidade_disponivel >= :quantidade_verificacao"
);
            // Registrar a movimentação de venda.
            $stmtMovimento = $this->db->prepare(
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

            foreach ($itens as $item) {

                $preco = number_format($item['preco'] / 100, 2, '.', '');
                $subtotal = number_format($item['subtotal'] / 100, 2, '.', '');

                // Salvar o produto no pedido.
                $stmtItem->execute([
                    'pedido' => $pedidoId,
                    'produto' => $item['produto_id'],
                    'nome' => $item['nome'],
                    'quantidade' => $item['quantidade'],
                    'preco' => $preco,
                    'subtotal' => $subtotal
                ]);

                // Dar baixa nos lotes seguindo o PEPS.
                $restante = $item['quantidade'];

                foreach ($item['lotes'] as $lote) {

                    if ($restante <= 0) {
                        break;
                    }

                    $quantidadeLote = (int) $lote['quantidade_disponivel'];

                    $retirada = min($restante, $quantidadeLote);

                    $stmtBaixa->execute([
                        'quantidade_retirada' => $retirada,
                        'quantidade_verificacao' => $retirada,
                        'lote' => $lote['id']
                    ]);

                    if ($stmtBaixa->rowCount() !== 1) {
                        throw new RuntimeException('Não foi possível atualizar o estoque.');
                    }

                    $stmtMovimento->execute([
                        'produto' => $item['produto_id'],
                        'lote' => $lote['id'],
                        'pedido' => $pedidoId,
                        'quantidade' => $retirada,
                        'motivo' => 'Venda do pedido ' . $codigoRetirada,
                        'usuario' => $usuarioId
                    ]);

                    $restante -= $retirada;
                }

                if ($restante > 0) {
                    throw new RuntimeException('Não foi possível completar a baixa do estoque.');
                }
            }

            // Define o status do pagamento demonstrativo.
                $statusPagamento = in_array(
                    $metodoPagamento,
                    ['pix', 'cartao'],
                    true
                ) ? 'confirmado' : 'pendente';

                // Registra o pagamento no banco de dados.
                $stmtPagamento = $this->db->prepare(
                    "INSERT INTO pagamentos
                    (pedido_id, metodo, valor, status)
                    VALUES
                    (:pedido, :metodo, :valor, :status)"
                );

                $stmtPagamento->execute([
                    ':pedido' => $pedidoId,
                    ':metodo' => $metodoPagamento,
                    ':valor' => $total,
                    ':status' => $statusPagamento
                ]);
                
            // Confirmar todas as operações.
            $this->db->commit();

            return [
                'pedido_id' => $pedidoId,
                'codigo_retirada' => $codigoRetirada,
                'total' => $total
            ];

        } catch (Throwable $erro) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }

    public function buscarPorId(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT p.*, u.nome AS cliente
             FROM pedidos p
             INNER JOIN usuarios u ON u.id = p.usuario_id
             WHERE p.id = :id"
        );

        $stmt->execute(['id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function listarPorCliente(int $usuarioId): array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM pedidos
             WHERE usuario_id = :usuario_id
             ORDER BY criado_em DESC"
        );

        $stmt->execute(['usuario_id' => $usuarioId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarTodos(): array
    {
        $sql = "SELECT
                    p.*,
                    u.nome AS cliente
                FROM pedidos p
                INNER JOIN usuarios u ON u.id = p.usuario_id
                ORDER BY p.criado_em DESC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarPorStatus(string $status): array
    {
        $stmt = $this->db->prepare(
            "SELECT p.*, u.nome AS cliente
             FROM pedidos p
             INNER JOIN usuarios u ON u.id = p.usuario_id
             WHERE p.status = :status
             ORDER BY p.criado_em ASC"
        );

        $stmt->execute(['status' => $status]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listarItens(int $pedidoId): array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM itens_pedido
             WHERE pedido_id = :pedido_id"
        );

        $stmt->execute(['pedido_id' => $pedidoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function atualizarStatus(
        int $pedidoId,
        string $novoStatus,
        int $usuarioId,
        ?string $observacao = null
    ): bool {

        $statusPermitidos = [
            'recebido',
            'em_preparacao',
            'pronto_retirada',
            'entregue',
            'cancelado'
        ];

        if (!in_array($novoStatus, $statusPermitidos, true)) {
            throw new InvalidArgumentException('Status inválido.');
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "SELECT status FROM pedidos
                 WHERE id = :id FOR UPDATE"
            );

            $stmt->execute(['id' => $pedidoId]);

            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pedido) {
                throw new RuntimeException('Pedido não encontrado.');
            }

            $statusAnterior = $pedido['status'];

            $stmt = $this->db->prepare(
                "UPDATE pedidos
                 SET status = :status,
                     entregue_em = CASE
                         WHEN :status_entrega = 'entregue'
                         THEN CURRENT_TIMESTAMP
                         ELSE entregue_em
                     END
                 WHERE id = :id"
            );

            $stmt->execute([
                'status' => $novoStatus,
                'status_entrega' => $novoStatus,
                'id' => $pedidoId
            ]);

            $stmt = $this->db->prepare(
                "INSERT INTO historico_pedidos
                 (pedido_id, status_anterior, status_novo,
                  usuario_id, observacao)
                 VALUES
                 (:pedido, :anterior, :novo, :usuario, :observacao)"
            );

            $stmt->execute([
                'pedido' => $pedidoId,
                'anterior' => $statusAnterior,
                'novo' => $novoStatus,
                'usuario' => $usuarioId,
                'observacao' => $observacao
            ]);

            $this->db->commit();

            return true;

        } catch (Throwable $erro) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }
}