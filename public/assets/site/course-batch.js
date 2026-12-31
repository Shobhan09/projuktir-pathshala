/* "Batch & Admission" in the course form: app/Site/AddAdmission.php. The form itself is
   assets/front/js/instructor/course-builder.js, it does not know dates and check boxes */
(() => {
    const card = document.getElementById('course-batch');
    const send = document.getElementById('batch-send');
    if (!send) return; // the course is on the website: its batches have an own page

    const fields = card.querySelector('[data-batch-fields]');
    const isFree = () => document.querySelector('input[name="pricing_model"]:checked')?.value !== 'paid';

    function show() {
        const free = isFree();
        card.querySelector('[data-batch-switch]').hidden = free;
        card.querySelector('[data-batch-free]').hidden = !free;
        card.querySelector('[data-batch-off]').hidden = free || send.checked;
        fields.hidden = free || !send.checked;
    }

    send.addEventListener('change', show);
    document.querySelectorAll('input[name="pricing_model"]').forEach((radio) => radio.addEventListener('change', show));
    show();

    jQuery.ajaxPrefilter((options, original) => {
        const form = original.data;
        if (!(form instanceof FormData) || !form.has('topics_json')) return;

        for (const name of [...form.keys()]) if (name.startsWith('batch[')) form.delete(name);
        const isWanted = !isFree() && send.checked;
        form.append('batch[send]', isWanted ? '1' : '0');
        if (!isWanted) return;
        fields.querySelectorAll('[name]').forEach((input) => {
            if (input.type !== 'checkbox' || input.checked) form.append(input.name, input.value);
        });
    });
})();
