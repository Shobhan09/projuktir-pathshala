/* "Batch & Admission" in the course form: app/Site/AddAdmission.php. The form itself is
   assets/front/js/instructor/course-builder.js, it does not know dates and check boxes */
(() => {
    const card = document.getElementById('course-batch');
    const parts = [...card.querySelectorAll('[data-batch]')].map((part) => ({
        part,
        mode: part.dataset.batch,
        send: part.querySelector('[role="switch"]'),
        fields: part.querySelector('[data-batch-fields]'),
    }));
    if (parts.length === 0) return; // the course is on the website: its batches have an own page

    const isFree = () => document.querySelector('input[name="pricing_model"]:checked')?.value !== 'paid';

    function show() {
        const free = isFree();
        card.querySelector('[data-batch-free]').hidden = !free;
        card.querySelector('[data-batch-off]').hidden = free || parts.some(({ send }) => send.checked);
        parts.forEach(({ part, send, fields }) => {
            part.hidden = free;
            fields.hidden = !send.checked;
        });
    }

    parts.forEach(({ send }) => send.addEventListener('change', show));
    document.querySelectorAll('input[name="pricing_model"]').forEach((radio) => radio.addEventListener('change', show));
    show();

    jQuery.ajaxPrefilter((options, original) => {
        const form = original.data;
        if (!(form instanceof FormData) || !form.has('topics_json')) return;

        for (const name of [...form.keys()]) if (name.startsWith('batch[')) form.delete(name);
        for (const { mode, send, fields } of parts) {
            const isWanted = !isFree() && send.checked;
            form.append(`batch[${mode}][send]`, isWanted ? '1' : '0');
            if (!isWanted) continue;
            fields.querySelectorAll('[name]').forEach((input) => {
                if (input.type !== 'checkbox' || input.checked) form.append(input.name, input.value);
            });
        }
    });
})();
