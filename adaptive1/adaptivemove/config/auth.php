<?php
session_start();

// ── Login ────────────────────────────────────────────────────
function login($email, $password) {
    global $conn;

    $stmt = $conn->prepare(
        "SELECT id, name, email, password, role, profile_image
         FROM users
         WHERE email = ? AND status = 'active'
         LIMIT 1"
    );
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows === 0) return false;

    $user = $result->fetch_assoc();

    if (!password_verify($password, $user['password'])) return false;

    session_regenerate_id(true); // Previne session fixation
    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
    $_SESSION['user_image'] = $user['profile_image'];

    return true;
}

// ── Registro ─────────────────────────────────────────────────
function register($name, $email, $password, $phone = '') {
    global $conn;

    // Verificar se email já existe
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $stmt->close();
        return ['success' => false, 'message' => 'Email já cadastrado'];
    }
    $stmt->close();

    $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    $stmt = $conn->prepare(
        "INSERT INTO users (name, email, password, phone) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param('ssss', $name, $email, $hashed, $phone);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok
        ? ['success' => true,  'message' => 'Usuário criado com sucesso']
        : ['success' => false, 'message' => 'Erro ao criar usuário'];
}

// ── Logout ───────────────────────────────────────────────────
function logout() {
    session_destroy();
    header('Location: /gym-website-pro/');
    exit;
}

// ── Verificações de sessão ───────────────────────────────────
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function isTrainer() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'trainer';
}

// ── CSRF ─────────────────────────────────────────────────────
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ── Dados do usuário ─────────────────────────────────────────
function getUserData($user_id) {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

// ── Atualizar perfil ─────────────────────────────────────────
function updateProfile($user_id, $name, $phone, $image = null) {
    global $conn;

    if ($image) {
        $stmt = $conn->prepare(
            "UPDATE users SET name=?, phone=?, profile_image=? WHERE id=?"
        );
        $stmt->bind_param('sssi', $name, $phone, $image, $user_id);
    } else {
        $stmt = $conn->prepare(
            "UPDATE users SET name=?, phone=? WHERE id=?"
        );
        $stmt->bind_param('ssi', $name, $phone, $user_id);
    }

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

// ── Mudar senha ──────────────────────────────────────────────
function changePassword($user_id, $old_password, $new_password) {
    $user = getUserData($user_id);

    if (!password_verify($old_password, $user['password'])) {
        return ['success' => false, 'message' => 'Senha atual incorreta'];
    }

    global $conn;
    $hashed = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);
    $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
    $stmt->bind_param('si', $hashed, $user_id);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok
        ? ['success' => true,  'message' => 'Senha alterada com sucesso']
        : ['success' => false, 'message' => 'Erro ao alterar senha'];
}

// ── Criar admin (protegido por chave de ambiente) ────────────
function createAdminUser($email, $password, $secret_key) {
    // Chave lida de variável de ambiente — não hardcoded no código
    $expected = $_ENV['ADMIN_SECRET_KEY'] ?? null;

    if (!$expected || !hash_equals($expected, $secret_key)) {
        return ['success' => false, 'message' => 'Chave secreta inválida'];
    }

    global $conn;
    $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    $stmt = $conn->prepare(
        "INSERT INTO users (name, email, password, role) VALUES ('Admin', ?, ?, 'admin')"
    );
    $stmt->bind_param('ss', $email, $hashed);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok
        ? ['success' => true,  'message' => 'Admin criado com sucesso']
        : ['success' => false, 'message' => 'Erro ao criar admin'];
}
?>
