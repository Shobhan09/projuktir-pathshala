/* One message and its answers: resources/views/site/website/message.blade.php */
(() => {
    for (const form of document.querySelectorAll('form[data-ask]')) {
        form.addEventListener('submit', (event) => {
            if (!confirm(form.dataset.ask)) event.preventDefault();
        });
    }

    const form = document.querySelector('[data-answer]');
    const files = form.querySelector('[type="file"]');
    const problem = form.querySelector('[data-file-problem]');
    const time = form.querySelector('[name="send_at"]');
    const when = {
        send: () => (time.required = false),
        draft: () => (time.required = false),
        schedule: () => (time.required = true),
    };

    /* Too many or too big: said before the upload, so nothing that was written is lost */
    const checkFiles = () => {
        const kept = [...form.querySelectorAll('[name="keep[]"]:checked')].map((input) => Number(input.dataset.size));
        const sizes = [...kept, ...[...files.files].map(({ size }) => size)];
        const total = sizes.reduce((sum, size) => sum + size, 0);
        const isTooMuch = sizes.length > Number(form.dataset.mostFiles) || total > Number(form.dataset.mostSize);
        problem.textContent = isTooMuch ? form.dataset.tooMuch : '';
        return !isTooMuch;
    };
    form.addEventListener('change', checkFiles);

    // An empty or old time only matters for "Schedule": the browser would stop the other buttons too
    for (const button of form.querySelectorAll('[name="action"]')) {
        button.addEventListener('click', () => {
            when[button.value]();
            time.disabled = button.value !== 'schedule';
            setTimeout(() => (time.disabled = false));
        });
    }
    // Enter in a field saves nothing and sends nothing
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('input')) event.preventDefault();
    });

    let isSending = false;
    form.addEventListener('submit', (event) => {
        if (isSending || !checkFiles()) return event.preventDefault();
        isSending = true;
        form.classList.add('is-sending');
    });
    // Back from the next page
    window.addEventListener('pageshow', () => {
        isSending = false;
        form.classList.remove('is-sending');
    });
})();
