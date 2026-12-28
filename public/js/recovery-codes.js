// Copy and save the recovery codes. The page works without it: the codes are selectable text.
(function () {
    'use strict';
    function content(button, attribute) {
        return document.getElementById(button.getAttribute(attribute)).value;
    }
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var field = document.getElementById(button.getAttribute('data-copy'));
            field.select();
            if (navigator.clipboard) {
                navigator.clipboard.writeText(field.value).then(function () { button.textContent = 'Copiado'; });
            }
        });
    });
    document.querySelectorAll('[data-download]').forEach(function (button) {
        button.addEventListener('click', function () {
            var link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([content(button, 'data-download') + '\n'], { type: 'text/plain' }));
            link.download = 'codigos-de-recuperacao.txt';
            link.click();
            URL.revokeObjectURL(link.href);
        });
    });
}());
