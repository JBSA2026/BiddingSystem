<?php /** @var string $pageTitle @var ?array $admin @var int $unread @var int $pendingApprovals */
$nav = [
    ['index.php', 'Dashboard', 'dashboard.view'],
    ['properties.php', 'Properties', 'properties.view'],
    ['bidders.php', 'Bidders', 'bidders.view'],
    ['bids.php', 'All Bids', 'bids.view'],
    ['approvals.php', 'Approvals', 'dashboard.view'],
    ['payments.php', asset_mode() ? 'Payments' : 'Bid Security', 'payments.view'],
    ['reports.php', 'Reports', 'reports.export'],
    ['audit.php', 'Audit Trail', 'audit.view'],
    ['requirements.php', 'Requirements', 'settings.manage'],
    ['legal.php', 'Terms & Privacy', 'settings.manage'],
    ['users.php', 'Administrators', 'users.manage'],
    ['settings.php', 'Settings', 'settings.manage'],
    ['backup.php', 'Backup', 'backup.manage'],
    ['license.php', 'License', 'dashboard.view'],
];
if (is_testing()) {
    $nav[] = ['testtools.php', 'Test tools', 'settings.manage'];
}
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<title><?= e($pageTitle) ?> · Admin · <?= e(setting('company_name', 'Cityland')) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon-64.png')) ?>" type="image/png">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="admin" data-base="<?= e(base_url()) ?>" data-feed="<?= e(url('admin/notifications_feed.php')) ?>" data-notif-page="<?= e(url('admin/notifications.php')) ?>">
<?php if (is_testing()): ?><div class="test-banner" role="note"><strong>TEST ENVIRONMENT</strong> — not the live system. <a href="<?= e(url('dev/mailbox.php')) ?>">Test mailbox</a><?php if (can('settings.manage')): ?> · <a href="<?= e(url('admin/testtools.php')) ?>">Test tools</a><?php endif; ?></div><?php endif; ?>
<?php $lic = License::status(); if ($lic['enforced'] && in_array($lic['state'], ['expiring', 'grace'], true)): ?><div class="license-banner <?= $lic['state'] === 'grace' ? 'is-grace' : '' ?>" role="alert"><strong>License:</strong> <?= e($lic['message']) ?> <a href="<?= e(url('admin/license.php')) ?>">View license</a><?php if (License::payLink() !== ''): ?> · <a href="<?= e(url('admin/license.php#renew')) ?>"><strong>Renew online</strong></a><?php endif; ?></div><?php endif; ?>
<div class="admin-shell">
  <aside class="admin-sidebar" id="admin-sidebar">
    <a class="admin-brand" href="<?= e(url('admin/')) ?>"><span class="logo-chip"><img src="<?= e(asset('img/logo.png')) ?>" alt="" width="40" height="40"></span><span><strong><?= e(setting('company_name', 'Cityland')) ?></strong><small>Bidding Admin</small></span></a>
    <nav aria-label="Admin">
      <?php foreach ($nav as [$file, $label, $perm]): if (!can($perm)) continue; ?>
        <a href="<?= e(url('admin/' . $file)) ?>" class="<?= $current === $file ? 'active' : '' ?>"><?= e($label) ?>
          <?php if ($file === 'approvals.php' && $pendingApprovals): ?><span class="count-pill"><?= (int) $pendingApprovals ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
  </aside>
  <div class="admin-main">
    <header class="admin-topbar">
      <button class="nav-toggle dark" type="button" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Toggle menu"><span></span><span></span><span></span></button>
      <h1 class="admin-title"><?= e($pageTitle) ?></h1>
      <div class="admin-user">
        <button class="icon-btn on-light" type="button" data-theme-toggle aria-label="Switch between light and dark mode" title="Light / dark mode"><span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span></button>
        <?php require APP_DIR . '/views/bell.php'; ?>
        <a href="<?= e(url('admin/account.php')) ?>" class="topbar-link"><?= e($admin['name'] ?? '') ?> <small class="muted">(<?= e(Rbac::label($admin['role'] ?? '')) ?>)</small></a>
        <form method="post" action="<?= e(url('admin/logout.php')) ?>" class="inline-form"><?= Csrf::field() ?><button class="btn btn-sm btn-outline" type="submit">Sign out</button></form>
      </div>
    </header>
    <div class="admin-content">
