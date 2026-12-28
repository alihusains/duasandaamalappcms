(function () {
    'use strict';

    // Hijri Day-Month label (for example 10-1 => 10 Muharram). Optional lang: en|gu|ar|ur.
    window.islamicDateLabel = function (value, lang) {
        if (!value) return '';
        var months = {
            en: ['Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Thani', 'Jumada al-Awwal', 'Jumada al-Thani', 'Rajab', "Sha'ban", 'Ramadan', 'Shawwal', "Dhu al-Qi'dah", 'Dhu al-Hijjah'],
            gu: ['મોહર્રમ', 'સફર', 'રબ્બીઉલ અવ્વલ', 'રબીઉલ આખિર', 'જમાદીઉલ અવ્વલ', 'જમાદીઉલ આખિર', 'રજબ', 'શાબાન', 'રમઝાન', 'શવ્વાલ', 'ઝિલકાદ', 'ઝીલહજ'],
            ar: ['مُحَرَّم', 'صَفَر', 'رَبِيع الأوَّل', 'رَبِيع الآخِر', 'جُمَادَى الأوَّل', 'جُمَادَى الآخِر', 'رَجَب', 'شَعْبَان', 'رَمَضَان', 'شَوَّال', 'ذُو القِعْدَة', 'ذُو الحِجَّة'],
            ur: ['محرم', 'صفر', 'ربیع الاول', 'ربیع الآخر', 'جمادی الاول', 'جمادی الآخر', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدہ', 'ذو الحجہ']
        };
        var list = months[lang] || months.en;
        var parts = String(value).trim().split(/\s*[-\/]\s*/);
        if (parts.length < 2) return '';
        var day = parseInt(parts[0], 10);
        var month = parseInt(parts[1], 10);
        if (isNaN(day) || isNaN(month) || day < 1 || day > 30 || month < 1 || month > 12) return '';
        if (lang === 'gu') {
            var guDigits = ['૦', '૧', '૨', '૩', '૪', '૫', '૬', '૭', '૮', '૯'];
            var dayText = String(day).replace(/[0-9]/g, function (d) { return guDigits[parseInt(d, 10)]; }) + 'મી';
            return dayText + ' ' + list[month - 1];
        }
        return day + ' ' + list[month - 1];
    };

    // Mobile sidebar
    var toggle = document.getElementById('sidebarToggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            var sidebar = document.getElementById('sidebar');
            if (sidebar) sidebar.classList.toggle('open');
        });
    }

    // Confirm before submitting forms that carry data-confirm
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (form && form.getAttribute && form.getAttribute('data-confirm')) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }
    }, true);

    // Tree expand/collapse
    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('.toggle-tree') : null;
        if (!btn) return;
        var target = document.querySelector(btn.getAttribute('data-target'));
        if (!target) return;
        target.classList.toggle('d-none');
        btn.textContent = target.classList.contains('d-none') ? '▸' : '▾';
    });

    /**
     * Open a modal with a form prefilled for create or edit.
     * options: { modal, form, titleId, title, action, method, data, defaults, submitText }
     */
    window.openEditor = function (options) {
        var modalEl = document.getElementById(options.modal);
        var form = document.getElementById(options.form);
        if (!modalEl || !form) return;

        form.action = options.action || form.action;

        var methodInput = form.querySelector('input[name="_method"]');
        if (!methodInput) {
            methodInput = document.createElement('input');
            methodInput.type = 'hidden';
            methodInput.name = '_method';
            form.appendChild(methodInput);
        }
        methodInput.value = options.method || 'POST';

        form.reset();

        function setValue(name, value) {
            var fields = form.querySelectorAll('[name="' + (window.CSS && CSS.escape ? CSS.escape(name) : name) + '"]');
            fields.forEach(function (field) {
                if (field.type === 'checkbox') {
                    field.checked = (value === 1 || value === true || value === '1');
                } else if (field.type === 'radio') {
                    field.checked = String(field.value) === String(value);
                } else {
                    field.value = (value === null || value === undefined) ? '' : value;
                }
            });
        }

        var data = options.data || {};
        Object.keys(data).forEach(function (name) { setValue(name, data[name]); });

        var defaults = options.defaults || {};
        Object.keys(defaults).forEach(function (name) {
            var fields = form.querySelectorAll('[name="' + (window.CSS && CSS.escape ? CSS.escape(name) : name) + '"]');
            fields.forEach(function (field) {
                var isEmpty = (field.type !== 'checkbox' && field.type !== 'radio' && (field.value === '' || field.value === null));
                var same = data[name] !== undefined && String(data[name]) === String(defaults[name]);
                if (isEmpty && !same) {
                    if (field.type === 'checkbox') field.checked = (defaults[name] === 1 || defaults[name] === true || defaults[name] === '1');
                    else field.value = defaults[name];
                }
            });
        });

        if (options.title) {
            var titleEl = document.getElementById(options.titleId || '');
            if (titleEl) titleEl.textContent = options.title;
        }
        if (options.submitText) {
            var submitBtn = form.querySelector('[type="submit"]');
            if (submitBtn) submitBtn.textContent = options.submitText;
        }

        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    /**
     * Enable drag-and-drop ordering for all .sortable lists that have data-reorder-url.
     */
    if (window.Sortable) {
        document.querySelectorAll('.sortable').forEach(function (list) {
            var url = list.getAttribute('data-reorder-url');
            if (!url) return;
            Sortable.create(list, {
                handle: '.drag-handle',
                animation: 150,
                draggable: '[data-id]',
                onEnd: function () {
                    var ids = Array.prototype.slice.call(list.children)
                        .map(function (el) { return el.getAttribute('data-id'); })
                        .filter(function (id) { return id !== null; })
                        .map(Number);
                    var tokenMeta = document.querySelector('meta[name="csrf-token"]');
                    var token = tokenMeta ? tokenMeta.getAttribute('content') : '';
                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token
                        },
                        body: JSON.stringify({ ids: ids })
                    }).then(function (res) {
                        if (!res.ok) throw new Error('bad status');
                        return res.json();
                    }).then(function (res) {
                        if (!res.status) window.alert('Reorder failed. Please reload the page.');
                    }).catch(function () {
                        window.alert('Reorder failed. Please reload the page.');
                    });
                }
            });
        });
    }
    // Associate form labels with their controls for assistive tech.
    document.querySelectorAll('label.form-label').forEach(function (label) {
        var field = label.nextElementSibling;
        while (field && field.tagName && !/^(INPUT|SELECT|TEXTAREA)$/.test(field.tagName)) {
            field = field.nextElementSibling;
        }
        if (field && !field.getAttribute('aria-label') && !field.id) {
            field.setAttribute('aria-label', label.textContent.trim().replace(/\*$/, '').trim());
        }
    });
})();
