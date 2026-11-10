<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$error = '';
$message = '';
$waLink = '';
$quoteText = '';
$editing = null;
$loggedIn = !empty($_SESSION['admin_id']);

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'login') {
            $attempts = $_SESSION['login_attempts'] ?? ['start'=>time(),'count'=>0];
            if (time() - (int)$attempts['start'] > 600) $attempts = ['start'=>time(),'count'=>0];
            if ((int)$attempts['count'] >= 5) {
                $error = 'Muitas tentativas. Aguarde 10 minutos e tente novamente.';
            } else {
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $password = (string)($_POST['password'] ?? '');
                $stmt = $pdo->prepare('SELECT id,email,password_hash FROM admins WHERE email=?');
                $stmt->execute([$email]);
                $admin = $stmt->fetch();
                if ($admin && password_verify($password, $admin['password_hash'])) {
                    session_regenerate_id(true);
                    unset($_SESSION['login_attempts']);
                    $_SESSION['admin_id'] = (int)$admin['id'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_last_activity'] = time();
                    header('Location: admin.php');
                    exit;
                }
                $attempts['count']++;
                $_SESSION['login_attempts'] = $attempts;
                $error = 'E-mail ou senha incorretos.';
            }
        } elseif ($action === 'logout') {
            require_admin();
            $_SESSION = [];
            session_destroy();
            header('Location: admin.php');
            exit;
        } else {
            require_admin();
            if ($action === 'save_product') {
                $id = (int)($_POST['id'] ?? 0);
                $name = trim((string)($_POST['name'] ?? ''));
                $spec = trim((string)($_POST['specification'] ?? ''));
                $partModel = trim((string)($_POST['part_model'] ?? ''));
                $vehicle = trim((string)($_POST['vehicle_model'] ?? ''));
                $years = trim((string)($_POST['vehicle_years'] ?? ''));
                $brand = trim((string)($_POST['brand'] ?? ''));
                $price = money_to_cents((string)($_POST['price'] ?? '0')) / 100;
                $quantity = max(0, (int)($_POST['quantity'] ?? 0));
                if ($name === '' || $spec === '' || $vehicle === '' || $years === '' || $brand === '') {
                    $error = 'Preencha nome, especificações, veículo, ano e marca da peça.';
                } elseif ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE products SET name=?,specification=?,part_model=?,vehicle_model=?,vehicle_years=?,brand=?,price=?,quantity=?,active=? WHERE id=?');
                    $stmt->execute([$name,$spec,$partModel,$vehicle,$years,$brand,$price,$quantity,isset($_POST['active']) ? 1 : 0,$id]);
                    $message = 'Peça atualizada.';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO products (name,specification,part_model,vehicle_model,vehicle_years,brand,price,quantity,active) VALUES (?,?,?,?,?,?,?,?,1)');
                    $stmt->execute([$name,$spec,$partModel,$vehicle,$years,$brand,$price,$quantity]);
                    $message = 'Peça cadastrada no estoque.';
                }
            } elseif ($action === 'delete_product') {
                $stmt = $pdo->prepare('DELETE FROM products WHERE id=?');
                $stmt->execute([(int)($_POST['id'] ?? 0)]);
                $message = 'Peça removida do estoque.';
            } elseif ($action === 'delete_customer') {
                $stmt = $pdo->prepare('DELETE FROM customers WHERE id=?');
                $stmt->execute([(int)($_POST['id'] ?? 0)]);
                $message = 'Cadastro do cliente e pedidos relacionados foram removidos.';
            } elseif ($action === 'send_quote') {
                $requestId = (int)($_POST['request_id'] ?? 0);
                $stmt = $pdo->prepare('SELECT qr.*,c.name,c.phone,c.email,c.vehicle,c.id AS customer_id FROM quote_requests qr JOIN customers c ON c.id=qr.customer_id WHERE qr.id=?');
                $stmt->execute([$requestId]);
                $request = $stmt->fetch();
                if (!$request) {
                    $error = 'Não encontrei esse pedido de orçamento.';
                } else {
                    $productIds = $_POST['product_id'] ?? [];
                    $quantities = $_POST['item_quantity'] ?? [];
                    $items = [];
                    $totalCents = 0;
                    foreach ((array)$productIds as $index => $productId) {
                        $productId = (int)$productId;
                        $qty = max(0, (int)($quantities[$index] ?? 0));
                        if ($productId <= 0 || $qty <= 0) continue;
                        $get = $pdo->prepare('SELECT id,name,specification,part_model,vehicle_model,vehicle_years,brand,price FROM products WHERE id=? AND active=1');
                        $get->execute([$productId]);
                        $product = $get->fetch();
                        if (!$product) continue;
                        $unitCents = money_to_cents((string)$product['price']);
                        $totalCents += $unitCents * $qty;
                        $fit = trim($product['part_model'] . ' ' . $product['brand'] . ' · ' . $product['vehicle_model'] . ' ' . $product['vehicle_years']);
                        $items[] = ['name'=>$product['name'],'details'=>$fit,'qty'=>$qty,'unit'=>$unitCents];
                    }
                    if (!$items) {
                        $error = 'Selecione pelo menos uma peça e informe uma quantidade maior que zero.';
                    } else {
                        $quoteNotes = trim((string)($_POST['quote_notes'] ?? ''));
                        $pdo->beginTransaction();
                        $insert = $pdo->prepare('INSERT INTO quotes (request_id,total,notes,created_at) VALUES (?,?,?,NOW())');
                        $insert->execute([$requestId,$totalCents / 100,$quoteNotes]);
                        $quoteId = (int)$pdo->lastInsertId();
                        $lineInsert = $pdo->prepare('INSERT INTO quote_items (quote_id,product_name,part_details,quantity,unit_price) VALUES (?,?,?,?,?)');
                        foreach ($items as $item) $lineInsert->execute([$quoteId,$item['name'],$item['details'],$item['qty'],$item['unit']/100]);
                        $pdo->prepare("UPDATE quote_requests SET status='Orçamento preparado' WHERE id=?")->execute([$requestId]);
                        $pdo->prepare('UPDATE customers SET last_activity_at=NOW() WHERE id=?')->execute([$request['customer_id']]);
                        $pdo->commit();
                        $phone = preg_replace('/\D+/', '', (string)$request['phone']);
                        if (strlen($phone) === 10 || strlen($phone) === 11) $phone = '55' . $phone;
                        $lines = ['*ORÇAMENTO DA PITSTOP*','👤 Cliente: ' . $request['name'],'📞 Contato: ' . $request['phone'],'🚗 Veículo: ' . $request['vehicle'],'📅 Data: ' . date('d/m/Y'),'----------------------------------'];
                        foreach ($items as $item) $lines[] = '• ' . $item['qty'] . 'x - ' . $item['name'] . ' (' . $item['details'] . ')';
                        $lines[] = '----------------------------------';
                        $lines[] = '*TOTAL: ' . money_br($totalCents) . '*';
                        $lines[] = '📝 Obs.: ' . ($quoteNotes !== '' ? $quoteNotes : '');
                        $quoteText = implode("\n", $lines);
                        $waLink = 'https://wa.me/' . $phone . '?text=' . rawurlencode($quoteText);
                        $message = 'Orçamento preparado. Confira os dados e abra o WhatsApp para revisar e enviar a mensagem.';
                    }
                }
            } elseif ($action === 'mark_sent') {
                $quoteId = (int)($_POST['quote_id'] ?? 0);
                $pdo->prepare('UPDATE quotes SET sent_at=NOW() WHERE id=?')->execute([$quoteId]);
                $message = 'Orçamento marcado como enviado.';
            }
        }
    }
    $loggedIn = !empty($_SESSION['admin_id']);
    if ($loggedIn) {
        if (isset($_GET['edit_product'])) {
            $stmt = $pdo->prepare('SELECT * FROM products WHERE id=?');
            $stmt->execute([(int)$_GET['edit_product']]);
            $editing = $stmt->fetch() ?: null;
        }
        $requests = $pdo->query('SELECT qr.id,qr.requested_item,qr.notes,qr.status,qr.created_at,c.id customer_id,c.name,c.phone,c.email,c.vehicle FROM quote_requests qr JOIN customers c ON c.id=qr.customer_id ORDER BY qr.created_at DESC LIMIT 100')->fetchAll();
        $products = $pdo->query('SELECT * FROM products ORDER BY updated_at DESC')->fetchAll();
        $customers = $pdo->query('SELECT c.*,COUNT(qr.id) request_count FROM customers c LEFT JOIN quote_requests qr ON qr.customer_id=c.id GROUP BY c.id ORDER BY c.last_activity_at DESC LIMIT 200')->fetchAll();
        $quotes = $pdo->query('SELECT q.id,q.total,q.created_at,q.sent_at,c.name,c.phone,qr.id request_id FROM quotes q JOIN quote_requests qr ON qr.id=q.request_id JOIN customers c ON c.id=qr.customer_id ORDER BY q.created_at DESC LIMIT 50')->fetchAll();
        $quoteRequest = null;
        if (isset($_GET['quote'])) {
            $stmt=$pdo->prepare('SELECT qr.*,c.name,c.phone,c.email,c.vehicle FROM quote_requests qr JOIN customers c ON c.id=qr.customer_id WHERE qr.id=?');
            $stmt->execute([(int)$_GET['quote']]);
            $quoteRequest=$stmt->fetch() ?: null;
            $activeProducts=$pdo->query('SELECT id,name,part_model,brand,vehicle_model,vehicle_years,price FROM products WHERE active=1 ORDER BY name')->fetchAll();
        }
        if (isset($_GET['preview_quote'])) {
            $stmt=$pdo->prepare('SELECT q.*,qr.id request_id,c.name,c.phone,c.vehicle FROM quotes q JOIN quote_requests qr ON qr.id=q.request_id JOIN customers c ON c.id=qr.customer_id WHERE q.id=?');
            $stmt->execute([(int)$_GET['preview_quote']]);
            $savedQuote=$stmt->fetch();
            if ($savedQuote) {
                $itemStmt=$pdo->prepare('SELECT product_name,part_details,quantity,unit_price FROM quote_items WHERE quote_id=? ORDER BY id');
                $itemStmt->execute([(int)$savedQuote['id']]);
                $savedItems=$itemStmt->fetchAll();
                $lines=['*ORÇAMENTO DA PITSTOP*','👤 Cliente: '.$savedQuote['name'],'📞 Contato: '.$savedQuote['phone'],'🚗 Veículo: '.$savedQuote['vehicle'],'📅 Data: '.date('d/m/Y',strtotime($savedQuote['created_at'])),'----------------------------------'];
                foreach ($savedItems as $it) $lines[]='• '.(int)$it['quantity'].'x - '.$it['product_name'].' ('.$it['part_details'].')';
                $lines[]='----------------------------------';
                $lines[]='*TOTAL: '.money_br(money_to_cents((string)$savedQuote['total'])).'*';
                $lines[]='📝 Obs.: '.($savedQuote['notes'] !== '' ? $savedQuote['notes'] : '');
                $quoteText=implode("\n",$lines);
                $phone=preg_replace('/\D+/','',(string)$savedQuote['phone']);
                if (strlen($phone)===10 || strlen($phone)===11) $phone='55'.$phone;
                $waLink='https://wa.me/'.$phone.'?text='.rawurlencode($quoteText);
            }
        }
    }
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    if ($error === '') $error = 'Não consegui acessar o banco de dados. Confira a configuração e a instalação inicial.';
}

site_header('Administração | Pitstop Autocenter');
echo '<section class="adminwrap"><div class="wrap">';
if (!$loggedIn) {
    echo '<div style="max-width:520px;margin:3vh auto"><p class="eyebrow">Área administrativa</p><h1 style="font-size:2.6rem">Acesso da Pitstop</h1><p class="muted">Entre com o e-mail e a senha criados na instalação.</p>';
    if (isset($_GET['expired'])) $error = 'Sua sessão expirou por segurança. Entre novamente.';
    if ($error !== '') echo '<p class="msg error">' . e($error) . '</p>';
    echo '<form class="formbox" method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="login"><label>E-mail</label><input type="email" name="email" required autocomplete="username"><label>Senha</label><input type="password" name="password" required autocomplete="current-password"><p><button class="btn" type="submit">Entrar</button></p></form></div>';
} else {
    echo '<div class="adminhead"><div><p class="eyebrow">Painel administrativo</p><h1 style="font-size:2.3rem;margin:0">Pitstop Autocenter</h1><p class="muted small">Acesso: ' . e($_SESSION['admin_email'] ?? '') . '</p></div><form method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="logout"><button class="btn dark" type="submit">Sair</button></form></div>';
    if ($message !== '') echo '<p class="msg">' . e($message) . '</p>';
    if ($error !== '') echo '<p class="msg error">' . e($error) . '</p>';
    if ($waLink !== '') echo '<div class="formbox"><h2>Orçamento pronto para revisar</h2><p>O WhatsApp abrirá com a mensagem preenchida. Confira os dados e toque em Enviar dentro do WhatsApp.</p><a class="btn" href="' . e($waLink) . '" target="_blank" rel="noopener">Abrir conversa no WhatsApp</a><details style="margin-top:16px"><summary>Ver texto do orçamento</summary><pre style="white-space:pre-wrap">' . e($quoteText) . '</pre></details></div>';
    echo '<div class="tabs"><a class="btn" href="#pedidos">Pedidos</a><a class="btn" href="#estoque-admin">Estoque</a><a class="btn" href="#clientes">Clientes</a><a class="btn" href="#orcamentos">Orçamentos</a></div>';

    if (isset($quoteRequest) && $quoteRequest) {
        echo '<section class="formbox"><h2>Montar orçamento para ' . e($quoteRequest['name']) . '</h2><p>WhatsApp: ' . e($quoteRequest['phone']) . ' · E-mail: ' . e($quoteRequest['email']) . '<br>Veículo: ' . e($quoteRequest['vehicle']) . '<br>Pedido: ' . e($quoteRequest['requested_item']) . '<br>Observações: ' . e($quoteRequest['notes']) . '</p><form method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="send_quote"><input type="hidden" name="request_id" value="' . (int)$quoteRequest['id'] . '">';
        for ($i=0;$i<4;$i++) {
            echo '<div class="grid2"><div><label>Peça ' . ($i+1) . '</label><select name="product_id[]"><option value="0">Selecione (opcional)</option>';
            foreach ($activeProducts as $p) echo '<option value="' . (int)$p['id'] . '">' . e($p['name'] . ' · ' . $p['brand'] . ' · ' . $p['vehicle_model'] . ' ' . $p['vehicle_years'] . ' · ' . money_br(money_to_cents((string)$p['price']))) . '</option>';
            echo '</select></div><div><label>Quantidade</label><input type="number" name="item_quantity[]" min="0" step="1" value="0"></div></div>';
        }
        echo '<label>Observação no orçamento</label><textarea name="quote_notes" maxlength="1500"></textarea><p class="privacy-note">O valor total será calculado usando o preço atual cadastrado no estoque.</p><button class="btn" type="submit">Gerar mensagem de orçamento</button></form></section>';
    }

    echo '<section id="pedidos"><h2>Pedidos de orçamento</h2><div class="tablewrap"><table class="data"><thead><tr><th>Data</th><th>Cliente / veículo</th><th>Peça ou serviço</th><th>Status</th><th>Ação</th></tr></thead><tbody>';
    foreach ($requests as $r) echo '<tr><td>' . e(date('d/m/Y H:i', strtotime($r['created_at']))) . '</td><td>' . e($r['name']) . '<br><small>' . e($r['phone']) . ' · ' . e($r['vehicle']) . '</small></td><td>' . e($r['requested_item']) . '</td><td>' . e($r['status']) . '</td><td><a href="admin.php?quote=' . (int)$r['id'] . '">Montar orçamento</a></td></tr>';
    if (!$requests) echo '<tr><td colspan="5">Ainda não há pedidos.</td></tr>';
    echo '</tbody></table></div></section>';

    $editVal = fn(string $key, string $default='') => e((string)($editing[$key] ?? $default));
    echo '<section id="estoque-admin"><h2>' . ($editing ? 'Editar peça' : 'Cadastrar uma peça') . '</h2><form class="formbox" method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="save_product"><input type="hidden" name="id" value="' . (int)($editing['id'] ?? 0) . '"><div class="grid2"><div><label>Nome da peça</label><input name="name" maxlength="180" value="' . $editVal('name') . '" required></div><div><label>Modelo/código da peça</label><input name="part_model" maxlength="120" value="' . $editVal('part_model') . '"></div><div><label>Marca</label><input name="brand" maxlength="120" value="' . $editVal('brand') . '" required></div><div><label>Preço em reais (ex.: 125,90)</label><input name="price" inputmode="decimal" value="' . $editVal('price','0,00') . '" required></div><div><label>Carro/modelo compatível</label><input name="vehicle_model" maxlength="180" value="' . $editVal('vehicle_model') . '" required></div><div><label>Ano(s) compatível(is)</label><input name="vehicle_years" maxlength="100" value="' . $editVal('vehicle_years') . '" placeholder="Ex.: 2015 a 2019" required></div><div><label>Quantidade disponível</label><input name="quantity" type="number" min="0" value="' . $editVal('quantity','0') . '" required></div></div><label>Especificações da peça</label><textarea name="specification" required>' . $editVal('specification') . '</textarea>';
    if ($editing) echo '<p><label style="font-weight:400"><input style="width:auto" type="checkbox" name="active" value="1" ' . ((int)$editing['active'] ? 'checked' : '') . '> Mostrar no catálogo</label></p>';
    echo '<p><button class="btn" type="submit">' . ($editing ? 'Salvar alterações' : 'Adicionar ao estoque') . '</button> ' . ($editing ? '<a href="admin.php">Cancelar</a>' : '') . '</p></form><div class="tablewrap"><table class="data"><thead><tr><th>Peça</th><th>Aplicação</th><th>Preço / quantidade</th><th>Estado</th><th>Ações</th></tr></thead><tbody>';
    foreach ($products as $p) echo '<tr><td>' . e($p['name']) . '<br><small>' . e($p['brand'] . ' · ' . $p['part_model']) . '</small></td><td>' . e($p['vehicle_model'] . ' · ' . $p['vehicle_years']) . '<br><small>' . e($p['specification']) . '</small></td><td>' . money_br(money_to_cents((string)$p['price'])) . ' · ' . (int)$p['quantity'] . ' un.</td><td>' . ((int)$p['active'] ? 'No catálogo' : 'Oculta') . '</td><td><a href="admin.php?edit_product=' . (int)$p['id'] . '">Editar</a><form method="post" style="display:inline" onsubmit="return confirm(\'Remover esta peça?\')"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="id" value="' . (int)$p['id'] . '"><button type="submit">Remover</button></form></td></tr>';
    if (!$products) echo '<tr><td colspan="5">Nenhuma peça cadastrada ainda.</td></tr>';
    echo '</tbody></table></div></section>';

    echo '<section id="clientes"><h2>Clientes e última atividade</h2><p class="muted">Como o catálogo é público, este painel registra a última solicitação/orçamento, não visitas anônimas ao site.</p><div class="tablewrap"><table class="data"><thead><tr><th>Cliente</th><th>Contato</th><th>Veículo</th><th>Pedidos</th><th>Último pedido/orçamento</th><th></th></tr></thead><tbody>';
    foreach ($customers as $c) echo '<tr><td>' . e($c['name']) . '</td><td>' . e($c['phone']) . '<br>' . e($c['email']) . '</td><td>' . e($c['vehicle']) . '</td><td>' . (int)$c['request_count'] . '</td><td>' . e(date('d/m/Y H:i', strtotime($c['last_activity_at']))) . '</td><td><form method="post" onsubmit="return confirm(\'Excluir os dados deste cliente e os pedidos relacionados?\')"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="delete_customer"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><button type="submit">Excluir dados</button></form></td></tr>';
    if (!$customers) echo '<tr><td colspan="6">Nenhum cliente cadastrado.</td></tr>';
    echo '</tbody></table></div></section>';

    echo '<section id="orcamentos"><h2>Orçamentos recentes</h2><div class="tablewrap"><table class="data"><thead><tr><th>Data</th><th>Cliente</th><th>Total</th><th>Envio</th><th>Ação</th></tr></thead><tbody>';
    foreach ($quotes as $q) {
        echo '<tr><td>' . e(date('d/m/Y H:i', strtotime($q['created_at']))) . '</td><td>' . e($q['name']) . ' · ' . e($q['phone']) . '</td><td>' . money_br(money_to_cents((string)$q['total'])) . '</td><td>' . ($q['sent_at'] ? 'Marcado como enviado' : 'Aguardando envio') . '</td><td><a href="admin.php?preview_quote=' . (int)$q['id'] . '">Abrir mensagem</a> · ';
        if (!$q['sent_at']) echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="mark_sent"><input type="hidden" name="quote_id" value="' . (int)$q['id'] . '"><button type="submit">Marcar enviado</button></form>';
        echo '</td></tr>';
    }
    if (!$quotes) echo '<tr><td colspan="5">Nenhum orçamento montado ainda.</td></tr>';
    echo '</tbody></table></div></section>';
}
echo '</div></section>';
site_footer();
