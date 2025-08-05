<?php
/**
 * Função responsável por traduzir um texto usando a API do LibreTranslate
 * 
 * @param string $texto Texto a ser traduzido
 * @param string $de Idioma de origem (padrão: 'en')
 * @param string $para Idioma de destino (padrão: 'pt')
 * @return string Texto traduzido ou original em caso de erro
 */
function traduzir($texto, $de = 'en', $para = 'pt') {
    // Valida se o texto não está vazio
    if (empty(trim($texto))) {
        return $texto;
    }
    
    // URL da API de tradução
    $url = "https://libretranslate.de/translate";
    
    // Parâmetros para a API
    $dados = [
        'q' => $texto,
        'source' => $de,
        'target' => $para,
        'format' => 'text'
    ];
    
    // Inicializa cURL
    $ch = curl_init($url);
    
    // Configurações da requisição
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($dados),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: PHP LibreTranslate Client'
        ],
        CURLOPT_TIMEOUT => 30, // Timeout de 30 segundos
        CURLOPT_CONNECTTIMEOUT => 10, // Timeout de conexão
        CURLOPT_SSL_VERIFYPEER => true // Verificação SSL
    ]);
    
    // Executa a requisição
    $resposta = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro = curl_error($ch);
    
    // Fecha conexão cURL
    curl_close($ch);
    
    // Verifica se houve erro na requisição
    if ($resposta === false || !empty($erro)) {
        error_log("Erro cURL: " . $erro);
        return $texto; // Retorna texto original
    }
    
    // Verifica código HTTP
    if ($httpCode !== 200) {
        error_log("Erro HTTP: " . $httpCode . " - Resposta: " . $resposta);
        return $texto;
    }
    
    // Decodifica JSON
    $resultado = json_decode($resposta, true);
    
    // Verifica se a decodificação foi bem-sucedida
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("Erro JSON: " . json_last_error_msg());
        return $texto;
    }
    
    // Retorna texto traduzido ou original
    return $resultado['translatedText'] ?? $texto;
}

/**
 * Função principal para processar o arquivo de localização
 */
function processarLocalizacao() {
    $arquivoOrigem = 'localization_en.xml';
    $arquivoDestino = 'localization_pt.xml';
    
    // Verifica se o arquivo existe
    if (!file_exists($arquivoOrigem)) {
        die("Erro: Arquivo '$arquivoOrigem' não encontrado.\n");
    }
    
    // Cria instância do DOMDocument
    $xml = new DOMDocument('1.0', 'UTF-8');
    $xml->preserveWhiteSpace = false; // Remove espaços extras
    $xml->formatOutput = true; // Formata a saída
    
    // Carrega o arquivo XML
    if (!$xml->load($arquivoOrigem)) {
        die("Erro: Não foi possível carregar o arquivo XML.\n");
    }
    
    // Cria XPath
    $xpath = new DOMXPath($xml);    
    // Registra namespace se necessário
    $xpath->registerNamespace('ns', 'http://nasajon.com/schemas/localization.xsd');
    
    // Busca elementos string
    $strings = $xpath->query('//ns:string');    
    if ($strings->length === 0) {
        // Tenta buscar sem namespace
        $strings = $xpath->query('//string');
    }
    
    $totalStrings = $strings->length;
    $processadas = 0;    
    echo "Iniciando tradução de $totalStrings strings...\n";    
    // Processa cada string
    foreach ($strings as $index => $string) {
        $textoOriginal = trim($string->nodeValue);
        
        if (!empty($textoOriginal)) {
            echo "Traduzindo ($index/$totalStrings): " . substr($textoOriginal, 0, 50) . "...\n";            
            // Traduz o texto
            $traduzido = traduzir($textoOriginal);
            
            // Atualiza o conteúdo (sem htmlspecialchars - o DOM faz automaticamente)
            $string->nodeValue = $traduzido;            
            $processadas++;            
            // Aguarda 500ms para evitar sobrecarga na API
            usleep(500000);
        }
    }
    
    // Salva o arquivo traduzido
    if ($xml->save($arquivoDestino)) {
        echo "Tradução concluída! $processadas strings processadas.\n";
        echo "Arquivo salvo como: $arquivoDestino\n";
    } else {
        die("Erro: Não foi possível salvar o arquivo traduzido.\n");
    }
}

// Executa o processamento
try {
    processarLocalizacao();
} catch (Exception $e) {
    die("Erro fatal: " . $e->getMessage() . "\n");
}
