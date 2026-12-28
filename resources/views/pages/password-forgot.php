<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$token = $context->get('token');
$error = $context->get('error');
$context->section('title', 'Esqueci minha senha');
?>
<h1>Esqueci minha senha</h1>
<?php if ($context->get('available') !== true) : ?>
<p>A recuperação por e-mail não está configurada nesta instalação. Fale com o administrador.</p>
<?php elseif ($context->get('sent') === true) : ?>
<p role="status">Se houver uma conta com esse e-mail, enviaremos um link para redefinir a senha.</p>
<?php else : ?>
    <?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
    <?php endif; ?>
<form method="post" action="/password/forgot">
    <input type="hidden" name="_token" value="<?= $context->text(is_string($token) ? $token : '') ?>">
    <label for="email">E-mail</label>
    <input id="email" name="email" type="email" autocomplete="username" maxlength="190" required>
    <button type="submit">Enviar o link</button>
</form>
<?php endif; ?>
<p><a href="/login">Voltar ao início</a></p>
