<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $context->sectionContent('title', 'Aplicação') ?></title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<main>
<?= $context->content() ?>
</main>
</body>
</html>
