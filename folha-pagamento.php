<?php
/**
 * Classe ValidadorFolha
 *
 * Esta classe é responsável por analisar o processamento da folha de pagamento
 * de vários colaboradores e identificar situações incomuns ou possíveis erros.
 * 
 */
class ValidadorFolha
{
    /**
     * Array privado para armazenar todos os alertas encontrados durante a validação.          
     *
     * @var array
     */
    private $alertas = [];

    /**
     * Método principal: validar()
     *
     * Recebe um array de colaboradores, cada um com seu histórico de rubricas,
     * e executa as regras de negócio definidas.
     *
     * @param array $colaboradores Lista de colaboradores com dados e rubricas
     * @return array Lista de alertas gerados
     */
    public function validar($colaboradores)
    {
        // Percorremos cada colaborador da lista
        foreach ($colaboradores as $colaborador) {
            // Extraímos informações úteis para usar nos alertas
            $nome = $colaborador['nome'];
            $matricula = $colaborador['matricula'];

            // O histórico de rubricas (rendimentos e descontos por mês)
            $rubricas = $colaborador['rubricas'] ?? [];

            // Se não houver rubricas, pula para o próximo colaborador
            if (empty($rubricas)) {
                continue;
            }

            // Ordenamos os meses em ordem cronológica (ex: 2024-01, 2024-02...)
            // Isso é importante para garantir que estamos analisando os dados na ordem certa
            ksort($rubricas);

            // Obtemos a lista de todos os meses processados
            $meses = array_keys($rubricas);

            // O último mês é o mês atual (o que estamos validando)
            $mesAtual = end($meses);

            // Os meses anteriores são todos os outros (usaremos para comparação)
            $mesesAnteriores = array_slice($meses, 0, -1); // Remove o último (atual)

            // Aplicamos as duas regras principais do exercício
            $this->verificarRendimentosIncomuns($colaborador, $rubricas, $mesAtual, $mesesAnteriores);
            $this->verificarDescontosBruscos($colaborador, $rubricas, $mesAtual, $mesesAnteriores);
        }

        // Retornamos todos os alertas encontrados
        return $this->alertas;
    }

    /**
     * Regra 1: Verifica rendimentos que reapareceram após mais de 6 meses sem pagamento.
     *
     * Exemplo: Um funcionário recebeu "Abono" no mês atual, mas não recebia essa rubrica há 7 meses.
     * Isso pode ser um erro de digitação ou inclusão indevida.
     *
     * @param array $colaborador Dados do colaborador
     * @param array $rubricas Histórico completo de rubricas (por mês)
     * @param string $mesAtual Mês atual (ex: "2024-06")
     * @param array $mesesAnteriores Lista de meses anteriores ao atual
     */
    private function verificarRendimentosIncomuns($colaborador, $rubricas, $mesAtual, $mesesAnteriores)
    {
        $nome = $colaborador['nome'];
        $matricula = $colaborador['matricula'];

        // Pegamos os rendimentos do mês atual
        $rendimentosAtual = $rubricas[$mesAtual]['rendimentos'] ?? [];

        // Para cada rendimento pago no mês atual...
        foreach ($rendimentosAtual as $rubrica => $valor) {
            // Ignoramos se o valor for zero (não foi realmente pago)
            if ($valor == 0) {
                continue;
            }

            // Queremos saber: essa rubrica foi paga nos últimos 6 meses?
            // Vamos olhar apenas os últimos 6 meses anteriores
            $ultimos6Meses = array_slice($mesesAnteriores, -6, 6);

            $foiPagaRecentemente = false; // Iniciamos como "não"

            // Checamos mês a mês
            foreach ($ultimos6Meses as $mes) {
                // Verificamos se essa rubrica existiu e teve valor > 0
                $valorAnterior = $rubricas[$mes]['rendimentos'][$rubrica] ?? 0;

                if ($valorAnterior > 0) {
                    $foiPagaRecentemente = true; // Sim! Foi paga nos últimos 6 meses
                    break;
                }
            }

            // Se NÃO foi paga recentemente, então é uma situação incomum
            if (!$foiPagaRecentemente) {
                $this->alertas[] = " [Rendimento Incomum] Colaborador '$nome' (matrícula: $matricula) recebeu '$rubrica' no mês $mesAtual, mas não recebia há mais de 6 meses. Valor: R$ " . number_format($valor, 2);
            }
        }
    }

    /**
     * Regra 2: Verifica descontos com variação brusca (>= 5%) em relação à média.
     *
     * Exemplo: Um desconto como "VA" vinha sendo R$ 300 há meses, mas agora é R$ 500.
     * Isso pode indicar erro de configuração ou alteração não autorizada.
     *
     * @param array $colaborador Dados do colaborador
     * @param array $rubricas Histórico completo de rubricas
     * @param string $mesAtual Mês atual
     * @param array $mesesAnteriores Meses anteriores ao atual
     */
    private function verificarDescontosBruscos($colaborador, $rubricas, $mesAtual, $mesesAnteriores)
    {
        $nome = $colaborador['nome'];
        $matricula = $colaborador['matricula'];

        // Pegamos os descontos do mês atual
        $descontosAtual = $rubricas[$mesAtual]['descontos'] ?? [];

        // Para cada desconto aplicado no mês atual...
        foreach ($descontosAtual as $rubrica => $valorAtual) {
            // Ignoramos descontos com valor zero
            if ($valorAtual == 0) {
                continue;
            }

            // Vamos coletar os valores dessa mesma rubrica nos meses anteriores
            $valoresAnteriores = [];

            foreach ($mesesAnteriores as $mes) {
                // Pegamos o valor do desconto naquele mês (ou 0 se não existir)
                $valor = $rubricas[$mes]['descontos'][$rubrica] ?? 0;

                // Só consideramos meses em que o desconto foi realmente aplicado
                if ($valor > 0) {
                    $valoresAnteriores[] = $valor;
                }
            }

            // Precisamos de pelo menos 3 meses com valor para calcular uma média confiável
            if (count($valoresAnteriores) >= 3) {
                // Calculamos a média dos últimos valores
                $media = array_sum($valoresAnteriores) / count($valoresAnteriores);

                // Calculamos a variação percentual entre o valor atual e a média
                // Fórmula: ((atual - média) / média) * 100
                $variacaoPercentual = (($valorAtual - $media) / $media) * 100;

                // Se a variação for maior ou igual a 5% (para cima ou para baixo)...
                if (abs($variacaoPercentual) >= 5) {
                    // Definimos se foi aumento ou redução para melhorar a mensagem
                    $direcao = $variacaoPercentual > 0 ? 'aumento' : 'redução';

                    // Formatamos os valores para exibição (2 casas decimais)
                    $this->alertas[] = "[Variação Brusca em Desconto] Colaborador '$nome' (matrícula: $matricula) teve $direcao de " . number_format(abs($variacaoPercentual), 1) . "% em '$rubrica'. Média anterior: R$ " . number_format($media, 2) . ", Atual: R$ " . number_format($valorAtual, 2);
                }
            }
            // Se houver menos de 3 meses, não podemos confiar na média → ignoramos
        }
    }

    /**
     * Método para obter todos os alertas gerados.
     *
     * Útil para exibição ou exportação.
     *
     * @return array Lista de alertas
     */
    public function getAlertas()
    {
        return $this->alertas;
    }
}

// ===================================================================
// SIMULAÇÃO DE DADOS DE TESTE
// ===================================================================
//
// Foi criado um dataset fictício
// com situações que ativam as regras de validação.
//
// Observação: Em um cenário real, esses dados viriam de um banco de dados, CSV ou JSON.

$colaboradores = [
    // Colaborador 1: Recebeu um "ABONO" que não era pago há mais de 6 meses
    [
        'nome' => 'João Silva',
        'matricula' => '001',
        'cpf' => '123.456.789-09',
        'sexo' => 'M',
        'cargo' => 'Analista',
        'cargo_nivel' => 'Pleno',
        'dataadmissao' => '2020-01-15',
        'datarescisao' => '',
        'datanascimento' => '1985-06-20',
        'ge' => 'GE01',
        'rubricas' => [
            '2023-11' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2023-12' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-01' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-02' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-03' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-04' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-05' => ['rendimentos' => ['SALARIO' => 4000], 'descontos' => ['INSS' => 400]],
            '2024-06' => [
                'rendimentos' => ['SALARIO' => 4000, 'ABONO' => 500], // ABONO reaparece após 7 meses
                'descontos' => ['INSS' => 400, 'VA' => 200]
            ]
        ]
    ],
    // Colaborador 2: Desconto "VA" aumentou muito (de 300 para 500)
    [
        'nome' => 'Maria Souza',
        'matricula' => '002',
        'cpf' => '987.654.321-00',
        'sexo' => 'F',
        'cargo' => 'Coordenadora',
        'cargo_nivel' => 'Sênior',
        'dataadmissao' => '2019-03-10',
        'datarescisao' => '',
        'datanascimento' => '1978-08-15',
        'ge' => 'GE01',
        'rubricas' => [
            '2023-11' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2023-12' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-01' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-02' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-03' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-04' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-05' => ['rendimentos' => ['SALARIO' => 6000], 'descontos' => ['VA' => 300]],
            '2024-06' => [
                'rendimentos' => ['SALARIO' => 6000],
                'descontos' => ['VA' => 500] // Aumento de 66.7% → gera alerta
            ]
        ]
    ],
    // Colaborador 3: Sem problemas (para testar caso normal)
    [
        'nome' => 'Carlos Lima',
        'matricula' => '003',
        'cpf' => '111.222.333-44',
        'sexo' => 'M',
        'cargo' => 'Técnico',
        'cargo_nivel' => 'Júnior',
        'dataadmissao' => '2021-07-01',
        'datarescisao' => '',
        'datanascimento' => '1990-03-12',
        'ge' => 'GE02',
        'rubricas' => [
            '2023-11' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2023-12' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-01' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-02' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-03' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-04' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-05' => ['rendimentos' => ['SALARIO' => 2500], 'descontos' => ['INSS' => 250]],
            '2024-06' => [
                'rendimentos' => ['SALARIO' => 2500],
                'descontos' => ['INSS' => 240] // Variação de -4% → abaixo do limite de 5%
            ]
        ]
    ]
];



// ===================================================================
// EXECUÇÃO DA VALIDAÇÃO
// ===================================================================

// Criando uma instância do validador
$validador = new ValidadorFolha();

// Executando a validação com os dados simulados
$alertas = $validador->validar($colaboradores);

// ===================================================================
// EXIBIÇÃO DOS RESULTADOS
// ===================================================================

echo "<h2>Análise da Folha de Pagamento</h2>";

if (empty($alertas)) {
    echo "<p style='color: green;'> Nenhuma inconsistência encontrada.</p>";
} else {
    echo "<p style='color: red;'> Foram encontrados " . count($alertas) . " alertas:</p>";
    echo "<ul style='font-family: monospace; font-size: 14px; line-height: 1.6;'>";
    foreach ($alertas as $alerta) {
        echo "<li style='margin-bottom: 8px;'>$alerta</li>";
    }
    echo "</ul>";
}
