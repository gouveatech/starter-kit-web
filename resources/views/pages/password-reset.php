<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$token = $context->get('token');
$error = $context->get('error');
$context->section('title', 'Nova senha');
?>
<h1>Nova senha</h1>
<?php if ($context->get('usable') !== true) : ?>
<p class="error" role="alert">O link é inválido, expirou ou já foi usado.</p>
<p><a href="/password/forgot">Pedir um novo link</a></p>
<?php else : ?>
    <?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
    <?php endif; ?>
<form method="post" action="/password/reset">
    <input type="hidden" name="_token" value="<?= $context->text(is_string($token) ? $token : '') ?>">
    <label for="new_password">Nova senha</label>
    <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" required>
    <label for="new_password_confirmation">Repita a nova senha</label>
    <input id="new_password_confirmation" name="new_password_confirmation" type="password" autocomplete="new-password" required>
    <button type="submit">Definir a senha</button>
</form>
<?php endif; ?>
