/* Glopixcel CRM Core Application JS */
(function (window, $) {
    'use strict';

    window.Glopixcel = {
        getCsrf: function () {
            return {
                name: document.querySelector('meta[name="csrf-token-name"]')?.getAttribute('content') || 'csrf_test_name',
                hash: document.querySelector('meta[name="csrf-token-hash"]')?.getAttribute('content') || ''
            };
        },

        updateCsrf: function (csrf) {
            if (!csrf || !csrf.hash) return;
            const metaHash = document.querySelector('meta[name="csrf-token-hash"]');
            if (metaHash) metaHash.setAttribute('content', csrf.hash);
            if (csrf.name) {
                document.querySelectorAll('input[name="' + csrf.name + '"]').forEach(function (inp) {
                    inp.value = csrf.hash;
                });
            }
        },

        apiFetch: async function (url, options = {}) {
            const csrf = this.getCsrf();
            const headers = Object.assign({
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf.hash
            }, options.headers || {});

            let fetchOptions = Object.assign({}, options);
            if (fetchOptions.body && !(fetchOptions.body instanceof FormData)) {
                if (typeof fetchOptions.body === 'object' && typeof fetchOptions.body !== 'string') {
                    fetchOptions.body = JSON.stringify(fetchOptions.body);
                }
                if (!headers['Content-Type']) {
                    headers['Content-Type'] = 'application/json';
                }
            }

            const response = await fetch(url, Object.assign(fetchOptions, { headers }));
            let payload = null;
            try {
                payload = await response.json();
            } catch (e) {
                payload = { success: false, message: 'Unexpected server response.' };
            }

            if (payload && payload.csrf) {
                this.updateCsrf(payload.csrf);
            }

            return { status: response.status, ok: response.ok, data: payload };
        },

        callJson: async function (url, options = {}) {
            const res = await this.apiFetch(url, options);
            if (res.data && typeof res.data === 'object') {
                return res.data;
            }
            return { success: res.ok, message: res.ok ? 'Success' : 'Unexpected server response.' };
        },

        toast: function (message, type = 'success') {
            const container = document.getElementById('glxToastContainer');
            if (!container) return;

            const toast = document.createElement('div');
            toast.className = 'glx-toast toast-' + type;
            toast.innerHTML = '<span>' + this.escapeHtml(message) + '</span>' +
                '<button type="button" class="btn-close btn-sm" aria-label="Close"></button>';
            toast.querySelector('.btn-close').addEventListener('click', function () {
                toast.remove();
            });
            container.appendChild(toast);

            setTimeout(function () {
                toast.remove();
            }, 4200);
        },

        escapeHtml: function (str) {
            const div = document.createElement('div');
            div.textContent = str == null ? '' : String(str);
            return div.innerHTML;
        },

        quickContactHtml: function (phone, email) {
            const rawPhone = String(phone || '').trim();
            const rawEmail = String(email || '').trim();
            const digits = rawPhone.replace(/\D+/g, '');
            const waDigits = digits.length === 10 ? ('91' + digits) : digits;
            let out = '';
            if (rawPhone && digits) {
                out += '<a href="tel:' + this.escapeHtml(rawPhone) + '" class="btn btn-outline-secondary btn-xs" title="Call ' + this.escapeHtml(rawPhone) + '" onclick="event.stopPropagation();"><i data-lucide="phone"></i></a>';
                out += '<a href="https://wa.me/' + this.escapeHtml(waDigits) + '" target="_blank" rel="noopener" class="btn btn-outline-success btn-xs" title="WhatsApp ' + this.escapeHtml(rawPhone) + '" onclick="event.stopPropagation();"><i data-lucide="message-circle"></i></a>';
            }
            if (rawEmail) {
                out += '<a href="mailto:' + this.escapeHtml(rawEmail) + '" class="btn btn-outline-secondary btn-xs" title="Email ' + this.escapeHtml(rawEmail) + '" onclick="event.stopPropagation();"><i data-lucide="mail"></i></a>';
            }
            return out;
        },

        clearFormErrors: function (form) {
            if (!form) return;
            form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
            form.querySelectorAll('.invalid-feedback[data-glx-err]').forEach(el => {
                el.textContent = '';
            });
        },

        showFormErrors: function (form, errors) {
            if (!form || !errors) return;
            Object.entries(errors).forEach(([field, msg]) => {
                const input = form.querySelector('[name="' + field + '"]');
                if (input) {
                    input.classList.add('is-invalid');
                    let fb = input.parentElement.querySelector('.invalid-feedback[data-glx-err]');
                    if (!fb) {
                        fb = document.createElement('div');
                        fb.className = 'invalid-feedback';
                        fb.setAttribute('data-glx-err', '1');
                        input.parentElement.appendChild(fb);
                    }
                    fb.textContent = msg;
                }
            });
        },

        loadDistricts: async function (stateId, districtEl, selectedId = '') {
            if (!districtEl) return;
            const $dist = $(districtEl);
            $dist.empty().append(new Option('Loading districts...', '', false, false)).prop('disabled', true);

            if (!stateId) {
                $dist.empty().append(new Option('Select District', '', true, true)).prop('disabled', false).trigger('change');
                return;
            }

            const res = await this.apiFetch('/locations/districts/' + encodeURIComponent(stateId));
            $dist.empty().append(new Option('Select District', '', false, false));

            if (res.ok && res.data && Array.isArray(res.data.data)) {
                res.data.data.forEach(function (d) {
                    const isSel = String(d.id) === String(selectedId);
                    $dist.append(new Option(d.name, d.id, isSel, isSel));
                });
            }
            $dist.prop('disabled', false).trigger('change');
        },

        // Initialize Flatpickr globally for all date, datetime-local, time, and marked inputs
        initPickers: function (root) {
            if (!window.flatpickr) return;
            const scope = root && root.querySelectorAll ? root : document;
            const prevSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>';
            const nextSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>';

            const attachPicker = function (el, kind) {
                if (!el || el.dataset.glxPickerInit === '1' || el.dataset.noFlatpickr === '1') return;
                el.dataset.glxPickerInit = '1';

                const rawVal = (el.value || '').trim();
                if (kind === 'datetime' && rawVal.indexOf('T') !== -1) {
                    el.value = rawVal.replace('T', ' ');
                }
                if (el.tagName === 'INPUT' && el.type !== 'text') {
                    el.dataset.glxOrigType = el.type;
                    el.type = 'text';
                }

                if (kind === 'date') el.classList.add('glx-fp-date');
                else if (kind === 'datetime') el.classList.add('glx-fp-datetime');
                else if (kind === 'time') el.classList.add('glx-fp-time');

                const opts = {
                    allowInput: true,
                    disableMobile: true,
                    prevArrow: prevSvg,
                    nextArrow: nextSvg,
                    onOpen: function (_dates, _str, instance) {
                        const v = (el.value || '').trim();
                        if (!v) {
                            if (instance.selectedDates.length) instance.clear(false);
                        } else {
                            instance.setDate(v.replace('T', ' '), false);
                        }
                    }
                };

                if (kind === 'time') {
                    Object.assign(opts, { enableTime: true, noCalendar: true, dateFormat: 'H:i', time_24hr: false });
                    if (!el.placeholder) el.placeholder = 'HH:MM';
                } else if (kind === 'datetime') {
                    Object.assign(opts, { enableTime: true, dateFormat: 'Y-m-d H:i', time_24hr: false });
                    if (!el.placeholder) el.placeholder = 'YYYY-MM-DD HH:MM';
                } else {
                    Object.assign(opts, { dateFormat: 'Y-m-d' });
                    if (!el.placeholder) el.placeholder = 'YYYY-MM-DD';
                }

                const fp = flatpickr(el, opts);
                if (el.form && el.form.dataset.glxFpReset !== '1') {
                    el.form.dataset.glxFpReset = '1';
                    el.form.addEventListener('reset', function () {
                        requestAnimationFrame(function () {
                            el.form.querySelectorAll('[data-glx-picker-init="1"]').forEach(function (inp) {
                                if (inp._flatpickr) {
                                    const val = (inp.value || '').trim();
                                    if (val) inp._flatpickr.setDate(val.replace('T', ' '), false);
                                    else inp._flatpickr.clear(false);
                                }
                            });
                        });
                    });
                }
                return fp;
            };

            if (scope.matches) {
                if (scope.matches('input[type="date"], .glx-datepicker')) attachPicker(scope, 'date');
                if (scope.matches('input[type="datetime-local"], .glx-datetimepicker')) attachPicker(scope, 'datetime');
                if (scope.matches('input[type="time"], .glx-timepicker')) attachPicker(scope, 'time');
            }
            scope.querySelectorAll('input[type="date"], .glx-datepicker').forEach(el => attachPicker(el, 'date'));
            scope.querySelectorAll('input[type="datetime-local"], .glx-datetimepicker').forEach(el => attachPicker(el, 'datetime'));
            scope.querySelectorAll('input[type="time"], .glx-timepicker').forEach(el => attachPicker(el, 'time'));
        },

        // Initialize Select2 globally across all standard select dropdowns
        initSelects: function (root) {
            if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
            const $jq = window.jQuery;
            const scope = root && root.querySelectorAll ? root : document;
            const selector = 'select.form-select, select.glx-select2';
            const valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

            const attachSelect = function (el) {
                if (!el || el.tagName !== 'SELECT') return;
                if (el.dataset.glxSelectInit === '1' || el.dataset.noSelect2 === '1') return;
                if (el.classList.contains('select2-hidden-accessible') || el.classList.contains('si-dest-select')) return;
                if (el.closest('.flatpickr-calendar, .dataTables_wrapper, .dt-container, .fc')) return;

                const $el = $jq(el);
                if ($el.data('select2')) {
                    el.dataset.glxSelectInit = '1';
                    return;
                }
                el.dataset.glxSelectInit = '1';

                const parentModal = $el.closest('.modal, .offcanvas');
                const allowClearAttr = $el.data('allow-clear') === true || $el.data('allow-clear') === 'true';
                const firstEmptyOpt = el.querySelector('option[value=""]');
                const placeholder = $el.data('placeholder') || (firstEmptyOpt ? (firstEmptyOpt.textContent || 'Select...').trim() : 'Select...');

                $el.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    allowClear: allowClearAttr && !!firstEmptyOpt,
                    placeholder: placeholder,
                    dropdownParent: parentModal.length ? parentModal : undefined,
                    templateResult: function (data) {
                        if (data.element && (data.element.hidden || data.element.style.display === 'none')) {
                            return null;
                        }
                        return data.text;
                    }
                });

                // Keep Select2 display synced when scripts set el.value = '...' or $(el).val('...')
                if (valueDesc && valueDesc.get && valueDesc.set && !el.dataset.glxValHook) {
                    el.dataset.glxValHook = '1';
                    let syncing = false;
                    Object.defineProperty(el, 'value', {
                        configurable: true,
                        get: function () {
                            return valueDesc.get.call(this);
                        },
                        set: function (v) {
                            valueDesc.set.call(this, v);
                            if (!syncing) {
                                syncing = true;
                                try {
                                    $el.trigger('change.select2');
                                } finally {
                                    syncing = false;
                                }
                            }
                        }
                    });
                }

                // Refresh Select2 if options are dynamically replaced (e.g., AJAX cascading dropdowns)
                if (window.MutationObserver && !el.dataset.glxOptObs) {
                    el.dataset.glxOptObs = '1';
                    const optObs = new MutationObserver(function () {
                        $el.trigger('change.select2');
                    });
                    optObs.observe(el, { childList: true });
                }

                if (el.form && el.form.dataset.glxS2Reset !== '1') {
                    el.form.dataset.glxS2Reset = '1';
                    el.form.addEventListener('reset', function () {
                        requestAnimationFrame(function () {
                            el.form.querySelectorAll('select[data-glx-select-init="1"]').forEach(function (sel) {
                                $jq(sel).trigger('change.select2');
                            });
                        });
                    });
                }
            };

            if (scope.matches && scope.matches(selector)) {
                attachSelect(scope);
            }
            scope.querySelectorAll(selector).forEach(attachSelect);
        },

        refreshIcons: function () {
            if (window.lucide) {
                window.lucide.createIcons();
            }
        }
    };

    // jQuery AJAX global CSRF header + token refresh
    if ($) {
        $.ajaxSetup({
            beforeSend: function (xhr) {
                const csrf = window.Glopixcel.getCsrf();
                xhr.setRequestHeader('X-CSRF-TOKEN', csrf.hash);
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            },
            complete: function (xhr) {
                try {
                    const json = xhr.responseJSON;
                    if (json && json.csrf) {
                        window.Glopixcel.updateCsrf(json.csrf);
                    }
                } catch (e) {}
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        window.Glopixcel.refreshIcons();

        // Sidebar toggle
        const toggleBtn = document.getElementById('glxSidebarToggle');
        const backdrop = document.getElementById('glxSidebarBackdrop');

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    document.body.classList.toggle('sidebar-mobile-open');
                } else {
                    document.body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem(
                        'glx_sidebar_collapsed',
                        document.body.classList.contains('sidebar-collapsed') ? '1' : '0'
                    );
                }
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                document.body.classList.remove('sidebar-mobile-open');
            });
        }

        // Global Search
        const searchInput = document.getElementById('glxGlobalSearchInput');
        const searchResults = document.getElementById('glxGlobalSearchResults');
        let searchTimer = null;

        if (searchInput && searchResults) {
            searchInput.addEventListener('input', function () {
                clearTimeout(searchTimer);
                const q = searchInput.value.trim();
                if (q.length < 2) {
                    searchResults.classList.remove('show');
                    searchResults.innerHTML = '';
                    return;
                }
                searchTimer = setTimeout(async function () {
                    const res = await window.Glopixcel.apiFetch('/api/search/global?q=' + encodeURIComponent(q));
                    if (!res.ok || !res.data?.data) return;

                    const items = res.data.data;
                    if (items.length === 0) {
                        searchResults.innerHTML = '<div class="p-3 text-center glx-helper-text">No matching leads found</div>';
                    } else {
                        searchResults.innerHTML = items.map(function (item) {
                            return '<a href="/leads/view/' + item.id + '" class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom text-decoration-none" style="color:var(--glx-text);">' +
                                '<div class="text-truncate pe-2">' +
                                '<div class="fw-semibold" style="font-size:12.5px;">' + window.Glopixcel.escapeHtml(item.company_name) + '</div>' +
                                '<div class="glx-helper-text">' + window.Glopixcel.escapeHtml(item.lead_code) + ' &middot; ' + window.Glopixcel.escapeHtml(item.phone_number) + '</div>' +
                                '</div>' +
                                '<span class="glx-badge" style="background:' + (item.lead_type_color || '#9224CC') + '18;color:' + (item.lead_type_color || '#9224CC') + ';">' + window.Glopixcel.escapeHtml(item.lead_type_name || '') + '</span>' +
                                '</a>';
                        }).join('');
                    }
                    searchResults.classList.add('show');
                }, 240);
            });

            document.addEventListener('click', function (e) {
                if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
                    searchResults.classList.remove('show');
                }
            });
        }

        // Notifications
        const notifList = document.getElementById('glxNotifList');
        const notifDot = document.getElementById('glxNotifDot');
        const markReadBtn = document.getElementById('glxMarkNotifsRead');

        async function loadNotifications() {
            if (!notifList) return;
            const res = await window.Glopixcel.apiFetch('/api/notifications');
            if (!res.ok || !res.data?.data) return;
            const { unread, items } = res.data.data;
            if (notifDot) {
                notifDot.classList.toggle('d-none', unread === 0);
            }
            if (!items.length) {
                notifList.innerHTML = '<div class="p-3 text-center glx-helper-text">You are all caught up.</div>';
                return;
            }
            notifList.innerHTML = items.map(function (n) {
                return '<a href="' + (n.link || '#') + '" class="d-block px-3 py-2 border-bottom text-decoration-none ' + (Number(n.is_read) === 0 ? 'bg-light' : '') + '" style="color:var(--glx-text);">' +
                    '<div class="fw-semibold" style="font-size:12px;">' + window.Glopixcel.escapeHtml(n.title) + '</div>' +
                    '<div class="glx-helper-text text-wrap">' + window.Glopixcel.escapeHtml(n.message) + '</div>' +
                    '</a>';
            }).join('');
        }

        if (notifList) {
            loadNotifications();
        }
        if (markReadBtn) {
            markReadBtn.addEventListener('click', async function (e) {
                e.preventDefault();
                await window.Glopixcel.apiFetch('/api/notifications/read', { method: 'POST' });
                loadNotifications();
            });
        }

        // Initialize Select2 globally across all dropdowns and dynamically added nodes
        if (window.Glopixcel && window.Glopixcel.initSelects) {
            window.Glopixcel.initSelects(document);
        }

        // Initialize Flatpickr globally across all date/datetime/time inputs (and dynamically added nodes)
        if (window.Glopixcel && window.Glopixcel.initPickers) {
            window.Glopixcel.initPickers(document);
            document.addEventListener('focusin', function (e) {
                if (e.target && e.target.closest && e.target.closest('.flatpickr-calendar, .select2-container')) {
                    e.stopImmediatePropagation();
                }
            }, true);
        }

        if (window.MutationObserver && document.body && window.Glopixcel) {
            const uiObs = new MutationObserver(function (mutations) {
                mutations.forEach(function (m) {
                    m.addedNodes.forEach(function (node) {
                        if (node && node.nodeType === 1) {
                            if (node.closest && (node.closest('.flatpickr-calendar') || node.closest('.select2-container'))) return;
                            if (window.Glopixcel.initPickers) window.Glopixcel.initPickers(node);
                            if (window.Glopixcel.initSelects) window.Glopixcel.initSelects(node);
                        }
                    });
                });
            });
            uiObs.observe(document.body, { childList: true, subtree: true });
        }

        // Auto-apply data-label attributes for responsive mobile card tables
        function syncMobileCardLabels(table) {
            const headers = Array.from(table.querySelectorAll('thead th')).map(function (th, idx) {
                const txt = (th.textContent || '').trim();
                if (!txt && idx === 0 && th.querySelector('input[type="checkbox"]')) {
                    return 'Select';
                }
                return txt;
            });
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                const cells = tr.querySelectorAll('td');
                cells.forEach(function (td, i) {
                    if (td.hasAttribute('colspan')) return;
                    if (!td.hasAttribute('data-label') && headers[i]) {
                        td.setAttribute('data-label', headers[i]);
                    }
                });
            });
        }

        document.querySelectorAll('table.glx-mobile-cards').forEach(function (table) {
            syncMobileCardLabels(table);
            const tbody = table.querySelector('tbody');
            if (tbody && window.MutationObserver) {
                const obs = new MutationObserver(function () {
                    syncMobileCardLabels(table);
                });
                obs.observe(tbody, { childList: true, subtree: true });
            }
        });
    });

    // PWA Service Worker & Install Prompt Capture
    window.GlopixcelPwa = {
        deferredPrompt: null,
        isInstalled: window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true
    };

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        window.GlopixcelPwa.deferredPrompt = e;
        window.dispatchEvent(new CustomEvent('glx:pwa-state'));
    });

    window.addEventListener('appinstalled', function () {
        window.GlopixcelPwa.deferredPrompt = null;
        window.GlopixcelPwa.isInstalled = true;
        window.dispatchEvent(new CustomEvent('glx:pwa-state'));
    });

    window.Glopixcel.promptPwaInstall = async function () {
        const pwa = window.GlopixcelPwa;
        if (!pwa.deferredPrompt) return { status: 'unavailable' };
        pwa.deferredPrompt.prompt();
        const choice = await pwa.deferredPrompt.userChoice;
        if (choice && choice.outcome === 'accepted') {
            pwa.deferredPrompt = null;
            pwa.isInstalled = true;
        }
        window.dispatchEvent(new CustomEvent('glx:pwa-state'));
        return { status: choice ? choice.outcome : 'dismissed' };
    };
})(window, window.jQuery);
