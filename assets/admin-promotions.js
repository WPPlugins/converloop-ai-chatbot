(function () {
    'use strict';

    document.querySelectorAll('[data-converloop-dismiss]').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            if (!window.fetch || !window.FormData) return;
            event.preventDefault();

            var card = form.closest('.converloop-promotion');
            var button = form.querySelector('button');
            var error = card.querySelector('.converloop-promo-error');
            button.disabled = true;
            error.hidden = true;

            try {
                var response = await fetch(form.dataset.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: new FormData(form)
                });
                var result = await response.json();
                if (!response.ok || !result.success) throw new Error('Dismissal failed');
                var focusTarget = document.getElementById('converloop-widget');
                card.remove();
                if (focusTarget) focusTarget.focus({ preventScroll: true });
            } catch (failure) {
                button.disabled = false;
                error.hidden = false;
            }
        });
    });
}());
