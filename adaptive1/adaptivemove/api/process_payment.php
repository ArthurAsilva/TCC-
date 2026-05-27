<?php
/**
 * AdaptiveMove - Processamento de Pagamentos
 * Simula integração com gateway de pagamento (MercadoPago/Stripe)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Não autenticado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método inválido']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $input['action'] ?? 'subscribe';
$user_id = (int)$_SESSION['user_id'];

switch ($action) {
    case 'subscribe':
        $plan_id = (int)($input['plan_id'] ?? 0);
        $payment_method = $input['payment_method'] ?? 'credit_card';
        $card_number = $input['card_number'] ?? '';
        $card_name = $input['card_name'] ?? '';
        $card_expiry = $input['card_expiry'] ?? '';
        $card_cvv = $input['card_cvv'] ?? '';

        if (!$plan_id) {
            echo json_encode(['success' => false, 'error' => 'Plano inválido']);
            exit;
        }

        // Buscar plano
        $plan_result = $conn->query("SELECT * FROM plans WHERE id = $plan_id");
        if (!$plan_result || $plan_result->num_rows === 0) {
            echo json_encode(['success' => false, 'error' => 'Plano não encontrado']);
            exit;
        }
        $plan = $plan_result->fetch_assoc();

        // Validação básica do cartão (simulação)
        if ($payment_method === 'credit_card') {
            $card_clean = preg_replace('/\D/', '', $card_number);
            if (strlen($card_clean) < 13) {
                echo json_encode(['success' => false, 'error' => 'Número de cartão inválido']);
                exit;
            }
        }

        // Verificar assinatura ativa
        $existing = $conn->query("SELECT id FROM subscriptions WHERE user_id = $user_id AND status = 'active'");
        if ($existing && $existing->num_rows > 0) {
            // Cancelar assinatura anterior
            $conn->query("UPDATE subscriptions SET status = 'cancelled' WHERE user_id = $user_id AND status = 'active'");
        }

        // Criar pagamento
        $amount = (float)$plan['price'];
        $payment_status = 'approved'; // Simula aprovação
        $transaction_id = 'AM-' . strtoupper(uniqid()) . '-' . time();

        $payment_method_esc = $conn->real_escape_string($payment_method);
        $transaction_esc = $conn->real_escape_string($transaction_id);

        $payment_sql = "INSERT INTO payments (user_id, plan_id, amount, payment_method, status, transaction_id) 
                        VALUES ($user_id, $plan_id, $amount, '$payment_method_esc', '$payment_status', '$transaction_esc')";
        
        if (!$conn->query($payment_sql)) {
            echo json_encode(['success' => false, 'error' => 'Erro ao registrar pagamento: ' . $conn->error]);
            exit;
        }

        // Criar assinatura
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d', strtotime('+30 days'));
        $duration = (int)($plan['duration'] ?? 30);
        $end_date = date('Y-m-d', strtotime("+$duration days"));

        $sub_sql = "INSERT INTO subscriptions (user_id, plan_id, start_date, end_date, status) 
                    VALUES ($user_id, $plan_id, '$start_date', '$end_date', 'active')";
        
        if (!$conn->query($sub_sql)) {
            echo json_encode(['success' => false, 'error' => 'Erro ao criar assinatura']);
            exit;
        }

        // Atualizar role do usuário para premium se necessário
        if ($plan_id >= 2) {
            $conn->query("UPDATE users SET plan_id = $plan_id WHERE id = $user_id");
        }

        echo json_encode([
            'success' => true,
            'message' => "Assinatura do plano {$plan['name']} ativada com sucesso!",
            'transaction_id' => $transaction_id,
            'plan' => $plan['name'],
            'price' => number_format($amount, 2, ',', '.'),
            'valid_until' => date('d/m/Y', strtotime($end_date)),
            'payment_status' => $payment_status
        ]);
        break;

    case 'cancel':
        $conn->query("UPDATE subscriptions SET status = 'cancelled' WHERE user_id = $user_id AND status = 'active'");
        echo json_encode(['success' => true, 'message' => 'Assinatura cancelada com sucesso']);
        break;

    case 'status':
        $sub = $conn->query("SELECT s.*, p.name as plan_name, p.price, p.features 
                             FROM subscriptions s 
                             JOIN plans p ON s.plan_id = p.id 
                             WHERE s.user_id = $user_id AND s.status = 'active' 
                             ORDER BY s.created_at DESC LIMIT 1");
        
        if ($sub && $sub->num_rows > 0) {
            $data = $sub->fetch_assoc();
            echo json_encode(['success' => true, 'has_subscription' => true, 'subscription' => $data]);
        } else {
            echo json_encode(['success' => true, 'has_subscription' => false]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Ação inválida']);
}
?>
