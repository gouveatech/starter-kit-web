<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$token = $context->get('token');
$error = $context->get('error');
$context->section('title', 'Verificação em duas etapas');
?>
<h1>Verificação em duas etapas</h1>
<p>Informe o código de 6 dígitos do seu aplicativo autenticador. Sem acesso ao aparelho, use um código de recuperação.</p>
<?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
<?php endif; ?>
<form method="post" action="/login/verify">
    <input type="hidden" name="_token" value="<?= $context->text(is_string($token) ? $token : '') ?>">
    <label for="code">Código</label>
    <input id="code" name="code" type="text" autocomplete="one-time-code" maxlength="32" required autofocus>
    <button type="submit">Confirmar</button>
</form>
<p><a href="/login">Voltar ao início</a></p>
