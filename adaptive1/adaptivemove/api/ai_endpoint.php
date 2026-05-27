<?php
/**
 * AdaptiveMove - Endpoint PHP que conecta ao servidor Python de IA
 * Rota: api/ai_endpoint.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

session_start_safe();

// Verificar se está logado
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Não autenticado']);
    exit;
}

$AI_SERVER = 'http://localhost:5001';

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? 'chat';

switch ($action) {
    case 'health':
        // Verificar se o servidor Python está rodando
        $ch = curl_init("$AI_SERVER/health");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || !$response) {
            echo json_encode([
                'success' => false,
                'online' => false,
                'message' => 'Servidor Python offline. Usando modo fallback.'
            ]);
        } else {
            $data = json_decode($response, true);
            $data['online'] = true;
            echo json_encode($data);
        }
        break;

    case 'chat':
        $message = trim($input['message'] ?? '');
        $history = $input['history'] ?? [];

        if (empty($message)) {
            echo json_encode(['success' => false, 'error' => 'Mensagem vazia']);
            exit;
        }

        // Tentar chamar servidor Python
        $ch = curl_init("$AI_SERVER/chat");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['message' => $message, 'history' => $history]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || !$response || $httpCode !== 200) {
            // Fallback: respostas inteligentes offline
            $ai_response = getFallbackResponse($message);
            echo json_encode([
                'success' => true,
                'response' => $ai_response,
                'fallback' => true,
                'message' => 'Servidor Python offline. Resposta automática ativa.'
            ]);
        } else {
            // Salvar no banco de dados
            $user_id = (int)$_SESSION['user_id'];
            $msg_escaped = $conn->real_escape_string($message);
            $response_data = json_decode($response, true);
            $ai_text = $conn->real_escape_string($response_data['response'] ?? '');

            // Salvar histórico (se tabela existir)
            $conn->query("INSERT IGNORE INTO ai_chat_logs (user_id, user_message, ai_response) 
                          VALUES ($user_id, '$msg_escaped', '$ai_text')");

            echo $response;
        }
        break;

    case 'workout_plan':
        $goal = $input['goal'] ?? 'saúde geral';
        $level = $input['level'] ?? 'iniciante';
        $days = (int)($input['days'] ?? 3);
        $restrictions = $input['restrictions'] ?? '';

        $ch = curl_init("$AI_SERVER/workout-plan");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(compact('goal', 'level', 'days', 'restrictions')),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || !$response) {
            echo json_encode(['success' => false, 'error' => 'Servidor IA indisponível']);
        } else {
            echo $response;
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Ação inválida']);
}

/**
 * Respostas automáticas quando servidor Python está offline
 */
function getFallbackResponse($message) {
    $message = strtolower($message);
    
    $responses = [
        ['keywords' => ['oi', 'olá', 'ola', 'hey', 'bom dia', 'boa tarde', 'boa noite'],
         'response' => "Olá! 👋 Sou o FitBot da AdaptiveMove! Estou aqui para ajudar com seus objetivos fitness. Como posso te ajudar hoje?"],
        
        ['keywords' => ['treino', 'exercício', 'musculação', 'academia'],
         'response' => "💪 Ótimo que você está pensando em treinar! Para um treino eficiente, lembre-se: consistência é a chave. Você pode marcar seus treinos no **Calendário** da plataforma. Quer uma dica de treino específica?"],
        
        ['keywords' => ['plano', 'preço', 'valor', 'assinar', 'premium', 'elite', 'básico'],
         'response' => "🎯 Temos 3 planos perfeitos para você:\n\n• **Básico** (R$99/mês): Acesso à academia, aulas em grupo, app\n• **Premium** (R$199/mês): Tudo do Básico + personal trainer + nutrição\n• **Elite** (R$299/mês): Tudo do Premium + suporte 24/7 + massagem\n\nQuer conhecer mais detalhes? Acesse a página de Planos! 🚀"],
        
        ['keywords' => ['emagrecer', 'perder peso', 'gordura'],
         'response' => "🔥 Para emagrecer de forma saudável, combine: treinos cardio + musculação + dieta balanceada. O segredo é criar um déficit calórico moderado (-300 a -500 kcal/dia). Use nosso Calendário para programar seus treinos e manter consistência!"],
        
        ['keywords' => ['ganhar massa', 'hipertrofia', 'músculo'],
         'response' => "💪 Para hipertrofia, foque em: progressão de carga, volume adequado (10-20 séries/músculo/semana) e proteína suficiente (1.6-2.2g/kg de peso). Descanse bem — é dormindo que os músculos crescem! 😴"],
        
        ['keywords' => ['nutrição', 'dieta', 'alimentação', 'comer', 'proteína'],
         'response' => "🥗 Uma alimentação fitness equilibrada deve ter: proteínas magras (frango, peixe, ovos), carboidratos complexos (arroz integral, batata doce), gorduras boas (abacate, azeite) e muitas verduras. Hidrate-se bem: 35ml/kg de peso por dia!"],
        
        ['keywords' => ['dor', 'lesão', 'machucado'],
         'response' => "⚠️ Se sentir dor durante o exercício, pare imediatamente! Para lesões, consulte sempre um médico ou fisioterapeuta antes de voltar aos treinos. Sua saúde é a prioridade #1! 🏥"],
        
        ['keywords' => ['academia', 'mapa', 'localização', 'perto'],
         'response' => "📍 Para encontrar academias parceiras AdaptiveMove próximas a você, acesse o **Mapa de Academias** no menu! Usamos sua localização GPS para mostrar as opções mais próximas com avaliações e horários."],
    ];
    
    foreach ($responses as $item) {
        foreach ($item['keywords'] as $keyword) {
            if (strpos($message, $keyword) !== false) {
                return $item['response'];
            }
        }
    }
    
    return "Oi! 🤖 Recebi sua mensagem. Para uma resposta mais detalhada, certifique-se de que o servidor de IA Python está rodando (`python api/ai_chat.py`). Enquanto isso, posso ajudar com dúvidas sobre treinos, planos, nutrição e uso da plataforma! 💪";
}

function session_start_safe() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}
?>
