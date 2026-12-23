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
