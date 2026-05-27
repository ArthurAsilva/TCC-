<?php
/**
 * api/ai_chat.php
 * Endpoint intermediário que chama a API Anthropic com a chave de servidor.
 * Nunca expõe a chave para o navegador.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Não autenticado']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true);

// Verificar CSRF
if (!verifyCsrfToken($body['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['error' => 'Token CSRF inválido']);
    exit;
}

$message   = trim($body['message']   ?? '');
$ticket_id = (int)($body['ticket_id'] ?? 0);

if ($message === '' || $ticket_id === 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Dados inválidos']);
    exit;
}

$api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
if (empty($api_key)) {
    // Retorna fallback simulado se chave não configurada
    $fallbacks = [
        'Olá! Entendi sua dúvida. Pode me dar mais detalhes para eu ajudar melhor?',
        'Obrigado pelo contato! Estou verificando as informações.',
        'Compreendi! Vou verificar isso e te dar uma resposta breve.',
    ];
    echo json_encode(['reply' => $fallbacks[array_rand($fallbacks)]]);
    exit;
}

// Buscar contexto do ticket
$stmt = $conn->prepare("SELECT subject, description FROM support_tickets WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $ticket_id);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Buscar histórico de mensagens (últimas 10)
$stmt = $conn->prepare(
    "SELECT message, message_type FROM support_messages
     WHERE ticket_id = ? ORDER BY created_at DESC LIMIT 10"
);
$stmt->bind_param('i', $ticket_id);
$stmt->execute();
$rows = array_reverse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
$stmt->close();

// Montar histórico para a API
$history = [];
foreach ($rows as $row) {
    $role = $row['message_type'] === 'user' ? 'user' : 'assistant';
    $history[] = ['role' => $role, 'content' => $row['message']];
}

// Garantir que termina com mensagem do usuário
if (empty($history) || end($history)['role'] !== 'user') {
    $history[] = ['role' => 'user', 'content' => $message];
}

$system_prompt = "Você é o assistente de suporte da AdaptiveMove, uma plataforma de academia online. " .
    "Responda em português, de forma amigável e objetiva. " .
    "Ajude com dúvidas sobre treinos, planos, assinatura, perfil e uso da plataforma. " .
    "Se a dúvida for muito específica ou técnica, sugira que o usuário aguarde contato de um atendente humano. " .
    "Contexto do ticket: Assunto: \"" . ($ticket['subject'] ?? '') . "\". " .
    "Descrição inicial: \"" . ($ticket['description'] ?? '') . "\".";

// Chamar API Anthropic
$payload = [
    'model'      => 'claude-sonnet-4-20250514',
    'max_tokens' => 512,
    'system'     => $system_prompt,
    'messages'   => $history,
];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'x-api-key: ' . $api_key,
        'anthropic-version: 2023-06-01',
    ],
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_TIMEOUT        => 30,
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200) {
    error_log('Anthropic API error: ' . $response);
    echo json_encode(['reply' => 'Desculpe, não consegui processar sua solicitação agora. Tente novamente em instantes.']);
    exit;
}

$data  = json_decode($response, true);
$reply = $data['content'][0]['text'] ?? 'Sem resposta da IA.';

echo json_encode(['reply' => $reply]);
?>
