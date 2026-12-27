<?php
declare(strict_types=1);

date_default_timezone_set('America/Fortaleza');

if (PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!$secure && !empty($_SERVER['HTTP_HOST'])) {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
        exit;
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => true,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Configuração necessária</title><body style="font:18px system-ui;max-width:720px;margin:12vh auto;padding:24px"><h1>Falta configurar o sistema</h1><p>O arquivo config.php ainda não foi criado. Siga o guia LEIA-ME antes de publicar o site.</p></body></html>';
    exit;
}
$config = require $configPath;

function db(): PDO
{
    static $pdo = null;
    global $config;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    $submitted = (string)($_POST['csrf'] ?? '');
    if ($submitted === '' || !hash_equals((string)($_SESSION['csrf'] ?? ''), $submitted)) {
        http_response_code(403);
        exit('A página expirou. Volte e tente novamente.');
    }
}

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: admin.php');
        exit;
    }
    if (!empty($_SESSION['admin_last_activity']) && time() - (int)$_SESSION['admin_last_activity'] > 1800) {
        unset($_SESSION['admin_id'], $_SESSION['admin_email'], $_SESSION['admin_last_activity']);
        session_regenerate_id(true);
        header('Location: admin.php?expired=1');
        exit;
    }
    $_SESSION['admin_last_activity'] = time();
}

function money_br(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function money_to_cents(string $value): int
{
    $value = trim(str_replace(['R$', ' '], '', $value));
    if (str_contains($value, ',')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }
    return max(0, (int)round((float)$value * 100));
}

function site_header(string $title, string $description = ''): void
{
    global $config;
    $wa = preg_replace('/\D+/', '', (string)($config['whatsapp'] ?? '5583988221501'));
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#262624"><meta name="description" content="' . e($description) . '"><link rel="icon" type="image/png" sizes="192x192" href="pitstop-assets/favicon.png"><link rel="apple-touch-icon" href="pitstop-assets/favicon.png"><title>' . e($title) . '</title><style>';
    echo ':root{--y:#f7db28;--d:#262624;--w:#eeebe4;--g:#747268;--m:#a1913e;--paper:#f8f7f2;--ink:#24231f;--line:rgba(38,38,36,.14);--r:20px}*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif}a{color:inherit}.wrap{width:min(1120px,calc(100% - 32px));margin:auto}header{background:var(--d);color:var(--w)}.nav{min-height:76px;display:flex;align-items:center;justify-content:space-between;gap:18px}.logo{width:175px;height:56px;object-fit:cover;object-position:center}nav a{color:var(--w);margin-left:18px;text-decoration:none;font-weight:650}.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--y);color:var(--d);border:0;border-radius:999px;padding:13px 20px;text-decoration:none;font-weight:800;cursor:pointer}.btn.dark{background:var(--d);color:var(--w)}.hero{background:var(--d);color:var(--w);padding:56px 0 72px}.hero-grid{display:grid;grid-template-columns:1fr 1fr;align-items:center;gap:48px}.eyebrow{color:var(--m);font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.14em}.hero .eyebrow{color:var(--y)}h1{font-size:clamp(2.4rem,5vw,4.4rem);line-height:1;letter-spacing:-.055em;margin:.2em 0}h1 em{color:var(--y);font-style:normal}.hero p:not(.eyebrow){color:#d6d3ca}.hero-img{height:430px;width:100%;object-fit:cover;object-position:center 35%;border-radius:150px 150px 24px 24px}.trust{background:var(--y);padding:22px 0}.trustgrid{display:grid;grid-template-columns:repeat(3,1fr);text-align:center}.trust strong{display:block;font-size:1.25rem}.section{padding:72px 0}.center{text-align:center;max-width:700px;margin:0 auto 32px}.center h2,.section h2{font-size:clamp(1.9rem,3.5vw,3rem);line-height:1.05;letter-spacing:-.045em}.cards{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}.card{padding:22px;border:1px solid var(--line);border-radius:var(--r);background:#fff}.card h3{margin:0 0 6px}.card p,.muted{color:var(--g)}.notice{margin-top:18px;padding:14px;background:#f7db2829;border-left:4px solid var(--m)}.about{background:var(--w)}.aboutgrid{display:grid;grid-template-columns:1fr 1fr;gap:42px;align-items:center}.aboutgrid img{width:100%;height:430px;object-fit:cover;border-radius:var(--r)}.gallery{display:grid;grid-template-columns:1.2fr 1fr 1fr;grid-template-rows:180px 180px;gap:12px}.gallery img{width:100%;height:100%;object-fit:cover;border-radius:14px}.gallery img:first-child{grid-row:span 2}.products{position:relative;overflow:hidden}.products:before{content:"";position:absolute;right:-50px;bottom:-60px;width:330px;aspect-ratio:1;background:url("pitstop-assets/logo-redonda.png") center/contain no-repeat;opacity:.08;mix-blend-mode:multiply}.products .wrap{position:relative}.product{display:flex;flex-direction:column;gap:8px}.product .price{font-size:1.15rem;font-weight:850}.product small{color:var(--g)}.formbox{max-width:760px;margin:28px auto 0;padding:24px;background:var(--w);border-radius:var(--r)}label{display:block;font-weight:700;margin:12px 0 5px}input,select,textarea{width:100%;padding:12px;border:1px solid #c9c6bc;border-radius:9px;background:white;font:inherit}textarea{min-height:90px;resize:vertical}.grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}.privacy-note{font-size:.86rem;color:var(--g);margin:14px 0}.reviews{background:var(--d);color:var(--w)}.reviewgrid{display:grid;grid-template-columns:1fr 1fr;gap:16px}blockquote{margin:0;padding:24px;border:1px solid #ffffff2a;border-radius:var(--r)}blockquote p{color:#e7e4dc}.review-invite{margin-top:18px;padding:22px;background:#ffffff12;border-radius:var(--r);display:flex;justify-content:space-between;align-items:center;gap:18px}.visitgrid{display:grid;grid-template-columns:.9fr 1.1fr;gap:20px}.visit{padding:26px;border-radius:var(--r);background:var(--w)}.hours{width:100%;border-collapse:collapse;margin:16px 0}.hours td{padding:8px 0;border-bottom:1px solid var(--line)}.hours td:last-child{text-align:right;font-weight:700}.map,.map iframe{width:100%;height:100%;min-height:340px;border:0;border-radius:var(--r)}footer{background:var(--d);color:var(--w);padding:24px 0;font-size:.88rem}footer a{color:var(--y);text-decoration:none}.footerrow{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap}.msg{padding:14px 16px;background:#e7f5e9;border-radius:12px;margin:16px 0}.error{background:#fff0e8}.adminwrap{padding:36px 0}.adminhead{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.tablewrap{overflow:auto}table.data{width:100%;border-collapse:collapse;background:white}table.data th,table.data td{padding:10px;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}table.data th{background:var(--w)}.tabs{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}.small{font-size:.86rem}.hidden{position:absolute;left:-9999px}@media(max-width:780px){.hero-grid,.aboutgrid,.visitgrid{grid-template-columns:1fr}.hero-img{height:340px}.cards{grid-template-columns:repeat(2,1fr)}.gallery{grid-template-rows:160px 140px 140px}.gallery img:first-child{grid-row:auto;grid-column:span 2}.review-invite,.footerrow{align-items:flex-start;flex-direction:column}.nav{min-height:64px}.logo{width:145px;height:46px}nav a:not(.btn){display:none}.hero{padding:44px 0 54px}}@media(max-width:520px){.cards,.reviewgrid{grid-template-columns:1fr}.trustgrid{grid-template-columns:1fr}.trustgrid>div{padding:7px}.grid2{grid-template-columns:1fr}.formbox{padding:18px}.gallery{grid-template-rows:155px 125px 125px}.gallery img:first-child{grid-column:span 2}.btn{width:100%}}';
    echo '</style></head><body><header><div class="wrap nav"><a href="index.php" aria-label="Pitstop Autocenter"><img class="logo" src="pitstop-assets/logo-horizontal.png" alt="Pitstop Autocenter"></a><nav><a href="index.php#servicos">Serviços</a><a href="index.php#estoque">Estoque</a><a href="index.php#localizacao">Localização</a><a class="btn" href="https://wa.me/' . e($wa) . '?text=%F0%9F%91%8B%20Ol%C3%A1%21%20Quero%20falar%20com%20a%20Pitstop.%20%F0%9F%9A%97" target="_blank" rel="noopener">💬 WhatsApp</a></nav></div></header><main>';
}

function site_footer(): void
{
    global $config;
    $wa = preg_replace('/\D+/', '', (string)($config['whatsapp'] ?? '5583988221501'));
    echo '</main><footer><div class="wrap footerrow"><span>© ' . date('Y') . ' Pitstop Autocenter · João Pessoa, PB</span><span>Seg–Sex 8h–17h · Sáb 8h–12h</span><span><a href="https://www.instagram.com/pitstopjp/" target="_blank" rel="noopener">Instagram</a> · <a href="https://wa.me/' . e($wa) . '?text=%F0%9F%91%8B%20Ol%C3%A1%21%20Quero%20falar%20com%20a%20Pitstop.%20%F0%9F%9A%97" target="_blank" rel="noopener">💚 WhatsApp (83) 98822-1501</a> · <a href="privacidade.php">Privacidade</a> · <a href="termos.php">Termos</a> · <a href="admin.php">Administração</a></span></div></footer></body></html>';
}
