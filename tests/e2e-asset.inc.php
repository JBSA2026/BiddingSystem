<?php
/**
 * Acquired Asset Sale mode checks (included by tests/e2e.php after the bidding-mode checks).
 * Uses $ADM (super admin), $AP (approving officer), $A (juan) and $B (maria) from the main suite.
 */
/** @var Client $ADM @var Client $AP @var Client $A @var Client $B @var int $uidA @var int $uidB @var string $pdf */

$visibleText = static function (string $html): string {
    $html = preg_replace('#<(script|style|textarea)\b.*?</\1>#is', ' ', $html) ?? $html;
    return html_entity_decode(strip_tags($html));
};
$auctionWords = static fn(string $text): array => preg_match_all('/(?<![\w.\/@-])(bid|bids|bidder|bidders|bidding|auction|winning bidder)(?![\w\/@-]|\.[A-Za-z0-9])/i', $text, $m) ? array_unique($m[0]) : [];

// ---- switch mode
$ADM->req('admin/settings.php');
$ADM->req('admin/settings.php', ['_csrf' => $ADM->csrf(), 'action' => 'save_mode', 'site_mode' => 'asset_sale', 'publish_legal' => '1']);
$terms = db()->query("SELECT title, version FROM legal_documents WHERE doc_type='terms' AND is_current=1")->fetch();
check('[Asset] Mode switched + asset-sale terms published', str_contains($ADM->last, 'Acquired Asset Sale') && $terms['title'] === 'Terms and Conditions of Sale' && $terms['version'] === '2.0', flashText($ADM->last));
check('[Asset] Footer shows Cityland Pasong Tamo contact details', str_contains($html = (new Client('contact'))->req(''), '6264 Calle Estacion') && str_contains($html, 'Lobby: <a href="tel:0288886412">(02) 8888-6412</a>') && str_contains($html, 'www.cpti6264.com.ph'));
check('[Asset] Site name updated', db()->query("SELECT svalue FROM settings WHERE skey='site_name'")->fetchColumn() === 'Cityland Acquired Assets for Sale');

$pub = new Client('asset_pub');
$html = $pub->req('');
$words = $auctionWords($visibleText($html));
check('[Asset] Home page has no bidding/auction wording', !$words && str_contains($html, 'Acquired Assets for Sale') && str_contains($html, 'Selling price'), implode(', ', $words));
foreach (['how-it-works.php', 'terms.php', 'privacy.php', 'register.php', 'login.php'] as $pg) {
    $words = $auctionWords($visibleText($pub->req($pg)));
    check("[Asset] {$pg} has no bidding wording", !$words, implode(', ', $words));
}

// ---- properties: negotiated, first come first served
$mk = static function (string $name, string $method, array $terms, array $extra = []) use ($ADM): int {
    $ADM->req('admin/property_edit.php');
    $ADM->req('admin/property_edit.php', ['_csrf' => $ADM->csrf(), 'id' => '0', 'action' => 'save', 'name' => $name, 'property_type_id' => '1', 'location' => 'Makati', 'city' => 'Makati',
        'starting_price' => '4,000,000', 'opening_at' => date('Y-m-d\TH:i', time() - 120), 'closing_at' => date('Y-m-d\TH:i', time() + 86400 * 5),
        'bid_mode' => 'multiple', 'gps_mode' => 'optional', 'higher_only' => '1', 'require_approved_account' => '1', 'is_published' => '1',
        'sale_method' => $method] + array_combine(array_map(static fn($i) => "payment_terms[$i]", array_keys($terms)), $terms) + $extra);
    return (int) db()->query('SELECT MAX(id) FROM properties')->fetchColumn();
};
$neg = $mk('Asset Negotiated Unit', 'negotiated', ['cash', 'installment'], ['min_down_pct' => '20', 'max_installment_months' => '36', 'reservation_fee' => '50,000', 'reservation_days' => '7']);
$fcfs = $mk('Asset FCFS Parking', 'fcfs', ['cash', 'bank'], ['min_down_pct' => '20', 'reservation_fee' => '25,000', 'reservation_days' => '5']);
$pn = db()->query("SELECT * FROM properties WHERE id=$neg")->fetch();
$pf = db()->query("SELECT * FROM properties WHERE id=$fcfs")->fetch();
check('[Asset] Properties saved with sale method, terms and fee', $pn['sale_method'] === 'negotiated' && $pn['payment_terms'] === 'cash,installment' && $pn['reservation_fee'] === '50000.00'
    && $pf['sale_method'] === 'fcfs' && $pf['bid_mode'] === 'single' && (int) $pf['antisnipe_enabled'] === 0, json_encode([$pn['sale_method'], $pn['payment_terms'], $pf['sale_method']]));

// buyers accept the new terms
foreach ([$A, $B] as $c) {
    $c->req('consent.php');
    $c->req('consent.php', ['_csrf' => $c->csrf(), 'accept_terms' => '1', 'accept_privacy' => '1', 'accept_processing' => '1']);
}
$html = $A->req('property.php?ref=' . $pn['ref_no']);
$words = $auctionWords($visibleText($html));
check('[Asset] Property page: offer wording, payment terms, no countdown', !$words && str_contains($html, 'Accepting offers until') && str_contains($html, 'name="payment_term"')
    && !str_contains($html, 'data-countdown') && str_contains($html, 'data-eligible="1"'), implode(', ', $words) . ' ' . flashText($html));

// ---- negotiated sale: payment terms validation, counter-offer, decline, select
$A->req('bid.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $neg, 'action' => 'bid', 'amount' => '4,000,000', 'accept_terms' => '1', 'gps_status' => 'denied',
    'payment_term' => 'installment', 'down_payment_pct' => '10', 'installment_months' => '24']);
check('[Asset] Down payment below minimum rejected', str_contains($A->last, 'down payment between 20%'), flashText($A->last));
$A->req('property.php?ref=' . $pn['ref_no']);
$A->req('bid.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $neg, 'action' => 'bid', 'amount' => '4,000,000', 'accept_terms' => '1', 'gps_status' => 'denied',
    'payment_term' => 'bank']);
check('[Asset] Payment term not offered is rejected', str_contains($A->last, 'payment terms offered'), flashText($A->last));
$A->req('property.php?ref=' . $pn['ref_no']);
$A->req('bid.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $neg, 'action' => 'bid', 'amount' => '4,000,000', 'accept_terms' => '1', 'gps_status' => 'denied',
    'payment_term' => 'installment', 'down_payment_pct' => '25', 'installment_months' => '24']);
check('[Asset] Offer accepted with installment terms (OFR reference)', str_contains($A->location, 'acknowledgment.php') && str_contains($A->last, 'Installment — 25% down, 24 months') && preg_match('/OFR-\d{8}-/', $A->last) === 1, flashText($A->last));
$words = $auctionWords($visibleText($A->last));
check('[Asset] Acknowledgment has no bidding wording', !$words, implode(', ', $words));
$bidA = db()->query("SELECT * FROM bids WHERE property_id=$neg AND user_id=$uidA ORDER BY id DESC LIMIT 1")->fetch();

$B->req('property.php?ref=' . $pn['ref_no']);
$B->req('bid.php', ['_csrf' => $B->csrf(), 'property_id' => (string) $neg, 'action' => 'bid', 'amount' => '4,050,000', 'accept_terms' => '1', 'gps_status' => 'denied', 'payment_term' => 'cash']);
$bidB = db()->query("SELECT * FROM bids WHERE property_id=$neg AND user_id=$uidB ORDER BY id DESC LIMIT 1")->fetch();
check('[Asset] Second buyer offer (cash)', $bidB && $bidB['payment_term'] === 'cash', flashText($B->last));

$ADM->req("admin/property_bids.php?id=$neg");
check('[Asset] Admin sees payment terms and respond actions', str_contains($ADM->last, 'Installment — 25% down, 24 months') && str_contains($ADM->last, 'Send counter-offer'));
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $neg, 'action' => 'counter', 'bid_id' => (string) $bidA['id'], 'counter_amount' => '3,900,000', 'remarks' => '']);
check('[Asset] Counter-offer must be higher than the offer', str_contains($ADM->last, 'must be higher'), flashText($ADM->last));
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $neg, 'action' => 'counter', 'bid_id' => (string) $bidA['id'], 'counter_amount' => '4,200,000', 'remarks' => 'Best we can do']);
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $neg, 'action' => 'decline', 'bid_id' => (string) $bidB['id'], 'remarks' => 'Below appraisal']);
check('[Asset] Counter-offer and decline recorded', (int) db()->query("SELECT COUNT(*) FROM offer_decisions WHERE property_id=$neg")->fetchColumn() === 2);
$html = $A->req('property.php?ref=' . $pn['ref_no']);
preg_match('/name="decision_id" value="(\d+)"/', $html, $dm);
check('[Asset] Buyer sees counter-offer', str_contains($html, 'Counter-offer from Cityland: ₱4,200,000.00') && !empty($dm[1]));
$html = $B->req('property.php?ref=' . $pn['ref_no']);
check('[Asset] Declined buyer is told and can revise', str_contains($html, 'Your offer was not accepted: Below appraisal'));
check('[Asset] Counter-offer email queued', (bool) db()->query("SELECT 1 FROM email_queue WHERE to_email='juan@example.com' AND subject LIKE 'Counter-offer received%'")->fetchColumn());
$A->req('bid.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $neg, 'action' => 'accept_counter', 'decision_id' => $dm[1] ?? '0', 'accept_terms' => '1', 'gps_status' => 'not_requested']);
$bidA2 = db()->query("SELECT * FROM bids WHERE property_id=$neg AND user_id=$uidA ORDER BY id DESC LIMIT 1")->fetch();
check('[Asset] Counter-offer accepted = revised offer, same payment terms', $bidA2['amount'] === '4200000.00' && $bidA2['bid_type'] === 'revision' && $bidA2['payment_term'] === 'installment' && (int) $bidA2['installment_months'] === 24, flashText($A->last));
$ADM->req("admin/property_bids.php?id=$neg");
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $neg, 'action' => 'select_offer', 'bid_id' => (string) $bidA2['id']]);
check('[Asset] Selected offer closes offers for review', db()->query("SELECT status FROM properties WHERE id=$neg")->fetchColumn() === 'under_evaluation', flashText($ADM->last));
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $neg, 'action' => 'eval', 'user_id' => (string) $uidA, 'eval_status' => 'qualified', 'remarks' => 'Documents complete']);
$ADM->req("admin/award.php?property=$neg");
$ADM->req('admin/award.php', ['_csrf' => $ADM->csrf(), 'property_id' => (string) $neg, 'action' => 'recommend', 'winner_id' => (string) $uidA, 'remarks' => 'Accepted counter-offer']);
$awardId = (int) db()->query("SELECT id FROM awards WHERE property_id=$neg AND status='pending_approval'")->fetchColumn();
$AP->req("admin/award.php?property=$neg");
$AP->req('admin/award.php', ['_csrf' => $AP->csrf(), 'property_id' => (string) $neg, 'action' => 'approve', 'award_id' => (string) $awardId, 'approval_reference' => 'MEMO-AS-1', 'remarks' => 'OK', 'confirm_password' => 'Approver456y', 'confirm' => '1']);
check('[Asset] Sale approved → Sold', db()->query("SELECT status FROM properties WHERE id=$neg")->fetchColumn() === 'awarded', flashText($AP->last));
$mail = db()->query("SELECT subject, body_html FROM email_queue WHERE to_email='juan@example.com' ORDER BY id DESC LIMIT 1")->fetch();
check('[Asset] Notice of Acceptance email asks for reservation fee', str_starts_with($mail['subject'], 'Notice of Acceptance') && str_contains($mail['body_html'], 'reservation fee of ₱50,000.00') && !$auctionWords($visibleText($mail['body_html'])), $mail['subject'] . ' ' . implode(',', $auctionWords($visibleText($mail['body_html']))));
$html = $A->req('dashboard.php');
check('[Asset] Dashboard prompts for reservation fee', str_contains($html, 'Reservation fee of ₱50,000.00') && str_contains($html, 'Pay reservation fee'));
$A->req("payment.php?property=$neg&purpose=reservation");
check('[Asset] Reservation fee page shows amount and due date', $A->code === 200 && str_contains($A->last, '₱50,000.00') && str_contains($A->last, 'Pay on or before'));
$A->req('payment.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $neg, 'purpose' => 'reservation', 'method' => 'gcash', 'reference_no' => 'GC-123456']);
check('[Asset] Reservation fee submitted', (bool) db()->query("SELECT 1 FROM payments WHERE property_id=$neg AND user_id=$uidA AND purpose='reservation' AND amount=50000 AND status='pending'")->fetchColumn(), flashText($A->last));
$B->req("payment.php?property=$neg&purpose=reservation");
check('[Asset] Non-buyer cannot open reservation fee page', $B->code === 404);
$ADM->req('admin/payments.php');
check('[Asset] Admin payments list shows reservation fee', str_contains($ADM->last, 'Reservation fee') && str_contains($ADM->last, 'GC-123456'));

// ---- first come, first served
$B->req('property.php?ref=' . $pf['ref_no']);
$B->req('bid.php', ['_csrf' => $B->csrf(), 'property_id' => (string) $fcfs, 'action' => 'bid', 'amount' => '3,500,000', 'accept_terms' => '1', 'gps_status' => 'denied', 'payment_term' => 'cash']);
check('[Asset] FCFS offer below selling price rejected', str_contains($B->last, 'at least the minimum offer'), flashText($B->last));
$B->req('property.php?ref=' . $pf['ref_no']);
$B->req('bid.php', ['_csrf' => $B->csrf(), 'property_id' => (string) $fcfs, 'action' => 'bid', 'amount' => '4,000,000', 'accept_terms' => '1', 'gps_status' => 'denied', 'payment_term' => 'bank', 'down_payment_pct' => '30']);
$pf2 = db()->query("SELECT * FROM properties WHERE id=$fcfs")->fetch();
check('[Asset] First offer at selling price reserves the property', $pf2['status'] === 'under_evaluation' && (int) $pf2['reserved_user_id'] === $uidB && str_contains($B->last, 'reserved for you'), flashText($B->last));
$A->req('property.php?ref=' . $pf['ref_no']);
check('[Asset] Others see Reserved and cannot offer', str_contains($A->last, 'Reserved') && !str_contains($A->last, 'id="bid-form"'));
check('[Asset] Reserved buyer emailed with reservation fee', (bool) db()->query("SELECT 1 FROM email_queue WHERE to_email='maria@example.com' AND subject LIKE 'Property reserved for you%' AND body_html LIKE '%₱25,000.00%'")->fetchColumn());
$ADM->req("admin/property_bids.php?id=$fcfs");
check('[Asset] Admin sees reservation panel', str_contains($ADM->last, 'Reserved — first come, first served') && str_contains($ADM->last, 'Release reservation'));
$ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $fcfs, 'action' => 'release', 'reason' => 'Reservation fee not paid']);
$pf3 = db()->query("SELECT * FROM properties WHERE id=$fcfs")->fetch();
check('[Asset] Release reservation reopens offers', $pf3['status'] === 'open' && $pf3['reserved_user_id'] === null, flashText($ADM->last));
$A->req('property.php?ref=' . $pf['ref_no']);
$A->req('bid.php', ['_csrf' => $A->csrf(), 'property_id' => (string) $fcfs, 'action' => 'bid', 'amount' => '4,100,000', 'accept_terms' => '1', 'gps_status' => 'denied', 'payment_term' => 'cash']);
$pf4 = db()->query("SELECT * FROM properties WHERE id=$fcfs")->fetch();
check('[Asset] Next buyer reserves after release', (int) $pf4['reserved_user_id'] === $uidA && $pf4['status'] === 'under_evaluation', flashText($A->last));
$ADM->req("admin/property_bids.php?id=$fcfs");
foreach ([$uidA, $uidB] as $u) {
    $ADM->req('admin/property_bids.php', ['_csrf' => $ADM->csrf(), 'id' => (string) $fcfs, 'action' => 'eval', 'user_id' => (string) $u, 'eval_status' => 'qualified', 'remarks' => 'OK']);
}
$ADM->req("admin/award.php?property=$fcfs");
check('[Asset] Recommendation follows the reserved buyer, not the highest offer', str_contains($ADM->last, 'value="' . $uidA . '" required checked'), substr(strip_tags($ADM->last), 0, 200));
$ADM->req("admin/property_bids.php?id=$fcfs");
check('[Asset] Offer chain with payment terms verifies', str_contains($ADM->last, 'Verified</span>'));
$ADM->req("admin/property_bids.php?id=$neg");
check('[Asset] Negotiated chain verifies', str_contains($ADM->last, 'Verified</span>'));
foreach (['admin/index.php', 'admin/properties.php', 'admin/settings.php', "admin/property_edit.php?id=$fcfs", 'admin/payments.php', "admin/award.php?property=$neg"] as $pg) {
    $ADM->req($pg);
    check("[Asset] {$pg} renders", $ADM->code === 200 && !str_contains($ADM->last, 'Something went wrong') && !str_contains($ADM->last, 'Warning:'));
}
$words = $auctionWords($visibleText($A->req('dashboard.php')));
check('[Asset] Dashboard has no bidding wording', !$words, implode(', ', $words));

// ---- switch back to bidding mode for the remaining checks
$ADM->req('admin/settings.php');
$ADM->req('admin/settings.php', ['_csrf' => $ADM->csrf(), 'action' => 'save_mode', 'site_mode' => 'bidding']);
check('[Asset] Switched back to bidding mode', db()->query("SELECT svalue FROM settings WHERE skey='site_mode'")->fetchColumn() === 'bidding' && str_contains($pub->req(''), 'one bid at a time'));

// ---- database update from the previous version (schema v1 → v2)
$oldSchema = (string) @shell_exec('cd ' . escapeshellarg(ROOT) . ' && git show 7e0d277:install/schema.sql 2>/dev/null');
if ($oldSchema !== '') {
    $cfgFile = (string) getenv('CL_CONFIG');
    $cfg = require $cfgFile;
    $mig = $cfg['db']['name'] . '_mig';
    $pdoRoot = new PDO("mysql:host={$cfg['db']['host']};port={$cfg['db']['port']};charset=utf8mb4", $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdoRoot->exec("DROP DATABASE IF EXISTS `$mig`");
    $pdoRoot->exec("CREATE DATABASE `$mig` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdoRoot->exec("USE `$mig`");
    foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $oldSchema)) ?: [])) as $stmt) {
        $pdoRoot->exec($stmt);
    }
    $cfg['db']['name'] = $mig;
    $tmpCfg = sys_get_temp_dir() . '/cityland-mig-config.php';
    file_put_contents($tmpCfg, '<?php return ' . var_export($cfg, true) . ';');
    shell_exec('CL_CONFIG=' . escapeshellarg($tmpCfg) . ' php -r ' . escapeshellarg('require "' . ROOT . '/app/bootstrap.php";') . ' 2>&1');
    $cols = $pdoRoot->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$mig' AND ((TABLE_NAME='properties' AND COLUMN_NAME IN ('sale_method','payment_terms','reservation_fee','reserved_user_id')) OR (TABLE_NAME='bids' AND COLUMN_NAME IN ('payment_term','down_payment_pct','installment_months')))")->fetchColumn();
    $ver = $pdoRoot->query("SELECT svalue FROM `$mig`.settings WHERE skey='schema_version'")->fetchColumn();
    $od = $pdoRoot->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$mig' AND TABLE_NAME='offer_decisions'")->fetchColumn();
    $addr = $pdoRoot->query("SELECT svalue FROM `$mig`.settings WHERE skey='contact_address'")->fetchColumn();
    $lobby = $pdoRoot->query("SELECT svalue FROM `$mig`.settings WHERE skey='contact_lobby_phone'")->fetchColumn();
    check('[Asset] Existing installation is updated automatically (v1 → v3)', (int) $cols === 7 && $ver === '3' && (int) $od === 1, "cols=$cols ver=$ver od=$od");
    check('[Asset] Old default contact details replaced with Cityland Pasong Tamo details', str_starts_with((string) $addr, 'Penthouse, CPT Condominium Bldg.') && $lobby === '(02) 8888-6412', "$addr / $lobby");
    $pdoRoot->exec("UPDATE `$mig`.settings SET svalue='2' WHERE skey='schema_version'");
    $pdoRoot->exec("UPDATE `$mig`.settings SET svalue='Custom Address 1' WHERE skey='contact_address'");
    shell_exec('CL_CONFIG=' . escapeshellarg($tmpCfg) . ' php -r ' . escapeshellarg('require "' . ROOT . '/app/bootstrap.php";') . ' 2>&1');
    check('[Asset] Contact details an admin changed are kept', $pdoRoot->query("SELECT svalue FROM `$mig`.settings WHERE skey='contact_address'")->fetchColumn() === 'Custom Address 1');
    $pdoRoot->exec("DROP DATABASE `$mig`");
}
