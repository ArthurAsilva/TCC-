<?php
// ============================================================
// Configuração do Banco de Dados
// As credenciais são lidas de variáveis de ambiente.
// Crie um arquivo .env na raiz ou defina as variáveis no servidor.
// Exemplo de .env:
//   DB_HOST=localhost
//   DB_USER=adaptivemove_user
//   DB_PASS=senha_segura_aqui
//   DB_NAME=adaptivemove_db
// ============================================================

// Carrega .env simples se existir (sem dependência externa)
$env_file = __DIR__ . '/../../.env';
if (file_exists($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            [$key, $val] = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($val);
        }
    }
}

define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'adaptivemove_db');

// Criar conexão com Prepared Statements habilitado
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

if ($conn->connect_error) {
    // Em produção, nunca exponha o erro diretamente
    error_log('DB connect error: ' . $conn->connect_error);
    die('Erro na conexão com o banco de dados. Verifique as configurações.');
}

$conn->set_charset('utf8mb4');

// Criar banco de dados se não existir
$db_name = DB_NAME;
if (!$conn->query("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    die('Erro ao criar banco de dados.');
}
$conn->select_db(DB_NAME);

// ── Criar tabelas ────────────────────────────────────────────
$tables = [
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        phone VARCHAR(20),
        profile_image VARCHAR(255),
        role ENUM('user','admin','trainer') DEFAULT 'user',
        status ENUM('active','inactive','banned') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS workouts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        title VARCHAR(100) NOT NULL,
        description TEXT,
        date DATE NOT NULL,
        time TIME NOT NULL,
        duration INT,
        type VARCHAR(50),
        status ENUM('scheduled','completed','cancelled') DEFAULT 'scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS gyms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        address VARCHAR(255) NOT NULL,
        latitude DECIMAL(10,8) NOT NULL,
        longitude DECIMAL(11,8) NOT NULL,
        phone VARCHAR(20),
        email VARCHAR(100),
        website VARCHAR(255),
        opening_hours VARCHAR(100),
        rating DECIMAL(3,2),
        image_url VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS contact_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        status ENUM('new','read','replied') DEFAULT 'new',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS plans (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        price DECIMAL(10,2) NOT NULL,
        duration INT,
        features TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS subscriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        plan_id INT NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        status ENUM('active','expired','cancelled') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    // Tabelas de suporte
    "CREATE TABLE IF NOT EXISTS support_tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        subject VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        category VARCHAR(50) DEFAULT 'geral',
        priority ENUM('low','medium','high','urgent') DEFAULT 'medium',
        status ENUM('open','in_progress','resolved','closed') DEFAULT 'open',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS support_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        user_id INT,
        message TEXT NOT NULL,
        message_type ENUM('user','ai','agent') DEFAULT 'user',
        is_ai_generated TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE
    ) ENGINE=InnoDB"
];

foreach ($tables as $sql) {
    if (!$conn->query($sql)) {
        error_log('Erro ao criar tabela: ' . $conn->error);
    }
}

// ── Dados padrão ─────────────────────────────────────────────
$row = $conn->query("SELECT COUNT(*) AS c FROM gyms")->fetch_assoc();
if ((int)$row['c'] === 0) {
    $stmt = $conn->prepare(
        "INSERT INTO gyms (name, address, latitude, longitude, phone, email, website, opening_hours, rating)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $gyms_seed = [
        ['AdaptiveMove Paulista',    'Avenida Paulista, 1000, São Paulo',   -23.5505, -46.6333, '(11) 3456-7890', 'paulista@adaptivemove.com',    'www.adaptivemove.com', '6h-22h', 4.8],
        ['AdaptiveMove Vila Mariana','Rua Vergueiro, 500, São Paulo',       -23.5890, -46.6234, '(11) 3456-7891', 'vilamariana@adaptivemove.com', 'www.adaptivemove.com', '6h-22h', 4.7],
        ['AdaptiveMove Pinheiros',   'Rua Bandeira, 300, São Paulo',        -23.5550, -46.6700, '(11) 3456-7892', 'pinheiros@adaptivemove.com',   'www.adaptivemove.com', '6h-22h', 4.9],
        ['AdaptiveMove Consolação',  'Avenida Consolação, 2000, São Paulo', -23.5450, -46.6550, '(11) 3456-7893', 'consolacao@adaptivemove.com',  'www.adaptivemove.com', '6h-22h', 4.6],
    ];
    foreach ($gyms_seed as $g) {
        $stmt->bind_param('ssddssssd', $g[0], $g[1], $g[2], $g[3], $g[4], $g[5], $g[6], $g[7], $g[8]);
        $stmt->execute();
    }
    $stmt->close();
}

$row = $conn->query("SELECT COUNT(*) AS c FROM plans")->fetch_assoc();
if ((int)$row['c'] === 0) {
    $stmt = $conn->prepare(
        "INSERT INTO plans (name, price, duration, features) VALUES (?, ?, ?, ?)"
    );
    $plans_seed = [
        ['Básico',  99.00,  30, 'Acesso à academia,Aulas em grupo,App mobile'],
        ['Premium', 199.00, 30, 'Tudo do Básico,Personal trainer,Nutrição,Aulas online'],
        ['Elite',   299.00, 30, 'Tudo do Premium,Suporte 24/7,Programa personalizado,Massagem terapêutica'],
    ];
    foreach ($plans_seed as $p) {
        $stmt->bind_param('sdis', $p[0], $p[1], $p[2], $p[3]);
        $stmt->execute();
    }
    $stmt->close();
}

function closeDB() {
    global $conn;
    $conn->close();
}
?>
