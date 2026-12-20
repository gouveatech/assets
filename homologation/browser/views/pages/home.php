<?php
/** @var \GouveaTech\Mvc\View\RenderContext $context */
$tenants = (array) $context->get('tenants', []);
?>
<!doctype html>
<html lang="en" <?= $context->get('htmlAttributes') ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $context->text($context->get('title')) ?></title>
<?= $context->get('collector') ?>
<?= $context->get('styles') ?>
<?= $context->get('importMap') ?>
<?= $context->get('moduleScript') ?>
</head>
<body>
<main class="gt-container">
  <h1><?= $context->text($context->get('title')) ?></h1>
  <p id="module-status">module pending</p>
  <p>Synthetic fixture page rendered by GouveaTech MVC through GouveaTech HTTP. A long hyphenated-token-that-must-wrap-without-causing-horizontal-scroll-on-narrow-screens follows normal text flow.</p>
  <p><button type="button" class="gt-button" id="base-button">Base action</button></p>
  <div class="fx-grid">
<?php foreach ($tenants as $id): ?>
    <section class="fx-box" data-gt-tenant="<?= $context->attribute($id) ?>" id="box-<?= $context->attribute($id) ?>">
      <h2><?= $context->text('Tenant ' . $id) ?></h2>
      <button type="button" class="gt-button" id="button-<?= $context->attribute($id) ?>">Action <?= $context->text($id) ?></button>
    </section>
<?php endforeach; ?>
  </div>
<?= $context->get('controlMarkup') ?>
</main>
</body>
</html>
