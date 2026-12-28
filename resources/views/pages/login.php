<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$token = $context->get('token');
$error = $context->get('error');
$context->section('title', 'Entrar');
?>
<h1>Entrar</h1>
<?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
<?php endif; ?>
<form method="post" action="/login">
    <input type="hidden" name="_token" value="<?= $context->text(is_string($token) ? $token : '') ?>">
    <label for="email">E-mail</label>
    <input id="email" name="email" type="email" autocomplete="username" maxlength="190" required>
    <label for="password">Senha</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit">Entrar</button>
</form>
<p><a href="/password/forgot">Esqueci minha senha</a></p>
