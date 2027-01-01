(function () {
    'use strict';

    // Confirmation dialog for destructive actions (CSP-safe, no inline onclick)
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        var confirmMessage = form.getAttribute('data-confirm');
        if (confirmMessage && !window.confirm(confirmMessage)) {
            event.preventDefault();
        }
    });

    // Auto-submit quick status dropdowns when changed
    document.addEventListener('change', function (event) {
        var el = event.target;
        if (el instanceof HTMLSelectElement && el.getAttribute('data-auto-submit') === 'true') {
            var form = el.closest('form');
            if (form) {
                form.submit();
            }
        }
    });

    // Dynamic Order Item rows + live preview subtotal (server always recalculates authoritatively)
    var itemsContainer = document.getElementById('order-items-list');
    var addItemBtn = document.getElementById('add-order-item-btn');
    var itemTemplate = document.getElementById('order-item-template');

    function formatRupiahPreview(amount) {
        var rounded = Math.max(0, Math.round(amount));
        return 'Rp ' + rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function recalcOrderPreview() {
        if (!itemsContainer) {
            return;
        }
        var rows = itemsContainer.querySelectorAll('.order-item-row');
        var grandTotal = 0;

        rows.forEach(function (row) {
            var qtyInput = row.querySelector('input[name="quantity[]"]');
            var priceInput = row.querySelector('input[name="unit_price[]"]');
            var selectEl = row.querySelector('select[name="product_id[]"]');
            var lineOut = row.querySelector('[data-line-preview]');

            var qty = parseFloat((qtyInput ? qtyInput.value : '0').replace(',', '.'));
            if (isNaN(qty) || qty < 0) {
                qty = 0;
            }

            var priceRaw = priceInput ? priceInput.value.replace(/[^\d]/g, '') : '';
            var price = priceRaw !== '' ? parseInt(priceRaw, 10) : 0;
            if (priceRaw === '' && selectEl && selectEl.selectedOptions.length > 0) {
                var optPrice = selectEl.selectedOptions[0].getAttribute('data-price');
                if (optPrice) {
                    price = parseInt(optPrice, 10) || 0;
                }
            }

            var subtotal = Math.round(qty * price);
            grandTotal += subtotal;
            if (lineOut) {
                lineOut.textContent = formatRupiahPreview(subtotal);
            }
        });

        var totalEl = document.getElementById('order-preview-total');
        if (totalEl) {
            totalEl.textContent = formatRupiahPreview(grandTotal);
        }
    }

    if (itemsContainer && addItemBtn && itemTemplate) {
        addItemBtn.addEventListener('click', function () {
            var clone = itemTemplate.content.cloneNode(true);
            itemsContainer.appendChild(clone);
            recalcOrderPreview();
        });

        itemsContainer.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }
            var removeBtn = target.closest('[data-remove-item]');
            if (removeBtn) {
                var rows = itemsContainer.querySelectorAll('.order-item-row');
                if (rows.length > 1) {
                    var row = removeBtn.closest('.order-item-row');
                    if (row) {
                        row.remove();
                        recalcOrderPreview();
                    }
                }
            }
        });

        itemsContainer.addEventListener('change', function (event) {
            var target = event.target;
            if (target instanceof HTMLSelectElement && target.name === 'product_id[]') {
                var row = target.closest('.order-item-row');
                var priceInput = row ? row.querySelector('input[name="unit_price[]"]') : null;
                var opt = target.selectedOptions[0];
                if (priceInput && opt && opt.getAttribute('data-price')) {
                    priceInput.value = opt.getAttribute('data-price') || '';
                }
            }
            recalcOrderPreview();
        });

        itemsContainer.addEventListener('input', recalcOrderPreview);
        recalcOrderPreview();
    }

    // Generic repeatable rows (used by Recipes, Purchases, and Production Consumption)
    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }
        var addBtn = target.closest('[data-add-row]');
        if (addBtn) {
            var containerId = addBtn.getAttribute('data-add-row');
            var tplId = addBtn.getAttribute('data-template');
            var container = containerId ? document.getElementById(containerId) : null;
            var tpl = tplId ? document.getElementById(tplId) : null;
            if (container && tpl instanceof HTMLTemplateElement) {
                container.appendChild(tpl.content.cloneNode(true));
            }
            return;
        }
        var remBtn = target.closest('[data-remove-row]');
        if (remBtn) {
            var row = remBtn.closest('[data-repeatable-row]');
            var parent = row ? row.parentElement : null;
            if (row && parent && parent.querySelectorAll('[data-repeatable-row]').length > 1) {
                row.remove();
            }
            return;
        }

        // Copy AI draft text to clipboard
        var copyBtn = target.closest('[data-copy-target]');
        if (copyBtn) {
            var targetId = copyBtn.getAttribute('data-copy-target');
            var el = targetId ? document.getElementById(targetId) : null;
            if (el && navigator.clipboard) {
                navigator.clipboard.writeText(el.textContent || '').then(function () {
                    var orig = copyBtn.textContent;
                    copyBtn.textContent = 'Tersalin!';
                    setTimeout(function () { copyBtn.textContent = orig; }, 1600);
                });
            }
            return;
        }

        // Trigger browser print / Save as PDF dialog
        if (target.closest('[data-print-page]')) {
            window.print();
            return;
        }

        // Clear local form draft
        var clearBtn = target.closest('[data-clear-draft]');
        if (clearBtn) {
            var draftKey = clearBtn.getAttribute('data-clear-draft');
            if (draftKey) {
                try {
                    window.localStorage.removeItem('mywork_draft_' + draftKey);
                } catch (e) {}
                var form = clearBtn.closest('form');
                var status = form ? form.querySelector('[data-draft-status]') : null;
                if (status) {
                    status.textContent = 'Draft lokal dihapus.';
                }
            }
        }
    });

    // Local non-sensitive form draft auto-save (Lesson Plans, Journals, AI notes only — NEVER passwords/payments)
    document.querySelectorAll('form[data-local-draft]').forEach(function (form) {
        var key = 'mywork_draft_' + form.getAttribute('data-local-draft');
        var statusEl = form.querySelector('[data-draft-status]');
        var fields = form.querySelectorAll('input[type="text"], input[type="date"], textarea, select');

        try {
            var saved = window.localStorage.getItem(key);
            if (saved) {
                var parsed = JSON.parse(saved);
                var restored = false;
                fields.forEach(function (f) {
                    if (f.name && f.name !== '_csrf' && !f.value && typeof parsed[f.name] === 'string' && parsed[f.name] !== '') {
                        f.value = parsed[f.name];
                        restored = true;
                    }
                });
                if (restored && statusEl) {
                    statusEl.textContent = 'Draft lokal dipulihkan.';
                }
            }
        } catch (e) {}

        form.addEventListener('input', function () {
            var data = {};
            fields.forEach(function (f) {
                if (f.name && f.name !== '_csrf') {
                    data[f.name] = f.value;
                }
            });
            try {
                window.localStorage.setItem(key, JSON.stringify(data));
                if (statusEl) {
                    statusEl.textContent = 'Draft lokal tersimpan otomatis.';
                }
            } catch (e) {}
        });

        form.addEventListener('submit', function () {
            try {
                window.localStorage.removeItem(key);
            } catch (e) {}
        });
    });

    // Register static-only PWA Service Worker
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }
})();
