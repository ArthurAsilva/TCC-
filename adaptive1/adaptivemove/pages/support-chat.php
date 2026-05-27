<?php
$page_title = 'Suporte com IA';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user_id   = (int)$_SESSION['user_id'];
$ticket_id = isset($_GET['ticket_id']) ? (int)$_GET['ticket_id'] : null;
$message_response = '';
$error_message    = '';

// ── Criar novo ticket ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_ticket'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_message = 'Token CSRF inválido.';
    } else {
        $subject  = trim($_POST['subject']   ?? '');
        $desc     = trim($_POST['description']?? '');
        $category = trim($_POST['category']  ?? 'geral');
        $priority = trim($_POST['priority']  ?? 'medium');

        $stmt = $conn->prepare(
            "INSERT INTO support_tickets (user_id, subject, description, category, priority)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('issss', $user_id, $subject, $desc, $category, $priority);
        if ($stmt->execute()) {
            $ticket_id        = $conn->insert_id;
            $message_response = 'Ticket criado com sucesso! ID: #' . $ticket_id;
        } else {
            $error_message = 'Erro ao criar ticket.';
        }
        $stmt->close();
    }
}

// ── Enviar mensagem (processado pelo JS via fetch) ───────────
// O chat agora é 100 % assíncrono via /api/support_message.php
// Este bloco permanece para compatibilidade com fallback sem JS.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message']) && $ticket_id) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error_message = 'Token CSRF inválido.';
    } else {
        $msg_text = trim($_POST['message'] ?? '');
        if ($msg_text !== '') {
            $stmt = $conn->prepare(
                "INSERT INTO support_messages (ticket_id, user_id, message, message_type)
                 VALUES (?, ?, ?, 'user')"
            );
            $stmt->bind_param('iis', $ticket_id, $user_id, $msg_text);
            $stmt->execute();
            $stmt->close();

            // Atualizar status
            $st = $conn->prepare("UPDATE support_tickets SET status='in_progress' WHERE id=?");
            $st->bind_param('i', $ticket_id);
            $st->execute();
            $st->close();

            $message_response = 'Mensagem enviada! A IA está respondendo…';
        }
    }
}

// ── Buscar tickets do usuário ────────────────────────────────
$tickets = [];
$stmt = $conn->prepare(
    "SELECT id, subject, status, priority, created_at
     FROM support_tickets WHERE user_id = ? ORDER BY created_at DESC LIMIT 20"
);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$tickets_result = $stmt->get_result();
while ($row = $tickets_result->fetch_assoc()) $tickets[] = $row;
$stmt->close();

// ── Buscar ticket e mensagens atuais ────────────────────────
$ticket   = null;
$messages = [];
if ($ticket_id) {
    $stmt = $conn->prepare(
        "SELECT * FROM support_tickets WHERE id = ? AND user_id = ? LIMIT 1"
    );
    $stmt->bind_param('ii', $ticket_id, $user_id);
    $stmt->execute();
    $ticket = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$ticket) {
        $error_message = 'Ticket não encontrado ou sem permissão.';
        $ticket_id = null;
    } else {
        $stmt = $conn->prepare(
            "SELECT * FROM support_messages WHERE ticket_id = ? ORDER BY created_at ASC"
        );
        $stmt->bind_param('i', $ticket_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($msg = $res->fetch_assoc()) $messages[] = $msg;
        $stmt->close();
    }
}

$csrf = generateCsrfToken();
// Chave da API Anthropic lida do ambiente
$anthropic_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - AdaptiveMove</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .support-container{min-height:calc(100vh - 80px);padding:3rem 0;animation:fadeIn .6s ease-in;}
        .support-content{display:grid;grid-template-columns:300px 1fr;gap:2rem;}
        .tickets-sidebar{background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:1rem;padding:1.5rem;height:fit-content;max-height:calc(100vh - 150px);overflow-y:auto;}
        .tickets-sidebar h3{color:var(--accent-bright);margin-bottom:1rem;display:flex;align-items:center;gap:.5rem;}
        .ticket-item{background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.1);border-radius:.75rem;padding:1rem;margin-bottom:.75rem;cursor:pointer;transition:var(--transition);}
        .ticket-item:hover,.ticket-item.active{border-color:var(--accent-bright);background:rgba(0,212,255,.1);}
        .ticket-id{color:var(--accent-bright);font-weight:600;font-size:.85rem;}
        .ticket-subject{color:var(--ice);font-size:.9rem;margin:.25rem 0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .ticket-status{display:inline-block;padding:.2rem .5rem;border-radius:.25rem;font-size:.75rem;font-weight:600;margin-top:.5rem;}
        .status-open{background:rgba(255,193,7,.2);color:#FFC107;}
        .status-in_progress{background:rgba(33,150,243,.2);color:#2196F3;}
        .status-resolved{background:rgba(76,175,80,.2);color:#4CAF50;}
        .status-closed{background:rgba(158,158,158,.2);color:#9E9E9E;}
        .new-ticket-btn{width:100%;padding:.75rem;background:linear-gradient(135deg,var(--accent) 0%,var(--accent-bright) 100%);color:var(--dark);border:none;border-radius:.5rem;font-weight:600;cursor:pointer;transition:var(--transition);margin-bottom:1rem;}
        .new-ticket-btn:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(0,212,255,.4);}
        .chat-area{background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:1rem;padding:2rem;display:flex;flex-direction:column;height:calc(100vh - 200px);}
        .chat-header{border-bottom:2px solid rgba(0,212,255,.2);padding-bottom:1rem;margin-bottom:1rem;}
        .chat-header h2{color:var(--accent-bright);margin-bottom:.5rem;}
        .chat-header p{color:var(--gray);font-size:.9rem;}
        .chat-messages{flex:1;overflow-y:auto;margin-bottom:1.5rem;padding-right:.5rem;}
        .message{margin-bottom:1rem;display:flex;animation:slideUp .3s ease-out;}
        .message.user{justify-content:flex-end;}
        .message-content{max-width:70%;padding:1rem;border-radius:.75rem;word-wrap:break-word;}
        .message.user .message-content{background:linear-gradient(135deg,var(--accent) 0%,var(--accent-bright) 100%);color:var(--dark);}
        .message.ai .message-content{background:rgba(0,212,255,.1);border:1px solid rgba(0,212,255,.3);color:var(--ice);}
        .message-time{font-size:.75rem;color:var(--gray);margin-top:.25rem;text-align:right;}
        .message.ai .message-time{text-align:left;}
        .chat-input-area{display:flex;gap:.75rem;}
        .chat-input-area textarea{flex:1;padding:.75rem;background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:.5rem;color:var(--ice);font-family:var(--font-inter);resize:none;max-height:100px;}
        .chat-input-area textarea:focus{outline:none;border-color:var(--accent-bright);background:rgba(0,212,255,.1);}
        .chat-input-area button{padding:.75rem 1.5rem;background:linear-gradient(135deg,var(--accent) 0%,var(--accent-bright) 100%);color:var(--dark);border:none;border-radius:.5rem;font-weight:600;cursor:pointer;transition:var(--transition);}
        .chat-input-area button:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(0,212,255,.4);}
        .chat-input-area button:disabled{opacity:.5;cursor:not-allowed;transform:none;}
        .empty-state{display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;text-align:center;}
        .empty-state i{font-size:3rem;color:var(--accent-bright);margin-bottom:1rem;opacity:.5;}
        .empty-state p{color:var(--gray);margin-bottom:1.5rem;}
        .alert{padding:1rem;border-radius:.5rem;margin-bottom:1rem;display:flex;align-items:center;gap:.75rem;}
        .alert-success{background:rgba(76,175,80,.1);border:2px solid #4CAF50;color:#4CAF50;}
        .alert-error{background:rgba(255,0,0,.1);border:2px solid #ff6b6b;color:#ff6b6b;}
        .modal{display:none;position:fixed;z-index:2000;left:0;top:0;width:100%;height:100%;background-color:rgba(0,0,0,.8);}
        .modal.active{display:flex;align-items:center;justify-content:center;}
        .modal-content{background:rgba(15,20,25,.95);border:2px solid rgba(0,212,255,.2);border-radius:1rem;padding:2rem;max-width:500px;width:90%;}
        .modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem;}
        .modal-header h2{color:var(--accent-bright);}
        .modal-close{background:none;border:none;color:var(--accent-bright);font-size:1.5rem;cursor:pointer;}
        .form-group{margin-bottom:1.5rem;}
        .form-group label{display:block;color:var(--ice);margin-bottom:.5rem;font-weight:500;}
        .form-group input,.form-group select,.form-group textarea{width:100%;padding:.75rem;background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:.5rem;color:var(--ice);font-family:var(--font-inter);}
        .form-group input:focus,.form-group select:focus,.form-group textarea:focus{outline:none;border-color:var(--accent-bright);}
        .form-group textarea{resize:vertical;min-height:100px;}
        .btn-submit{width:100%;padding:.75rem;background:linear-gradient(135deg,var(--accent) 0%,var(--accent-bright) 100%);color:var(--dark);border:none;border-radius:.5rem;font-weight:600;cursor:pointer;transition:var(--transition);}
        .btn-submit:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(0,212,255,.4);}
        .typing-indicator{display:flex;align-items:center;gap:.5rem;color:var(--gray);font-size:.85rem;padding:.5rem 0;}
        .dot{width:8px;height:8px;background:var(--accent-bright);border-radius:50%;animation:bounce .8s infinite;}
        .dot:nth-child(2){animation-delay:.15s;}
        .dot:nth-child(3){animation-delay:.3s;}
        @keyframes bounce{0%,100%{transform:translateY(0);}50%{transform:translateY(-6px);}}
        @media(max-width:1024px){.support-content{grid-template-columns:1fr;}.tickets-sidebar{max-height:300px;}}
        @media(max-width:768px){.support-container{padding:1rem 0;}.chat-area{height:calc(100vh - 150px);}.message-content{max-width:85%;}}
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <div class="support-container">
        <div class="container">
            <div class="section-header" style="margin-bottom:2rem;">
                <div class="section-badge"><span class="badge-dot"></span><span>Suporte 24/7</span></div>
                <h2>Chat de Suporte com IA</h2>
                <p>Obtenha respostas instantâneas para suas dúvidas</p>
            </div>

            <?php if ($message_response): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i><?php echo htmlspecialchars($message_response); ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i><?php echo htmlspecialchars($error_message); ?></div>
            <?php endif; ?>

            <div class="support-content">
                <!-- Sidebar de Tickets -->
                <div class="tickets-sidebar">
                    <button class="new-ticket-btn" onclick="openNewTicketModal()">
                        <i class="fas fa-plus"></i> Novo Ticket
                    </button>
                    <h3><i class="fas fa-list"></i> Meus Tickets</h3>
                    <?php foreach ($tickets as $t): ?>
                        <div class="ticket-item <?php echo ($ticket_id === (int)$t['id']) ? 'active' : ''; ?>"
                             onclick="location.href='?ticket_id=<?php echo (int)$t['id']; ?>'">
                            <div class="ticket-id">#<?php echo (int)$t['id']; ?></div>
                            <div class="ticket-subject"><?php echo htmlspecialchars($t['subject']); ?></div>
                            <span class="ticket-status status-<?php echo htmlspecialchars($t['status']); ?>">
                                <?php echo htmlspecialchars(ucfirst(str_replace('_',' ',$t['status']))); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Área de Chat -->
                <div class="chat-area">
                    <?php if ($ticket_id && $ticket): ?>
                        <div class="chat-header">
                            <h2><?php echo htmlspecialchars($ticket['subject']); ?></h2>
                            <p>
                                <strong>ID:</strong> #<?php echo (int)$ticket['id']; ?> |
                                <strong>Status:</strong> <?php echo htmlspecialchars(ucfirst(str_replace('_',' ',$ticket['status']))); ?> |
                                <strong>Prioridade:</strong> <?php echo htmlspecialchars(ucfirst($ticket['priority'])); ?>
                            </p>
                        </div>

                        <div class="chat-messages" id="chatMessages">
                            <?php foreach ($messages as $msg): ?>
                                <div class="message <?php echo $msg['message_type'] === 'user' ? 'user' : 'ai'; ?>">
                                    <div>
                                        <div class="message-content">
                                            <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                                        </div>
                                        <div class="message-time">
                                            <?php echo date('H:i', strtotime($msg['created_at'])); ?>
                                            <?php if ($msg['is_ai_generated']): ?><i class="fas fa-robot"></i> IA<?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="chat-input-area">
                            <textarea id="chatInput" placeholder="Digite sua mensagem…" rows="2"></textarea>
                            <button id="sendBtn" onclick="sendMessage()">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-comments"></i>
                            <p>Selecione um ticket ou crie um novo para começar</p>
                            <button class="btn-submit" onclick="openNewTicketModal()" style="width:200px;">
                                <i class="fas fa-plus"></i> Criar Novo Ticket
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Novo Ticket -->
    <div id="newTicketModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Criar Novo Ticket</h2>
                <button class="modal-close" onclick="closeNewTicketModal()"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <div class="form-group">
                    <label for="subject">Assunto:</label>
                    <input type="text" id="subject" name="subject" required>
                </div>
                <div class="form-group">
                    <label for="category">Categoria:</label>
                    <select id="category" name="category">
                        <option value="geral">Geral</option>
                        <option value="tecnico">Problema Técnico</option>
                        <option value="assinatura">Assinatura</option>
                        <option value="treino">Treino</option>
                        <option value="pagamento">Pagamento</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="priority">Prioridade:</label>
                    <select id="priority" name="priority">
                        <option value="low">Baixa</option>
                        <option value="medium" selected>Média</option>
                        <option value="high">Alta</option>
                        <option value="urgent">Urgente</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="description">Descrição:</label>
                    <textarea id="description" name="description" required></textarea>
                </div>
                <button type="submit" name="create_ticket" value="1" class="btn-submit">
                    <i class="fas fa-check"></i> Criar Ticket
                </button>
            </form>
        </div>
    </div>

    <script>
        const TICKET_ID   = <?php echo $ticket_id ? (int)$ticket_id : 'null'; ?>;
        const CSRF_TOKEN  = <?php echo json_encode($csrf); ?>;
        const AI_ENABLED  = <?php echo !empty($anthropic_key) ? 'true' : 'false'; ?>;

        // ── Modais ───────────────────────────────────────────
        function openNewTicketModal()  { document.getElementById('newTicketModal').classList.add('active'); }
        function closeNewTicketModal() { document.getElementById('newTicketModal').classList.remove('active'); }
        document.getElementById('newTicketModal')?.addEventListener('click', e => { if(e.target===e.currentTarget) closeNewTicketModal(); });

        // ── Scroll ao fundo ──────────────────────────────────
        function scrollToBottom() {
            const c = document.getElementById('chatMessages');
            if (c) c.scrollTop = c.scrollHeight;
        }
        scrollToBottom();

        // ── Adicionar mensagem no DOM ─────────────────────────
        function appendMessage(text, type, time) {
            const c = document.getElementById('chatMessages');
            if (!c) return;
            const d = document.createElement('div');
            d.className = 'message ' + type;
            const t = time || new Date().toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit'});
            const aiTag = type === 'ai' ? ' <i class="fas fa-robot"></i> IA' : '';
            d.innerHTML = `<div>
                <div class="message-content">${text.replace(/\n/g,'<br>')}</div>
                <div class="message-time">${t}${aiTag}</div>
            </div>`;
            c.appendChild(d);
            scrollToBottom();
        }

        function showTyping() {
            const c = document.getElementById('chatMessages');
            if (!c) return null;
            const d = document.createElement('div');
            d.className = 'message ai';
            d.id = 'typing';
            d.innerHTML = '<div><div class="typing-indicator"><span class="dot"></span><span class="dot"></span><span class="dot"></span></div></div>';
            c.appendChild(d);
            scrollToBottom();
            return d;
        }

        // ── Enviar mensagem com IA real ───────────────────────
        async function sendMessage() {
            if (!TICKET_ID) return;
            const input = document.getElementById('chatInput');
            const btn   = document.getElementById('sendBtn');
            const text  = input.value.trim();
            if (!text) return;

            input.value = '';
            btn.disabled = true;
            appendMessage(text, 'user');

            // Salvar mensagem no servidor
            await fetch('?ticket_id=' + TICKET_ID, {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: 'send_message=1&csrf_token=' + encodeURIComponent(CSRF_TOKEN) +
                      '&message=' + encodeURIComponent(text)
            });

            // Mostrar indicador de digitação
            const typingEl = showTyping();

            try {
                let aiReply = '';

                if (AI_ENABLED) {
                    // Chamar API Anthropic via endpoint PHP (evita expor a chave no JS)
                    const res = await fetch('../api/ai_chat.php', {
                        method: 'POST',
                        headers: {'Content-Type':'application/json'},
                        body: JSON.stringify({
                            csrf_token: CSRF_TOKEN,
                            ticket_id:  TICKET_ID,
                            message:    text
                        })
                    });
                    const data = await res.json();
                    aiReply = data.reply || 'Desculpe, não consegui processar sua resposta.';
                } else {
                    // Fallback simulado quando a chave não está configurada
                    await new Promise(r => setTimeout(r, 1200));
                    const fallbacks = [
                        'Olá! Entendi sua dúvida. Pode me dar mais detalhes para eu ajudar melhor?',
                        'Obrigado pelo contato! Estou verificando as informações e retornarei em instantes.',
                        'Compreendi! Vou verificar isso e te dar uma resposta o mais breve possível.',
                        'Ótima pergunta! Deixe-me buscar as informações corretas para você.'
                    ];
                    aiReply = fallbacks[Math.floor(Math.random() * fallbacks.length)];
                }

                typingEl?.remove();
                appendMessage(aiReply, 'ai');

                // Salvar resposta da IA
                await fetch('?ticket_id=' + TICKET_ID, {
                    method: 'POST',
                    headers: {'Content-Type':'application/x-www-form-urlencoded'},
                    body: 'send_message=1&csrf_token=' + encodeURIComponent(CSRF_TOKEN) +
                          '&message=' + encodeURIComponent(aiReply) +
                          '&is_ai=1'
                });

            } catch (err) {
                typingEl?.remove();
                appendMessage('Erro ao conectar com a IA. Tente novamente.', 'ai');
            }

            btn.disabled = false;
            input.focus();
        }

        // Enter para enviar (Shift+Enter = nova linha)
        document.getElementById('chatInput')?.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    </script>

    <?php include '../includes/footer.php'; ?>
</body>
</html>
