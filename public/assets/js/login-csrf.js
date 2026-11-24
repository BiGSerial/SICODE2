// Login sem "Página expirada" (419).
//
// O formulário de login carrega o token CSRF da sessão do momento em que a página abriu. Se ela fica aberta além da sessão, se veio do
// cache/"voltar" do navegador ou se a sessão foi trocada em outra aba, o envio chegava com token vencido. Aqui:
//  - ao enviar, busca um token novo (GET /csrf-token, na mesma sessão do envio) e só então envia;
//  - página restaurada do cache do navegador (bfcache) é recarregada.
(function () {
    'use strict';

    var form = document.querySelector('form[data-login-form]');

    if (!form) {
        return;
    }

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            window.location.reload();
        }
    });

    var refreshed = false;

    form.addEventListener('submit', function (event) {
        if (refreshed || !window.fetch || !form.dataset.csrfUrl) {
            return;
        }

        event.preventDefault();

        var submitNow = function () {
            refreshed = true;
            form.submit();
        };

        fetch(form.dataset.csrfUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (data) {
                var input = form.querySelector('input[name="_token"]');

                if (data && data.token && input) {
                    input.value = data.token;
                }
            })
            .catch(function () { /* sem rede: envia com o token que já tem */ })
            .then(submitNow);
    });
})();
