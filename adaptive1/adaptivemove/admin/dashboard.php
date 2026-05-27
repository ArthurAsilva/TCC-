<?php
$page_title = 'Painel de Admin';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (!isAdmin()) {
    header('Location: ../index.php');
    exit;
}

$message    = '';
$is_success = false;

// ── Processar ações POST com CSRF ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message    = 'Token CSRF inválido. Atualize a página e tente novamente.';
        $is_success = false;
    } else {
        if (isset($_POST['create_admin'])) {
            $admin_email    = trim($_POST['admin_email']    ?? '');
            $admin_password = trim($_POST['admin_password'] ?? '');
            $secret_key     = trim($_POST['secret_key']     ?? '');
            $result         = createAdminUser($admin_email, $admin_password, $secret_key);
            $message        = $result['message'];
            $is_success     = $result['success'];
        }

        if (isset($_POST['ban_user'])) {
            $uid  = (int)($_POST['user_id'] ?? 0);
            $stmt = $conn->prepare("UPDATE users SET status='banned' WHERE id=?");
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $stmt->close();
            $message    = 'Usuário banido com sucesso!';
            $is_success = true;
        }

        if (isset($_POST['delete_message'])) {
            $mid  = (int)($_POST['message_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM contact_messages WHERE id=?");
            $stmt->bind_param('i', $mid);
            $stmt->execute();
            $stmt->close();
            $message    = 'Mensagem deletada!';
            $is_success = true;
        }
    }
}

// ── Estatísticas ─────────────────────────────────────────────
$users_count    = (int)$conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
$workouts_count = (int)$conn->query("SELECT COUNT(*) AS c FROM workouts")->fetch_assoc()['c'];
$messages_count = (int)$conn->query("SELECT COUNT(*) AS c FROM contact_messages WHERE status='new'")->fetch_assoc()['c'];
$gyms_count     = (int)$conn->query("SELECT COUNT(*) AS c FROM gyms")->fetch_assoc()['c'];

// ── Usuários ─────────────────────────────────────────────────
$users_result    = $conn->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC LIMIT 20");
$messages_result = $conn->query("SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 20");

$csrf = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - AdaptiveMove</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .admin-container{min-height:calc(100vh - 80px);padding:3rem 0;animation:fadeIn .6s ease-in;}
        .admin-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:2rem;}
        .admin-header h1{color:var(--accent-bright);display:flex;align-items:center;gap:1rem;}
        .admin-badge{background:linear-gradient(135deg,#ff6b6b,#ff8787);color:#fff;padding:.5rem 1rem;border-radius:2rem;font-size:.85rem;font-weight:600;}
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:2rem;margin-bottom:3rem;}
        .stat-box{background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:1rem;padding:2rem;text-align:center;transition:var(--transition);}
        .stat-box:hover{border-color:var(--accent-bright);transform:translateY(-5px);}
        .stat-number{font-size:3rem;font-weight:800;color:var(--accent-bright);}
        .stat-label{color:var(--gray);margin-top:.5rem;}
        .admin-section{background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:1rem;padding:2rem;margin-bottom:2rem;}
        .admin-section h2{color:var(--accent-bright);margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem;}
        .admin-table{width:100%;border-collapse:collapse;}
        .admin-table th,.admin-table td{padding:1rem;text-align:left;border-bottom:1px solid rgba(0,212,255,.1);}
        .admin-table th{color:var(--accent-bright);font-weight:600;}
        .admin-table td{color:var(--ice);}
        .admin-table tr:hover td{background:rgba(0,212,255,.05);}
        .badge{padding:.25rem .75rem;border-radius:1rem;font-size:.75rem;font-weight:600;}
        .badge-admin{background:rgba(255,107,107,.2);color:#ff6b6b;}
        .badge-user{background:rgba(0,212,255,.2);color:var(--accent-bright);}
        .badge-trainer{background:rgba(76,175,80,.2);color:#4CAF50;}
        .badge-active{background:rgba(76,175,80,.2);color:#4CAF50;}
        .badge-banned{background:rgba(255,107,107,.2);color:#ff6b6b;}
        .btn-danger{background:rgba(255,107,107,.2);color:#ff6b6b;border:1px solid #ff6b6b;padding:.4rem .8rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;transition:var(--transition);}
        .btn-danger:hover{background:#ff6b6b;color:#fff;}
        .secret-section{background:rgba(255,107,107,.05);border:2px solid rgba(255,107,107,.2);border-radius:1rem;padding:2rem;margin-bottom:2rem;}
        .secret-section h2{color:#ff6b6b;margin-bottom:1.5rem;}
        .form-group{margin-bottom:1.5rem;}
        .form-group label{display:block;color:var(--ice);margin-bottom:.5rem;font-weight:500;}
        .form-group input{width:100%;padding:.75rem;background:rgba(0,212,255,.05);border:2px solid rgba(0,212,255,.2);border-radius:.5rem;color:var(--ice);}
        .form-group input:focus{outline:none;border-color:var(--accent-bright);}
        .btn-create-admin{padding:.75rem 1.5rem;background:linear-gradient(135deg,#ff6b6b,#ff8787);color:#fff;border:none;border-radius:.5rem;font-weight:600;cursor:pointer;transition:var(--transition);}
        .btn-create-admin:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(255,107,107,.4);}
        .alert{padding:1rem;border-radius:.5rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:.75rem;}
        .alert-success{background:rgba(76,175,80,.1);border:2px solid #4CAF50;color:#4CAF50;}
        .alert-error{background:rgba(255,0,0,.1);border:2px solid #ff6b6b;color:#ff6b6b;}
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <div class="admin-container">
        <div class="container">
            <div class="admin-header">
                <h1><i class="fas fa-crown"></i> Painel de Admin</h1>
                <span class="admin-badge"><i class="fas fa-shield-alt"></i> Admin</span>
            </div>

            <?php if ($message): ?>
                <div class="alert <?php echo $is_success ? 'alert-success' : 'alert-error'; ?>">
                    <i class="fas <?php echo $is_success ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <!-- Estatísticas -->
            <div class="stats-grid">
                <div class="stat-box"><div class="stat-number"><?php echo $users_count; ?></div><div class="stat-label">Usuários</div></div>
                <div class="stat-box"><div class="stat-number"><?php echo $workouts_count; ?></div><div class="stat-label">Treinos</div></div>
                <div class="stat-box"><div class="stat-number"><?php echo $messages_count; ?></div><div class="stat-label">Mensagens Novas</div></div>
                <div class="stat-box"><div class="stat-number"><?php echo $gyms_count; ?></div><div class="stat-label">Academias</div></div>
            </div>

            <!-- Usuários -->
            <div class="admin-section">
                <h2><i class="fas fa-users"></i> Usuários Recentes</h2>
                <table class="admin-table">
                    <thead><tr><th>ID</th><th>Nome</th><th>Email</th><th>Função</th><th>Status</th><th>Ação</th></tr></thead>
                    <tbody>
                    <?php while ($u = $users_result->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo (int)$u['id']; ?></td>
                            <td><?php echo htmlspecialchars($u['name']); ?></td>
                            <td><?php echo htmlspecialchars($u['email']); ?></td>
                            <td><span class="badge badge-<?php echo htmlspecialchars($u['role']); ?>"><?php echo htmlspecialchars(ucfirst($u['role'])); ?></span></td>
                            <td><span class="badge badge-<?php echo htmlspecialchars($u['status']); ?>"><?php echo htmlspecialchars(ucfirst($u['status'])); ?></span></td>
                            <td>
                                <?php if ($u['status'] !== 'banned'): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                    <button type="submit" name="ban_user" value="1" class="btn-danger"
                                            onclick="return confirm('Banir este usuário?')">
                                        <i class="fas fa-ban"></i> Banir
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mensagens de Contato -->
            <div class="admin-section">
                <h2><i class="fas fa-envelope"></i> Mensagens de Contato</h2>
                <table class="admin-table">
                    <thead><tr><th>Nome</th><th>Email</th><th>Assunto</th><th>Data</th><th>Ação</th></tr></thead>
                    <tbody>
                    <?php while ($msg = $messages_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($msg['name']); ?></td>
                            <td><?php echo htmlspecialchars($msg['email']); ?></td>
                            <td><?php echo htmlspecialchars(substr($msg['subject'], 0, 40)); ?>…</td>
                            <td><?php echo date('d/m/Y', strtotime($msg['created_at'])); ?></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                    <input type="hidden" name="message_id" value="<?php echo (int)$msg['id']; ?>">
                                    <button type="submit" name="delete_message" value="1" class="btn-danger"
                                            onclick="return confirm('Deletar esta mensagem?')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- Criar Admin -->
            <div class="secret-section">
                <h2><i class="fas fa-user-shield"></i> Criar Novo Admin</h2>
                <p style="color:var(--gray);margin-bottom:1.5rem;">
                    A chave secreta é lida da variável de ambiente <code>ADMIN_SECRET_KEY</code> do servidor.
                </p>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                    <div class="form-group">
                        <label>Email do novo admin:</label>
                        <input type="email" name="admin_email" required>
                    </div>
                    <div class="form-group">
                        <label>Senha:</label>
                        <input type="password" name="admin_password" required minlength="8">
                    </div>
                    <div class="form-group">
                        <label>Chave secreta:</label>
                        <input type="password" name="secret_key" required>
                    </div>
                    <button type="submit" name="create_admin" value="1" class="btn-create-admin">
                        <i class="fas fa-plus"></i> Criar Admin
                    </button>
                </form>
            </div>
        </div>
    </div>

    <?php include '../includes/footer.php'; ?>
</body>
</html>
