<?php use function Banner\h; ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?></title>
<link rel="icon" href="data:,">
<style>
  body{margin:0;font-family:Roboto,"Helvetica Neue",Arial,sans-serif;color:#333;background:#fff}
  .demo-top{border-bottom:1px solid #e3e6ea;background:#fff}
  .demo-top div{max-width:1240px;margin:0 auto;padding:14px 20px;display:flex;align-items:center;gap:28px}
  .demo-top b{font-size:19px;letter-spacing:.2px;color:#222}
  .demo-top nav{display:flex;gap:22px;font-size:14px;color:#555}
  .demo-top nav span:last-child{margin-left:auto}
  .demo-crumb{max-width:1240px;margin:0 auto;padding:12px 20px 0;font-size:13px;color:#888}
  .demo-foot{margin-top:48px;border-top:1px solid #e3e6ea;padding:22px;text-align:center;color:#999;font-size:13px}
  @media (max-width:720px){.demo-top nav{display:none}}
</style>
</head>
<body>
<header class="demo-top"><div><b>Your Sign Shop</b><nav><span>Banners</span><span>Signs</span><span>Decals</span><span>Contact</span></nav></div></header>
<p class="demo-crumb">Home &rsaquo; Banners &rsaquo; <?= h($pageTitle) ?></p>
<?php if (!empty(\Banner\App::config()['demo_note'])): ?><p style="max-width:1200px;margin:10px auto 0;padding:9px 14px;background:#fff8e1;border:1px solid #f3d27a;border-radius:6px;font-size:14px;color:#6b4e00"><?= h((string) \Banner\App::config()['demo_note']) ?> <a href="admin/" style="color:#2a6fb0">Open the admin</a></p><?php endif; ?>
<main>
