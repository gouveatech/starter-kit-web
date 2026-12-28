<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$token = $context->get('token');
$token = $context->text(is_string($token) ? $token : '');
$error = $context->get('error');
$enabled = $context->get('enabled') === true;
$required = $context->get('required') === true;
$needsSetupCode = $context->get('needsSetupCode') === true;
$hasSetupCode = $context->get('hasSetupCode') === true;
$remaining = $context->get('remaining');
$remaining = is_int($remaining) ? $remaining : 0;
$context->section('title', 'Segurança da conta');

// The fields that confirm a sensitive change; ids are unique per form.
$confirmation = static function (string $form, bool $askSetupCode = false) use ($token, $enabled): void {
    echo '<input type="hidden" name="_token" value="' . $token . '">';
    echo '<label for="' . $form . '-password">Sua senha</label>';
    echo '<input id="' . $form . '-password" name="password" type="password" autocomplete="current-password" required>';
    if ($enabled) {
        echo '<label for="' . $form . '-code">Código do autenticador ou de recuperação</label>';
        echo '<input id="' . $form . '-code" name="code" type="text" autocomplete="one-time-code" maxlength="32" required>';
    } elseif ($askSetupCode) {
        echo '<label for="' . $form . '-setup-code">Código de ativação inicial</label>';
        echo '<input id="' . $form . '-setup-code" name="setup_code" type="text" autocomplete="one-time-code" maxlength="32" required>';
    }
};
?>
<nav><a href="/admin">Painel</a> <a href="/account">Minha conta</a></nav>
<h1>Segurança da conta</h1>
<?php if (is_string($error)) : ?>
<p class="error" role="alert"><?= $context->text($error) ?></p>
<?php endif; ?>
<?php if ($required && !$enabled) : ?>
<p class="notice" role="status">O seu papel exige a verificação em duas etapas. Ative-a para acessar o restante do sistema.</p>
<?php endif; ?>

<h2>Verificação em duas etapas</h2>
<p>Estado: <strong><?= $enabled ? 'ativada' : 'desativada' ?></strong><?= $enabled ? " · códigos de recuperação disponíveis: {$remaining}" : '' ?></p>
<?php if ($needsSetupCode && !$hasSetupCode) : ?>
<p class="notice" role="status">Peça ao administrador um código de ativação inicial (<code>scripts/reset-two-factor.php</code>) para vincular o autenticador.</p>
<?php else : ?>
<form method="post" action="/account/security/2fa/start">
    <?php $confirmation('start', $needsSetupCode); ?>
    <button type="submit"><?= $enabled ? 'Trocar o autenticador' : 'Ativar' ?></button>
</form>
<?php endif; ?>

<?php if ($enabled) : ?>
<h2>Códigos de recuperação</h2>
<p>Gerar novos códigos invalida os anteriores imediatamente.</p>
<form method="post" action="/account/security/recovery-codes">
    <?php $confirmation('codes'); ?>
    <button type="submit">Gerar novos códigos</button>
</form>
<?php endif; ?>

<?php if ($enabled && !$required) : ?>
<h2>Desativar</h2>
<form method="post" action="/account/security/2fa/disable">
    <?php $confirmation('disable'); ?>
    <button type="submit">Desativar a verificação em duas etapas</button>
</form>
<?php endif; ?>

<h2>Sessões</h2>
<p>Encerra o acesso desta conta em todos os outros navegadores e aparelhos.</p>
<form method="post" action="/account/security/sessions">
    <?php $confirmation('sessions'); ?>
    <button type="submit">Encerrar as outras sessões</button>
</form>

<form method="post" action="/logout">
    <input type="hidden" name="_token" value="<?= $token ?>">
    <button type="submit">Sair</button>
</form>
