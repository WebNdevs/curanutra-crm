document.addEventListener('DOMContentLoaded', () => {
    // Accessible responsive sidebar drawer for mobile / small viewports
    const sidebar = document.getElementById('crmSidebar');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');
    const backdrop = document.getElementById('crmSidebarBackdrop');

    const setSidebarOpen = (open) => {
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('-translate-x-full', !open);
        sidebar.classList.toggle('translate-x-0', open);
        backdrop.classList.toggle('hidden', !open);
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    };

    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => setSidebarOpen(true));
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', () => setSidebarOpen(false));
    }
    if (backdrop) {
        backdrop.addEventListener('click', () => setSidebarOpen(false));
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setSidebarOpen(false);
        }
    });

    // Accessible confirmation & notice modal (replaces native browser alert/confirm)
    const modal = document.getElementById('crmConfirmModal');
    const modalTitle = document.getElementById('crmConfirmTitle');
    const modalMsg = document.getElementById('crmConfirmMessage');
    const modalCancel = document.getElementById('crmConfirmCancel');
    const modalOk = document.getElementById('crmConfirmOk');
    let pendingAction = null;

    const closeModal = () => {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        pendingAction = null;
    };

    const showModal = ({ title, message, confirmLabel = 'Confirm', showCancel = true, danger = true, onConfirm = null }) => {
        if (!modal || !modalTitle || !modalMsg || !modalCancel || !modalOk) return;
        modalTitle.textContent = title || 'Confirm Action';
        modalMsg.textContent = message || '';
        modalOk.textContent = confirmLabel;
        modalOk.className = danger
            ? 'rounded-md bg-red-700 hover:bg-red-800 px-3.5 py-1.5 text-sm font-medium text-white cursor-pointer'
            : 'rounded-md bg-emerald-800 hover:bg-emerald-900 px-3.5 py-1.5 text-sm font-medium text-white cursor-pointer';
        modalCancel.classList.toggle('hidden', !showCancel);
        pendingAction = onConfirm;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        modalOk.focus();
    };

    if (modalCancel) modalCancel.addEventListener('click', closeModal);
    if (modalOk) {
        modalOk.addEventListener('click', () => {
            const action = pendingAction;
            closeModal();
            if (typeof action === 'function') action();
        });
    }
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    }

    // Auto-scroll conversation thread to the latest message at the bottom
    const messageThread = document.getElementById('crmMessageThread');
    if (messageThread) {
        const scrollToLatest = () => {
            messageThread.scrollTop = messageThread.scrollHeight;
        };
        scrollToLatest();
        requestAnimationFrame(scrollToLatest);
    }

    // Conversation reply channel switcher
    const form = document.getElementById('crmReplyForm');
    if (form) {
        const subj = document.getElementById('emailSubjectWrap');
        const btn = document.getElementById('replySubmitBtn');
        const radios = form.querySelectorAll('input[name="delivery_channel"]');
        const sync = () => {
            const checked = form.querySelector('input[name="delivery_channel"]:checked');
            const val = checked ? checked.value : '';
            if (subj) subj.classList.toggle('hidden', val !== 'email');
            if (btn) {
                btn.textContent = val === 'email'
                    ? 'Send Email Reply'
                    : (val === 'whatsapp'
                        ? 'Queue WhatsApp Reply'
                        : (val === 'messenger'
                            ? 'Queue Messenger Reply'
                            : (val === 'instagram' ? 'Queue Instagram Reply' : 'Send Reply')));
            }
        };
        radios.forEach((r) => r.addEventListener('change', sync));
        sync();
    }

    // Knowledge Base bulk select + accessible delete/status handling
    const selectAll = document.getElementById('kbSelectAll');
    const rowBoxes = Array.from(document.querySelectorAll('.kb-row-checkbox'));
    const countEl = document.getElementById('kbSelectedCount');
    const bulkForm = document.getElementById('kbBulkForm');

    const updateBulkState = () => {
        const checkedCount = rowBoxes.filter((cb) => cb.checked).length;
        if (countEl) {
            countEl.textContent = `${checkedCount} selected`;
        }
        if (selectAll && rowBoxes.length > 0) {
            selectAll.checked = checkedCount === rowBoxes.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < rowBoxes.length;
        }
    };

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            rowBoxes.forEach((cb) => {
                cb.checked = selectAll.checked;
            });
            updateBulkState();
        });
    }

    rowBoxes.forEach((cb) => cb.addEventListener('change', updateBulkState));
    updateBulkState();

    if (bulkForm) {
        bulkForm.addEventListener('submit', (e) => {
            if (bulkForm.dataset.confirmed === 'true') {
                bulkForm.dataset.confirmed = '';
                return;
            }
            const checkedCount = rowBoxes.filter((cb) => cb.checked).length;
            if (checkedCount === 0) {
                e.preventDefault();
                showModal({
                    title: 'No Items Selected',
                    message: 'Please select at least one knowledge item before applying a bulk action.',
                    confirmLabel: 'OK',
                    showCancel: false,
                    danger: false,
                });
                return;
            }
            const actionSelect = bulkForm.querySelector('select[name="bulk_action"]');
            if (actionSelect && actionSelect.value === 'delete') {
                e.preventDefault();
                showModal({
                    title: 'Delete Knowledge Items',
                    message: `Delete ${checkedCount} selected knowledge item(s)? This cannot be undone.`,
                    confirmLabel: 'Delete',
                    onConfirm: () => {
                        bulkForm.dataset.confirmed = 'true';
                        bulkForm.requestSubmit();
                    },
                });
            }
        });
    }

    document.querySelectorAll('form[data-confirm]').forEach((confirmForm) => {
        confirmForm.addEventListener('submit', (e) => {
            if (confirmForm.dataset.confirmed === 'true') {
                confirmForm.dataset.confirmed = '';
                return;
            }
            e.preventDefault();
            const msg = confirmForm.getAttribute('data-confirm') || 'Are you sure you want to continue?';
            const label = confirmForm.getAttribute('data-confirm-label') || 'Confirm';
            showModal({
                title: 'Confirm Action',
                message: msg,
                confirmLabel: label,
                onConfirm: () => {
                    confirmForm.dataset.confirmed = 'true';
                    confirmForm.requestSubmit();
                },
            });
        });
    });

    // Masked channel identifier fields with Show / Hide eye toggle (preserves last 4 digits)
    const maskLast4 = (value) => {
        const trimmed = String(value ?? '').trim();
        if (!trimmed) return '';
        if (trimmed.length <= 4) return '•'.repeat(trimmed.length);
        const maskLen = Math.min(10, Math.max(4, trimmed.length - 4));
        return '•'.repeat(maskLen) + trimmed.slice(-4);
    };

    document.querySelectorAll('[data-masked-field]').forEach((wrapper) => {
        const hiddenInput = wrapper.querySelector('[data-masked-hidden]');
        const displayInput = wrapper.querySelector('[data-masked-display]');
        const toggleBtn = wrapper.querySelector('[data-masked-toggle]');
        const eyeOpen = wrapper.querySelector('[data-eye-open]');
        const eyeClosed = wrapper.querySelector('[data-eye-closed]');
        const label = wrapper.getAttribute('data-field-label') || 'Identifier';

        if (!hiddenInput || !displayInput || !toggleBtn) return;

        const syncUi = (revealed) => {
            displayInput.dataset.maskedState = revealed ? 'revealed' : 'masked';
            displayInput.readOnly = !revealed;
            displayInput.classList.toggle('bg-slate-50', !revealed);
            displayInput.classList.toggle('text-slate-700', !revealed);
            displayInput.classList.toggle('bg-white', revealed);
            displayInput.classList.toggle('text-slate-900', revealed);

            if (eyeOpen) eyeOpen.classList.toggle('hidden', revealed);
            if (eyeClosed) eyeClosed.classList.toggle('hidden', !revealed);

            const actionLabel = (revealed ? 'Hide ' : 'Show ') + label;
            toggleBtn.setAttribute('aria-label', actionLabel);
            toggleBtn.setAttribute('title', actionLabel);
            toggleBtn.setAttribute('aria-pressed', revealed ? 'true' : 'false');
        };

        displayInput.addEventListener('input', () => {
            if (displayInput.dataset.maskedState === 'revealed') {
                hiddenInput.value = displayInput.value;
            }
        });

        toggleBtn.addEventListener('click', () => {
            const currentlyRevealed = displayInput.dataset.maskedState === 'revealed';
            if (currentlyRevealed) {
                hiddenInput.value = displayInput.value;
                if (hiddenInput.value.trim() !== '') {
                    displayInput.value = maskLast4(hiddenInput.value);
                    syncUi(false);
                } else {
                    displayInput.value = '';
                    syncUi(true);
                }
            } else {
                displayInput.value = hiddenInput.value;
                syncUi(true);
                displayInput.focus();
            }
        });
    });
});
