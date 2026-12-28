<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$text = static function (string $key) use ($context): string {
    $value = $context->get($key);

    return $context->text(is_string($value) ? $value : '');
};
$context->section('title', 'Relatórios');
?>
<nav><a href="/admin">Painel</a> <a href="/account">Minha conta</a></nav>
<h1>Relatórios</h1>
<p>Organização: <?= $text('tenant') ?></p>
<p>Projetos: <?= $text('total') ?> (ativos: <?= $text('active') ?>)</p>
