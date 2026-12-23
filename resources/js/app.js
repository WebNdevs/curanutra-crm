document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('crmReplyForm');
    if (!form) return;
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
});

document.addEventListener('DOMContentLoaded', () => {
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
            const checkedCount = rowBoxes.filter((cb) => cb.checked).length;
            if (checkedCount === 0) {
                e.preventDefault();
                window.alert('Please select at least one knowledge item.');
                return;
            }
            const actionSelect = bulkForm.querySelector('select[name="bulk_action"]');
            if (actionSelect && actionSelect.value === 'delete') {
                if (!window.confirm(`Delete ${checkedCount} selected knowledge item(s)?`)) {
                    e.preventDefault();
                }
            }
        });
    }

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            const msg = form.getAttribute('data-confirm') || 'Are you sure?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });
});
