<?php

class EstoqueService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::conectar();
    }

    // Registra uma entrada de estoque.
    public function registrarEntrada(array $dados): int
    {
        $quantidade = (int) $dados['quantidade'];

        if ($quantidade <= 0) {
            throw new InvalidArgumentException(
                'A quantidade deve ser maior que zero.'
            );
        }

        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO lotes_estoque
                 (
                    produto_id,
                    quantidade_inicial,
                    quantidade_disponivel,
                    data_entrada,
                    data_validade,
                    custo_unitario,
                    criado_por
                 )
                 VALUES
                 (:produto, :quantidade, :disponivel,
                  :entrada, :validade, :custo, :usuario)"
            );

            $stmt->execute([
                'produto' => $dados['produto_id'],
                'quantidade' => $quantidade,
                'disponivel' => $quantidade,
                'entrada' => $dados['data_entrada'],
                'validade' => $dados['data_validade'] ?? null,
                'custo' => $dados['custo_unitario'] ?? null,
                'usuario' => $dados['usuario_id']
            ]);

            $loteId = (int) $this->db->lastInsertId();

            $this->registrarMovimentacao(
                (int) $dados['produto_id'],
                $loteId,
                'entrada',
                $quantidade,
                'Entrada de mercadoria',
                (int) $dados['usuario_id']
            );

            $this->db->commit();

            return $loteId;

        } catch (Throwable $erro) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }

    // Registra perda, avaria ou vencimento.
    public function registrarSaida(
        int $loteId,
        int $quantidade,
        string $tipo,
        string $motivo,
        int $usuarioId
    ): bool {

        $tiposPermitidos = ['perda', 'avaria', 'vencimento'];

        if (!in_array($tipo, $tiposPermitidos, true)) {
            throw new InvalidArgumentException(
                'Tipo de movimentação inválido.'
            );
        }

        if ($quantidade <= 0 || trim($motivo) === '') {
            throw new InvalidArgumentException(
                'Informe uma quantidade e um motivo válidos.'
            );
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "SELECT id, produto_id, quantidade_disponivel
                 FROM lotes_estoque
                 WHERE id = :id
                 FOR UPDATE"
            );

            $stmt->execute(['id' => $loteId]);

            $lote = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lote) {
                throw new RuntimeException('Lote não encontrado.');
            }

            if ((int) $lote['quantidade_disponivel'] < $quantidade) {
                throw new RuntimeException(
                    'Quantidade indisponível no lote.'
                );
            }

            $stmt = $this->db->prepare(
                "UPDATE lotes_estoque
                 SET quantidade_disponivel =
                     quantidade_disponivel - :quantidade
                 WHERE id = :id"
            );

            $stmt->execute([
                'quantidade' => $quantidade,
                'id' => $loteId
            ]);

            $this->registrarMovimentacao(
                (int) $lote['produto_id'],
                $loteId,
                $tipo,
                $quantidade,
                $motivo,
                $usuarioId
            );

            $this->db->commit();

            return true;

        } catch (Throwable $erro) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }
    
    // Ajusta a quantidade física do estoque.
    public function ajustarQuantidade(
        int $produtoId,
        int $quantidadeFisica,
        string $motivo,
        int $usuarioId,
        ?string $dataValidade = null
    ): array {

        if (
            $produtoId <= 0 ||
            $quantidadeFisica < 0 ||
            $usuarioId <= 0 ||
            trim($motivo) === ''
        ) {
            throw new InvalidArgumentException(
                'Informe dados válidos para o ajuste.'
            );
        }

        if ($dataValidade !== null) {
            $validade = DateTime::createFromFormat(
                '!Y-m-d',
                $dataValidade
            );

            if (
                !$validade ||
                $validade->format('Y-m-d') !== $dataValidade ||
                $dataValidade < date('Y-m-d')
            ) {
                throw new InvalidArgumentException(
                    'Informe uma data de validade válida.'
                );
            }
        }

        try {
            $this->db->beginTransaction();

            // Bloquear o produto durante o ajuste.
            $stmt = $this->db->prepare(
                "SELECT id
                 FROM produtos
                 WHERE id = :id
                 FOR UPDATE"
            );

            $stmt->execute(['id' => $produtoId]);

            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    'Produto não encontrado.'
                );
            }

            // Buscar os lotes válidos seguindo o PEPS.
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

            $quantidadeAnterior = 0;

            foreach ($lotes as $lote) {
                $quantidadeAnterior +=
                    (int) $lote['quantidade_disponivel'];
            }

            $diferenca =
                $quantidadeFisica - $quantidadeAnterior;

            // Não há diferença: nenhuma movimentação necessária.
            if ($diferenca === 0) {
                $this->db->commit();

                return [
                    'anterior' => $quantidadeAnterior,
                    'atual' => $quantidadeFisica,
                    'diferenca' => 0
                ];
            }

            // AUMENTO DE ESTOQUE.
            if ($diferenca > 0) {

                $stmt = $this->db->prepare(
                    "INSERT INTO lotes_estoque
                     (
                        produto_id,
                        quantidade_inicial,
                        quantidade_disponivel,
                        data_entrada,
                        data_validade,
                        custo_unitario,
                        criado_por
                     )
                     VALUES
                     (
                        :produto,
                        :quantidade,
                        :disponivel,
                        CURDATE(),
                        :validade,
                        NULL,
                        :usuario
                     )"
                );

                $stmt->execute([
                    'produto' => $produtoId,
                    'quantidade' => $diferenca,
                    'disponivel' => $diferenca,
                    'validade' => $dataValidade,
                    'usuario' => $usuarioId
                ]);

                $loteId = (int) $this->db->lastInsertId();

                $this->registrarMovimentacao(
                    $produtoId,
                    $loteId,
                    'ajuste',
                    $diferenca,
                    'Aumento de estoque: ' . trim($motivo),
                    $usuarioId
                );

            } else {

                // REDUÇÃO DE ESTOQUE seguindo o PEPS.
                $restante = abs($diferenca);

                foreach ($lotes as $lote) {

                    if ($restante <= 0) {
                        break;
                    }

                    $disponivel =
                        (int) $lote['quantidade_disponivel'];

                    $retirada = min($restante, $disponivel);

                    $stmt = $this->db->prepare(
                        "UPDATE lotes_estoque
                         SET quantidade_disponivel =
                             quantidade_disponivel - :quantidade
                         WHERE id = :id
                           AND quantidade_disponivel >= :verificacao"
                    );

                    $stmt->execute([
                        'quantidade' => $retirada,
                        'id' => $lote['id'],
                        'verificacao' => $retirada
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException(
                            'Não foi possível atualizar um lote.'
                        );
                    }

                    $this->registrarMovimentacao(
                        $produtoId,
                        (int) $lote['id'],
                        'ajuste',
                        $retirada,
                        'Redução de estoque: ' . trim($motivo),
                        $usuarioId
                    );

                    $restante -= $retirada;
                }

                if ($restante > 0) {
                    throw new RuntimeException(
                        'Não foi possível completar o ajuste.'
                    );
                }
            }

            $this->db->commit();

            return [
                'anterior' => $quantidadeAnterior,
                'atual' => $quantidadeFisica,
                'diferenca' => $diferenca
            ];

        } catch (Throwable $erro) {

            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $erro;
        }
    }
    // Consulta o estoque disponível de um produto.
    public function consultarQuantidade(int $produtoId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(quantidade_disponivel), 0)
             FROM lotes_estoque
             WHERE produto_id = :produto
               AND (
                    data_validade IS NULL
                    OR data_validade >= CURDATE()
               )"
        );

        $stmt->execute(['produto' => $produtoId]);

        return (int) $stmt->fetchColumn();
    }

    // Lista os produtos que precisam de reposição.
    public function produtosComEstoqueBaixo(): array
    {
        $sql = "SELECT
                    p.id,
                    p.nome,
                    p.estoque_minimo,
                    COALESCE(SUM(
                        CASE
                            WHEN l.data_validade IS NULL
                              OR l.data_validade >= CURDATE()
                            THEN l.quantidade_disponivel
                            ELSE 0
                        END
                    ), 0) AS quantidade_atual
                FROM produtos p
                LEFT JOIN lotes_estoque l
                    ON l.produto_id = p.id
                WHERE p.ativo = 1
                GROUP BY p.id, p.nome, p.estoque_minimo
                HAVING quantidade_atual <= p.estoque_minimo
                ORDER BY p.nome";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Lista lotes próximos do vencimento.
    public function lotesProximosDoVencimento(
        int $dias = 7
    ): array {

        $dias = max(0, min($dias, 365));

        $sql = "SELECT
                    l.*,
                    p.nome AS produto
                FROM lotes_estoque l
                INNER JOIN produtos p
                    ON p.id = l.produto_id
                WHERE l.data_validade BETWEEN CURDATE()
                    AND DATE_ADD(CURDATE(), INTERVAL $dias DAY)
                  AND l.quantidade_disponivel > 0
                ORDER BY l.data_validade ASC";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // Registra uma movimentação no histórico.
    private function registrarMovimentacao(
        int $produtoId,
        int $loteId,
        string $tipo,
        int $quantidade,
        string $motivo,
        int $usuarioId
    ): void {

        $stmt = $this->db->prepare(
            "INSERT INTO movimentacoes_estoque
             (
                produto_id,
                lote_id,
                tipo,
                quantidade,
                motivo,
                usuario_id
             )
             VALUES
             (:produto, :lote, :tipo, :quantidade, :motivo, :usuario)"
        );

        $stmt->execute([
            'produto' => $produtoId,
            'lote' => $loteId,
            'tipo' => $tipo,
            'quantidade' => $quantidade,
            'motivo' => $motivo,
            'usuario' => $usuarioId
        ]);
    }
}