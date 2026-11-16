(function () {
    'use strict';

    document.documentElement.classList.remove('no-js');
    document.documentElement.classList.add('js');

    var currencyFormatter = new Intl.NumberFormat('es-CU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    function formatCup(value) {
        return currencyFormatter.format(Number(value) || 0) + ' CUP';
    }

    /* Navegación móvil ------------------------------------------------------ */
    var navToggle = document.querySelector('[data-nav-toggle]');
    var nav = document.querySelector('[data-nav]');

    function closeNav() {
        if (!nav || !navToggle) return;
        nav.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
    }

    if (navToggle && nav) {
        navToggle.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!nav.classList.contains('is-open')) return;
            if (!nav.contains(event.target) && !navToggle.contains(event.target)) {
                closeNav();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeNav();
                navToggle.focus();
            }
        });

        nav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeNav);
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth >= 980) closeNav();
        });
    }

    /* Alertas -------------------------------------------------------------- */
    document.querySelectorAll('[data-dismiss-alert]').forEach(function (button) {
        button.addEventListener('click', function () {
            var alert = button.closest('[data-flash]');
            if (alert) alert.remove();
        });
    });

    /* Contraseñas visibles -------------------------------------------------- */
    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-password-toggle'));
            if (!input) return;
            var visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            button.textContent = visible ? 'Ver' : 'Ocultar';
            button.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
        });
    });

    /* Confirmaciones y protección contra doble envío ----------------------- */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm') || '¿Confirma esta acción?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('form[data-disable-on-submit]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            form.classList.add('is-submitting');
            form.setAttribute('aria-busy', 'true');
        });
    });

    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form.is-submitting').forEach(function (form) {
            form.classList.remove('is-submitting');
            form.removeAttribute('aria-busy');
        });
    });

    /* Tarifa de contratos --------------------------------------------------- */
    var contractType = document.querySelector('[data-contract-type]');
    var tariffValue = document.querySelector('[data-tariff-value]');

    function updateTariff() {
        if (!contractType || !tariffValue) return;
        var option = contractType.options[contractType.selectedIndex];
        tariffValue.textContent = formatCup(option ? option.getAttribute('data-tarifa') : 0);
    }

    if (contractType) {
        contractType.addEventListener('change', updateTariff);
        updateTariff();
    }

    /* Presupuesto del catálogo funerario ------------------------------------ */
    document.querySelectorAll('[data-service-form]').forEach(function (form) {
        var total = form.querySelector('[data-service-total]');
        var checkboxes = form.querySelectorAll('input[name="servicios[]"][data-service-price]');

        function updateTotal() {
            var sum = 0;
            checkboxes.forEach(function (input) {
                if (input.checked) {
                    sum += Number(input.getAttribute('data-service-price')) || 0;
                }
            });
            if (total) total.textContent = formatCup(sum);
        }

        checkboxes.forEach(function (input) {
            input.addEventListener('change', updateTotal);
        });
        updateTotal();

        form.addEventListener('submit', function (event) {
            var selected = form.querySelectorAll('input[name="servicios[]"]:checked');
            if (!selected.length) {
                event.preventDefault();
                form.classList.remove('is-submitting');
                form.removeAttribute('aria-busy');
                window.alert('Seleccione al menos un servicio del catálogo.');
                var first = form.querySelector('input[name="servicios[]"]');
                if (first) {
                    first.focus();
                    first.closest('.catalog-option').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });
    });

    /* Formulario de pagos --------------------------------------------------- */
    document.querySelectorAll('[data-payment-form]').forEach(function (form) {
        var target = form.querySelector('[data-payment-target]');
        var amount = form.querySelector('[data-payment-amount]');
        var method = form.querySelector('[data-payment-method]');
        var operation = form.querySelector('[data-payment-operation]');
        var operationHint = form.querySelector('[data-payment-operation-hint]');
        var requiredMark = form.querySelector('[data-digital-required-mark]');
        var qrDisplay = form.querySelector('[data-payment-qr]');

        function fillAmount() {
            if (!target || !amount) return;
            var option = target.options[target.selectedIndex];
            if (!option) return;
            var value = option.getAttribute('data-amount');
            if (value !== null) amount.value = Number(value).toFixed(2);
        }

        function updateMethod() {
            if (!method || !operation) return;
            var isCash = method.value === 'EFECTIVO';
            if (qrDisplay) qrDisplay.hidden = method.value !== 'TRANSFERMOVIL';
            operation.required = !isCash;
            operation.placeholder = isCash ? 'Opcional: número de recibo' : 'Ej.: TM-2026-000123';
            if (requiredMark) requiredMark.hidden = isCash;
            if (operationHint) {
                operationHint.textContent = isCash
                    ? 'Si lo deja vacío, el sistema generará un recibo interno.'
                    : 'Obligatorio para Transfermóvil y EnZona.';
            }
        }

        if (target) {
            target.addEventListener('change', fillAmount);
            if (!amount.value) fillAmount();
        }
        if (method) {
            method.addEventListener('change', updateMethod);
            updateMethod();
        }
    });

    /* Confirmación de pagos por transferencia ------------------------------- */
    document.querySelectorAll('[data-transfer-form]').forEach(function (form) {
        var target = form.querySelector('[data-transfer-target]');
        var type = form.querySelector('[data-transfer-type]');
        var reference = form.querySelector('[data-transfer-ref]');
        var amount = form.querySelector('[data-transfer-amount]');
        var monthField = form.querySelector('[data-transfer-month-field]');
        var monthSelect = form.querySelector('[data-transfer-month]');

        function syncTarget(fillAmount) {
            if (!target) return;

            var option = target.options[target.selectedIndex];
            var hasTarget = option && option.value !== '';

            if (type) type.value = hasTarget ? (option.getAttribute('data-tipo') || '') : '';
            if (reference) reference.value = hasTarget ? (option.getAttribute('data-referencia') || '') : '';

            if (fillAmount && amount && hasTarget) {
                var value = option.getAttribute('data-amount');
                if (value !== null) amount.value = Number(value).toFixed(2);
            }

            var monthRequired = hasTarget && option.getAttribute('data-month-required') === '1';
            if (monthField) monthField.hidden = !monthRequired;
            if (monthSelect) {
                monthSelect.required = monthRequired;
                monthSelect.disabled = !monthRequired;
                if (!monthRequired) monthSelect.value = '';
            }
        }

        if (target) {
            target.addEventListener('change', function () {
                syncTarget(true);
            });
            syncTarget(false);
        }
    });

    /* Cierre de caja: impresión --------------------------------------------- */
    document.querySelectorAll('[data-print-report]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    /* PWA ------------------------------------------------------------------- */
    var installButton = document.querySelector('[data-install-app]');
    var deferredPrompt = null;

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    }

    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredPrompt = event;
        if (installButton && !isStandalone()) installButton.hidden = false;
    });

    if (installButton) {
        installButton.addEventListener('click', function () {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            deferredPrompt.userChoice.finally(function () {
                deferredPrompt = null;
                installButton.hidden = true;
            });
        });
    }

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        if (installButton) installButton.hidden = true;
    });

    if ('serviceWorker' in navigator) {
        var baseUrl = document.body.getAttribute('data-base-url') || './';
        var baseAbsolute = new URL(baseUrl, window.location.href).href;
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(new URL('sw.js', baseAbsolute).href, { scope: baseAbsolute }).catch(function (error) {
                if (window.console && console.warn) console.warn('Service worker no registrado:', error);
            });
        });
    }
})();
