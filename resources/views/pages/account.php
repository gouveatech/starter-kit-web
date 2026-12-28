<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$text = static function (string $key) use ($context): string {
    $value = $context->get($key);

    return $context->text(is_string($value) ? $value : '');
};
$error = $context->get('error');
$context->section('title', 'Minha conta');
?>
<nav><a href="/admin">Painel</a> <a href="/reports">Relatórios</a> <a href="/account/security">Segurança da conta</a></nav>
<h1>Minha conta</h1>
<dl>
    <dt>Nome</dt><dd><?= $text('name') ?></dd>
    <dt>E-mail</dt><dd><?= $text('email') ?></dd>
    <dt>Organização</dt><dd><?= $text('tenant') ?></dd>
    <dt>Papel</dt><dd><?= $text('role') ?></dd>
</dl>
<h2>Trocar a senha</h2>
<p>A troca encerra todas as sessões desta conta.</p>
<?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
<?php endif; ?>
<form method="post" action="/account/password">
    <input type="hidden" name="_token" value="<?= $text('token') ?>">
    <label for="current_password">Senha atual</label>
    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
    <label for="new_password">Nova senha</label>
    <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" required>
    <label for="new_password_confirmation">Repita a nova senha</label>
    <input id="new_password_confirmation" name="new_password_confirmation" type="password" autocomplete="new-password" required>
<?php if ($context->get('twoFactor') === true) : ?>
    <label for="code">Código do autenticador ou de recuperação</label>
    <input id="code" name="code" type="text" autocomplete="one-time-code" maxlength="32" required>
<?php endif; ?>
    <button type="submit">Trocar a senha</button>
</form>
<h2>Sair</h2>
<form method="post" action="/logout">
    <input type="hidden" name="_token" value="<?= $text('token') ?>">
    <button type="submit">Sair</button>
</form>
