<?php

declare(strict_types=1);

/** @var \GouveaTech\Mvc\View\RenderContext $context */
$codes = $context->get('codes');
$context->section('title', 'Códigos de recuperação');
?>
<h1>Guarde os códigos de recuperação</h1>
<p>Eles aparecem somente agora. Cada um entra uma vez no lugar do autenticador. Guarde-os fora deste aparelho,
    por exemplo em um gerenciador de senhas.</p>
<label for="recovery-codes">Códigos</label>
<textarea id="recovery-codes" class="codes" rows="10" readonly><?= $context->text(is_string($codes) ? $codes : '') ?></textarea>
<p class="actions">
    <button type="button" data-copy="recovery-codes">Copiar</button>
    <button type="button" data-download="recovery-codes">Salvar em arquivo</button>
</p>
<p><a class="button" href="/admin">Já guardei os códigos</a></p>
<script src="/js/recovery-codes.js" defer></script>
