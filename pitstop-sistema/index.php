<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$notice = '';
$error = '';
try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quote_request') {
        verify_csrf();
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            $error = 'Não foi possível enviar o pedido. Tente novamente.';
        } elseif (isset($_SESSION['last_request']) && time() - (int)$_SESSION['last_request'] < 20) {
            $error = 'Aguarde alguns segundos antes de enviar outro pedido.';
        } else {
            $name = trim((string)($_POST['name'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $vehicle = trim((string)($_POST['vehicle'] ?? ''));
            $requested = trim((string)($_POST['requested_item'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $consent = (string)($_POST['privacy_ack'] ?? '') === 'yes';
            if ($name === '' || strlen($name) > 150 || $phone === '' || strlen($phone) > 40 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || $vehicle === '' || strlen($vehicle) > 180 || $requested === '' || strlen($requested) > 240 || !$consent) {
                $error = 'Preencha seus dados, informe o veículo e a peça desejada, e marque a confirmação de privacidade.';
            } else {
                $pdo->beginTransaction();
                $find = $pdo->prepare('SELECT id FROM customers WHERE email = ?');
                $find->execute([$email]);
                $customerId = $find->fetchColumn();
                if ($customerId) {
                    $update = $pdo->prepare('UPDATE customers SET name=?, phone=?, vehicle=?, last_activity_at=NOW() WHERE id=?');
                    $update->execute([$name, $phone, $vehicle, $customerId]);
                } else {
                    $insert = $pdo->prepare('INSERT INTO customers (name, phone, email, vehicle, first_seen_at, last_activity_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
                    $insert->execute([$name, $phone, $email, $vehicle]);
                    $customerId = (int)$pdo->lastInsertId();
                }
                $insertRequest = $pdo->prepare('INSERT INTO quote_requests (customer_id, requested_item, notes, privacy_ack_at, created_at) VALUES (?, ?, ?, NOW(), NOW())');
                $insertRequest->execute([$customerId, $requested, $notes]);
                $pdo->commit();
                $_SESSION['last_request'] = time();
                $notice = 'Pedido recebido. A equipe da Pitstop vai conferir e combinar o orçamento com você pelo WhatsApp.';
            }
        }
    }
    $products = $pdo->query('SELECT id,name,specification,part_model,vehicle_model,vehicle_years,brand,price,quantity FROM products WHERE active=1 ORDER BY name')->fetchAll();
} catch (Throwable $ex) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    $products = [];
    $error = 'O catálogo está sendo configurado. Entre em contato com a Pitstop pelo WhatsApp para consultar as peças.';
}

site_header('Pitstop Autocenter | Mecânica, peças e orçamento em João Pessoa', 'Mecânica geral, freios, pneus, alinhamento, balanceamento e peças para veículos atendidos pela Pitstop Autocenter.');
$wa = preg_replace('/\D+/', '', (string)($config['whatsapp'] ?? '5583988221501'));
echo '<section class="hero"><div class="wrap hero-grid"><div><p class="eyebrow">Cuidado automotivo em João Pessoa</p><h1>Seu carro em boas mãos, com <em>atenção de verdade.</em></h1><p>Há 9 anos, a Pitstop Autocenter cuida de cada detalhe com atendimento atencioso e explicação clara.</p><p><a class="btn" href="#estoque">Consultar peças e serviços</a></p><p class="small">Atendimento presencial no Jardim Oceania · Não atendemos veículos a diesel</p></div><img class="hero-img" src="pitstop-assets/mecanico-carro.jpg" alt="Mecânico da Pitstop verificando um carro"></div></section>';
echo '<div class="trust"><div class="wrap trustgrid"><div><strong>9 anos</strong><span>de experiência</span></div><div><strong>Atenção</strong><span>aos detalhes do veículo</span></div><div><strong>Clareza</strong><span>em cada explicação</span></div></div></div>';
echo '<section class="section" id="servicos"><div class="wrap"><div class="center"><p class="eyebrow">Como podemos ajudar</p><h2>Serviços para cuidar do seu carro</h2><p class="muted">Manutenção preventiva e reparos. Converse com a equipe para confirmar o atendimento para seu veículo.</p></div><div class="cards"><article class="card"><h3>Mecânica geral</h3><p>Avaliação e serviços mecânicos para seu carro.</p></article><article class="card"><h3>Freios</h3><p>Cuidados com o sistema de freios.</p></article><article class="card"><h3>Pneus</h3><p>Serviços relacionados a pneus.</p></article><article class="card"><h3>Alinhamento e balanceamento</h3><p>Cuidados com rodas e pneus.</p></article><article class="card"><h3>Troca de óleo</h3><p>Manutenção periódica do motor.</p></article><article class="card"><h3>Outros serviços</h3><p>Fale com a equipe sobre barulhos ou outros sinais do veículo.</p></article></div><div class="notice">A Pitstop Autocenter não atende veículos movidos a diesel.</div></div></section>';
echo '<section class="section about" id="sobre"><div class="wrap aboutgrid"><img src="pitstop-assets/servico-motor.jpg" alt="Mecânico trabalhando no motor de um carro" loading="lazy" decoding="async"><div><p class="eyebrow">Pitstop Autocenter</p><h2>Segurança em cada serviço, com tudo explicado.</h2><p class="muted">Nosso mecânico tem segurança no serviço que está realizando, atenção aos detalhes e explica com clareza o que está sendo feito no seu carro.</p><p><strong>9 anos de experiência · Atendimento atencioso · Explicação clara</strong></p><a class="btn dark" href="https://wa.me/' . e($wa) . '?text=%F0%9F%91%8B%20Ol%C3%A1%21%20Quero%20conversar%20sobre%20um%20servi%C3%A7o%20para%20meu%20carro.%20%F0%9F%94%A7" target="_blank" rel="noopener">💬 Converse com a Pitstop</a></div></div></section>';
echo '<section class="section products" id="estoque"><div class="wrap"><div class="center"><p class="eyebrow">Estoque de peças</p><h2>Consulte as peças disponíveis</h2><p class="muted">Confira as especificações de aplicação e fale conosco para confirmar compatibilidade e disponibilidade.</p></div>';
if ($error !== '') echo '<p class="msg error">' . e($error) . '</p>';
if ($notice !== '') echo '<p class="msg">' . e($notice) . '</p>';
if (count($products) > 0) {
    echo '<div class="cards">';
    foreach ($products as $p) {
        $detail = trim($p['specification'] . ($p['part_model'] ? ' · Modelo da peça: ' . $p['part_model'] : '') . ' · Marca: ' . $p['brand'] . ' · Veículo: ' . $p['vehicle_model'] . ' · Ano: ' . $p['vehicle_years']);
        echo '<article class="card product"><div><h3>' . e($p['name']) . '</h3><p>' . e($detail) . '</p><small>' . ((int)$p['quantity'] > 0 ? 'Disponível: ' . (int)$p['quantity'] : 'Consulte disponibilidade') . '</small></div><div class="price">' . money_br(money_to_cents((string)$p['price'])) . '</div><a class="btn" href="#pedir-orcamento" data-product="' . (int)$p['id'] . '" data-label="' . e($p['name']) . '">Pedir orçamento</a></article>';
    }
    echo '</div>';
} else {
    echo '<p class="muted center">Ainda não há peças cadastradas. Chame a Pitstop para consultar o estoque.</p>';
}
echo '<form class="formbox" id="pedir-orcamento" method="post"><h3>Solicitar orçamento</h3><p class="muted">A equipe recebe seu pedido e monta a proposta com você.</p><input type="hidden" name="action" value="quote_request"><input type="hidden" name="csrf" value="' . e(csrf_token()) . '"><div class="hidden"><label>Não preencha este campo</label><input name="website" tabindex="-1" autocomplete="off"></div><div class="grid2"><div><label for="name">Seu nome</label><input id="name" name="name" maxlength="150" autocomplete="name" required></div><div><label for="phone">WhatsApp com DDD</label><input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" required></div><div><label for="email">E-mail</label><input id="email" name="email" type="email" maxlength="190" autocomplete="email" required></div><div><label for="vehicle">Carro (modelo e ano)</label><input id="vehicle" name="vehicle" maxlength="180" placeholder="Ex.: modelo e ano" required></div></div><label for="requested_item">Peça ou serviço desejado</label><select id="requested_item" name="requested_item" required><option value="">Selecione uma peça ou descreva abaixo</option>';
foreach ($products as $p) echo '<option value="' . e($p['name'] . ' — ' . $p['vehicle_model'] . ' (' . $p['vehicle_years'] . ')') . '">' . e($p['name'] . ' — ' . $p['vehicle_model'] . ' (' . $p['vehicle_years'] . ')') . '</option>';
echo '<option value="Outro serviço/peça">Outro serviço/peça</option></select><label for="notes">Detalhes ou observações</label><textarea id="notes" name="notes" maxlength="1500" placeholder="Conte o que precisa. Para outro item, informe nome e especificações."></textarea><p class="privacy-note"><label style="font-weight:400"><input type="checkbox" name="privacy_ack" value="yes" required style="width:auto"> Li o <a href="privacidade.php" target="_blank">aviso de privacidade</a> e entendo que meus dados serão usados para preparar e acompanhar este orçamento.</label></p><button class="btn" type="submit">Enviar pedido de orçamento</button></form></div></section>';
echo '<section class="section"><div class="wrap"><div class="center"><p class="eyebrow">A oficina e o cuidado de perto</p><h2>Conheça a Pitstop</h2></div><div class="gallery"><img src="pitstop-assets/oficina-boxes.jpg" alt="Área interna da oficina" loading="lazy" decoding="async"><img src="pitstop-assets/frente-oficina.jpg" alt="Entrada da oficina" loading="lazy" decoding="async"><img src="pitstop-assets/carros-atendimento.jpg" alt="Carros na oficina" loading="lazy" decoding="async"><img src="pitstop-assets/oficina-equipe-carro.jpg" alt="Mecânico da equipe junto a um carro" loading="lazy" decoding="async"><img src="pitstop-assets/mecanico-carro.jpg" alt="Mecânico verificando a roda de um carro" loading="lazy" decoding="async"></div></div></section>';
echo '<section class="section reviews"><div class="wrap"><div class="center"><p class="eyebrow">Quem já conhece recomenda</p><h2>Palavras de clientes da Pitstop</h2><p>Comentários compartilhados por clientes no Instagram.</p></div><div class="reviewgrid"><blockquote><p>“Já é a segunda vez que levo meu carro na oficina de Marcelino..e o atendimento é ótimo e profissional. Passa bastante confiança e honestidade. Super indico. E já ganhou duas clientes, eu e minha mãe.”</p><footer>Cliente da Pitstop · Instagram</footer></blockquote><blockquote><p>“Confiança e honestidade é com esse cara, Marcelino é uma pessoa excepcional e muito profissional. Indico pra qualquer um, sem medo.”</p><footer>Cliente da Pitstop · Instagram</footer></blockquote></div><div class="review-invite"><div><h3>Já levou seu carro à Pitstop?</h3><p>Conte como foi sua experiência pelo WhatsApp.</p></div><a class="btn" href="https://wa.me/' . e($wa) . '?text=%F0%9F%91%8B%20Ol%C3%A1%21%20Quero%20compartilhar%20minha%20experi%C3%AAncia%20com%20a%20Pitstop.%20%E2%AD%90" target="_blank" rel="noopener">⭐ Enviar depoimento</a></div></div></section>';
echo '<section class="section" id="localizacao"><div class="wrap"><div class="center"><p class="eyebrow">Visite a oficina</p><h2>Estamos no Jardim Oceania</h2><p class="muted">João Pessoa — PB · Seg–Sex, 8h às 17h · Sábado, 8h às 12h</p></div><div class="visitgrid"><div class="visit"><h3>Pitstop Autocenter</h3><p>Jardim Oceania<br>João Pessoa — PB</p><table class="hours"><tr><td>Segunda a sexta</td><td>8h às 17h</td></tr><tr><td>Sábado</td><td>8h às 12h</td></tr></table><a class="btn dark" href="https://wa.me/' . e($wa) . '?text=%F0%9F%91%8B%20Ol%C3%A1%21%20Quero%20combinar%20um%20hor%C3%A1rio%20para%20levar%20meu%20carro%20na%20Pitstop.%20%F0%9F%9A%97" target="_blank" rel="noopener">📅 Combinar horário</a><p style="margin-top:16px"><a href="https://www.google.com/maps/place/PITSTOP+AUTOCENTER/@-7.0950714,-34.8369517,17z/data=!3m1!4b1!4m6!3m5!1s0x7acdd005592c71b:0xec6cafd3497fae1b!8m2!3d-7.0950714!4d-34.8369517!16s%2Fg%2F11zz3c_gxd" target="_blank" rel="noopener">⭐ Avaliar no Google Maps ↗</a><br><a href="https://www.instagram.com/pitstopjp/" target="_blank" rel="noopener">📸 Instagram da Pitstop ↗</a></p></div><div class="map"><iframe title="Mapa da Pitstop Autocenter" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=-7.0950714%2C-34.8369517&z=16&output=embed"></iframe></div></div></div></section>';
echo '<script>document.querySelectorAll("a[data-product]").forEach(a=>a.addEventListener("click",()=>{const s=document.getElementById("requested_item");if(s){const label=a.dataset.label;for(const o of s.options){if(o.textContent.startsWith(label)){s.value=o.value;break}}}}));</script>';
site_footer();
