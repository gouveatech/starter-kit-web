<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$name = $context->get('applicationName');
$name = is_string($name) ? $name : '';
$context->section('title', $context->text($name));
?>
<h1><?= $context->text($name) ?></h1>
<p>A aplicação está no ar.</p>
<p><a class="button" href="/login">Entrar</a></p>
