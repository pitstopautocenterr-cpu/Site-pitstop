<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$message = '';
$error = '';
$adminCount = 0;
$dbReady = false;
try {
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        phone VARCHAR(40) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE,
        vehicle VARCHAR(180) NOT NULL,
        first_seen_at DATETIME NOT NULL,
        last_activity_at DATETIME NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(180) NOT NULL,
        specification TEXT NOT NULL,
        part_model VARCHAR(120) NOT NULL DEFAULT '',
        vehicle_model VARCHAR(180) NOT NULL,
        vehicle_years VARCHAR(100) NOT NULL,
        brand VARCHAR(120) NOT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        quantity INT NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS quote_requests (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        customer_id INT UNSIGNED NOT NULL,
        requested_item VARCHAR(240) NOT NULL,
        notes TEXT NOT NULL,
        privacy_ack_at DATETIME NOT NULL,
        status VARCHAR(24) NOT NULL DEFAULT 'Novo',
        created_at DATETIME NOT NULL,
        CONSTRAINT fk_request_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS quotes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        request_id INT UNSIGNED NOT NULL,
        total DECIMAL(10,2) NOT NULL,
        notes TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        sent_at DATETIME NULL,
        CONSTRAINT fk_quote_request FOREIGN KEY (request_id) REFERENCES quote_requests(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS quote_items (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        quote_id INT UNSIGNED NOT NULL,
        product_name VARCHAR(180) NOT NULL,
        part_details VARCHAR(500) NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(10,2) NOT NULL,
        CONSTRAINT fk_item_quote FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $adminCount = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    $dbReady = true;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        if ($adminCount > 0) {
            $error = 'O administrador já foi criado. Por segurança, esta instalação está encerrada.';
        } elseif (empty($config['admin_setup_secret']) || str_contains((string)$config['admin_setup_secret'], 'TROQUE-')) {
            $error = 'Antes de continuar, abra config.php e substitua a chave de instalação por uma chave aleatória longa.';
        } elseif (!hash_equals((string)$config['admin_setup_secret'], (string)($_POST['setup_secret'] ?? ''))) {
            $error = 'A chave de instalação não confere.';
        } else {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Informe um e-mail válido para o administrador.';
            } elseif (strlen($password) < 12) {
                $error = 'Crie uma senha com pelo menos 12 caracteres.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO admins (email, password_hash) VALUES (?, ?)');
                $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
                $message = 'Administrador criado. Entre no painel e remova o arquivo setup.php pelo cPanel.';
                $adminCount = 1;
            }
        }
    }
} catch (Throwable $ex) {
    $error = 'Não consegui acessar o banco de dados. Confira os dados em config.php e se o banco já foi criado no cPanel.';
    $dbReady = false;
}

site_header('Instalação inicial | Pitstop Autocenter');
echo '<section class="section"><div class="wrap" style="max-width:680px"><p class="eyebrow">Configuração inicial</p><h1 style="font-size:2.5rem">Criar acesso administrativo</h1><p class="muted">Use seu e-mail de administrador e uma senha forte. Este passo só funciona antes de existir uma conta administrativa.</p>';
if ($message !== '') echo '<p class="msg">' . e($message) . ' <a href="admin.php">Abrir painel</a></p>';
if ($error !== '') echo '<p class="msg error">' . e($error) . '</p>';
if ($dbReady && $adminCount === 0) {
    echo '<form class="formbox" method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><label>Chave de instalação</label><input name="setup_secret" required autocomplete="off"><label>E-mail de administrador</label><input type="email" name="email" required autocomplete="email"><label>Senha (mínimo 12 caracteres)</label><input type="password" name="password" minlength="12" required autocomplete="new-password"><p class="privacy-note">A chave está no arquivo config.php. Não a envie a ninguém.</p><button class="btn" type="submit">Criar administrador</button></form>';
}
echo '</div></section>';
site_footer();
