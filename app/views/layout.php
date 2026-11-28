<?php
$accent = setting('accent'); $side = setting('sidebar');
$mods = module_registry(); $on = enabled_modules(); $adm = admin_registry();
$route = $_GET['r'] ?? 'dashboard';
$label = $mods[$route]['label'] ?? ($adm[$route]['label'] ?? 'Dashboard');
$pageTitle = (($title ?? '') !== '' ? $title : t($label)) . ' · ' . setting('institute_name');
?><!doctype html>
<html lang="<?= e(setting('language')) ?>" data-theme="<?= e(setting('theme')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
<style>:root{--accent:<?= e($accent) ?>;--on-accent:<?= on_color($accent) ?>;--side:<?= e($side) ?>;--on-side:<?= on_color($side) ?>}</style>
<script>try{var t=localStorage.getItem('lms-theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
</head>
<body>
<div class="shell">
  <aside class="side" id="side">
    <div class="brand">
      <?php if (setting('logo')): ?><img src="<?= e(setting('logo')) ?>" alt="" class="brand-logo">
      <?php else: ?><span class="brand-mark"><?= e(mb_substr(setting('institute_name'), 0, 1)) ?></span><?php endif; ?>
      <div class="brand-text"><strong><?= e(setting('institute_name')) ?></strong><?php if (setting('tagline')): ?><small><?= e(setting('tagline')) ?></small><?php endif; ?></div>
    </div>
    <nav>
      <?php foreach ($mods as $k => $m): if (!in_array($k, $on, true)) continue; ?>
        <a href="<?= url($k) ?>" class="<?= $route === $k ? 'on' : '' ?>"><?= icon($m['icon']) ?><span><?= e(t($m['label'])) ?></span></a>
      <?php endforeach; ?>
      <?php if ($user['role'] === 'admin'): ?><div class="navsep"></div>
        <?php foreach ($adm as $k => $m): ?>
          <a href="<?= url($k) ?>" class="<?= $route === $k ? 'on' : '' ?>"><?= icon($m['icon']) ?><span><?= e(t($m['label'])) ?></span></a>
        <?php endforeach; ?>
      <?php endif; ?>
    </nav>
    <div class="side-foot">
      <a href="<?= url('account') ?>" class="<?= $route === 'account' ? 'on' : '' ?>"><?= icon('user') ?><span><?= e($user['name']) ?></span></a>
      <a href="<?= url('logout') ?>"><?= icon('logout') ?><span><?= e(t('Sign out')) ?></span></a>
    </div>
  </aside>
  <main class="main">
    <header class="top">
      <button class="btn ghost" id="menuBtn" type="button" aria-label="Menu">☰</button>
      <div class="grow"></div>
      <span class="today"><?= date('l, j F Y') ?></span>
      <button class="btn ghost" id="themeBtn" type="button" title="Light / dark"><?= icon('moon') ?></button>
    </header>
    <div class="content">
      <?php foreach (take_flashes() as [$type, $msg]): ?><div class="flash <?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
      <?= $content ?>
    </div>
  </main>
</div>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
