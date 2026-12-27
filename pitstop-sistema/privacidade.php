<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
site_header('Aviso de privacidade | Pitstop Autocenter', 'Informações sobre os dados enviados ao solicitar um orçamento à Pitstop Autocenter.');
$wa = preg_replace('/\D+/', '', (string)($config['whatsapp'] ?? '5583988221501'));
?>
<section class="section"><div class="wrap" style="max-width:800px">
<p class="eyebrow">Privacidade</p>
<h1 style="font-size:clamp(2.2rem,5vw,3.5rem)">Como usamos os dados do pedido de orçamento</h1>
<p>Este aviso descreve os dados tratados pelo catálogo e formulário de orçamento da Pitstop Autocenter. A empresa deve conferir se o texto corresponde ao funcionamento real do sistema e aos contratos com seus fornecedores.</p>
<h2>Dados e finalidade</h2>
<p>Ao solicitar um orçamento, o formulário pede nome, telefone/WhatsApp, e-mail, modelo e ano do veículo, peça ou serviço desejado e observações. A equipe usa esses dados para identificar e responder ao pedido, preparar a proposta e acompanhar o atendimento. Não informe dados sensíveis no campo de observações.</p>
<h2>Acesso, armazenamento e retenção</h2>
<p>Os pedidos e dados relacionados ficam no banco de dados da hospedagem e podem ser acessados pela equipe autorizada no painel administrativo. A Pitstop deve limitar os acessos, proteger o painel e definir um prazo de retenção compatível com a finalidade e com obrigações aplicáveis. Quando não houver mais necessidade de manter os registros, a equipe deve avaliar a eliminação ou anonimização, observadas as obrigações de guarda.</p>
<h2>Serviços externos</h2>
<p>A hospedagem fornece a infraestrutura do catálogo e do banco de dados. Os links de WhatsApp abrem uma conversa externa; a pessoa escolhe se envia a mensagem. O mapa da página inicial é fornecido pelo Google Maps. Cada serviço externo trata dados conforme suas próprias políticas.</p>
<h2>Seus direitos e contato</h2>
<p>Para pedir confirmação, acesso ou correção, ou solicitar eliminação, bloqueio ou anonimização quando cabíveis, fale com a Pitstop pelo <a href="https://wa.me/<?= e($wa) ?>?text=%F0%9F%94%90%20Ol%C3%A1%2C%20quero%20tirar%20uma%20d%C3%BAvida%20sobre%20privacidade%20e%20meus%20dados.%20%F0%9F%91%8B" target="_blank" rel="noopener">WhatsApp (83) 98822-1501</a>. A equipe analisará o pedido e explicará se algum registro precisa ser mantido para concluir o atendimento ou cumprir obrigação aplicável.</p>
<p>Controlador informado neste site: Pitstop Autocenter, João Pessoa, PB. Para dúvidas sobre um pedido específico, use o canal acima.</p>
<p class="notice">A loja deve confirmar o período de retenção, fornecedores, contatos e demais práticas antes de operar o sistema. Este aviso é informativo e não substitui revisão jurídica.</p>
<a class="btn dark" href="index.php">Voltar ao site</a>
</div></section>
<?php site_footer(); ?>
