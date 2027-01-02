/* "Batch & Admission" in the course form: app/Site/AddAdmission.php. The type of the course says which batches it has.
   The form itself is assets/front/js/instructor/course-builder.js, it does not know dates and check boxes */
(() => {
    const card = document.getElementById('course-batch');
    const parts = [...card.querySelectorAll('[data-batch]')].map((part) => ({ part, mode: part.dataset.batch }));
    const notes = card.querySelectorAll('[data-batch-note]');
    if (notes.length === 0) return; // the course is on the website: its batches have an own page

    const chosen = (name) => document.querySelector(`input[name="${name}"]:checked`)?.value;
    const isFree = () => chosen('pricing_model') !== 'paid';
    const isWanted = (mode) => !isFree() && ({ live: ['online'], offline: ['offline'], both: ['online', 'offline'] }[chosen('course_type')] ?? []).includes(mode);

    function show() {
        const type = chosen('course_type');
        const note = isFree() ? 'free' : type === 'video' ? 'recorded' : type ? '' : 'none';
        notes.forEach((text) => (text.hidden = text.dataset.batchNote !== note));
        parts.forEach(({ part, mode }) => (part.hidden = !isWanted(mode)));
    }

    document.querySelectorAll('input[name="pricing_model"], input[name="course_type"]').forEach((radio) => radio.addEventListener('change', show));
    show();

    jQuery.ajaxPrefilter((options, original) => {
        const form = original.data;
        if (!(form instanceof FormData) || !form.has('topics_json')) return;

        for (const name of [...form.keys()]) if (name.startsWith('batch[')) form.delete(name);
        for (const { part, mode } of parts) {
            form.append(`batch[${mode}][send]`, isWanted(mode) ? '1' : '0');
            if (!isWanted(mode)) continue;
            part.querySelectorAll('[name]').forEach((input) => {
                if (input.type !== 'checkbox' || input.checked) form.append(input.name, input.value);
            });
        }
    });
})();
