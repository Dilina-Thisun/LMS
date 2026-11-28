<?php $accent = setting('accent'); $side = setting('sidebar'); ?><!doctype html>
<html lang="<?= e(setting('language')) ?>" data-theme="<?= e(setting('theme')) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(t('Sign in')) ?> · <?= e(setting('institute_name')) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= APP_VERSION ?>">
<style>:root{--accent:<?= e($accent) ?>;--on-accent:<?= on_color($accent) ?>;--side:<?= e($side) ?>;--on-side:<?= on_color($side) ?>}</style>
</head>
<body class="login">
  <section class="login-brand">
    <?php if (setting('logo')): ?><img src="<?= e(setting('logo')) ?>" alt="" class="login-logo"><?php endif; ?>
    <h1><?= e(setting('institute_name')) ?></h1>
    <?php if (setting('tagline')): ?><p><?= e(setting('tagline')) ?></p><?php endif; ?>
  </section>
  <section class="login-form">
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <h2><?= e(t('Sign in')) ?></h2>
      <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
      <label><?= e(t('Username')) ?><input name="username" required autofocus></label>
      <label><?= e(t('Password')) ?><input name="password" type="password" required></label>
      <button class="btn primary block"><?= e(t('Sign in')) ?></button>
    </form>
  </section>
</body>
</html>
