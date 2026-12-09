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

            if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
                headers['Content-Type'] = 'application/json';
            }

            const response = await fetch(url, Object.assign({}, options, { headers }));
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

        // Initialize Select2 globally where marked
        if ($ && $.fn.select2) {
            $('.glx-select2').each(function () {
                const $el = $(this);
                const parentModal = $el.closest('.modal, .offcanvas');
                $el.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    allowClear: $el.data('allow-clear') === true || $el.data('allow-clear') === 'true',
                    placeholder: $el.data('placeholder') || 'Select...',
                    dropdownParent: parentModal.length ? parentModal : undefined
                });
            });
        }

        // Initialize Flatpickr globally where marked
        if (window.flatpickr) {
            document.querySelectorAll('.glx-datepicker').forEach(el => {
                flatpickr(el, { dateFormat: 'Y-m-d', allowInput: true });
            });
            document.querySelectorAll('.glx-timepicker').forEach(el => {
                flatpickr(el, { enableTime: true, noCalendar: true, dateFormat: 'H:i', time_24hr: false, allowInput: true });
            });
        }
    });
})(window, window.jQuery);
