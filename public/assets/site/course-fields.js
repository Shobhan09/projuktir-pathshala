/* The course type, the short description, the lists, and a promo video as a link: app/Site/AddCourseFields.php. The form itself is
   assets/front/js/instructor/course-builder.js, it does not know them */
(() => {
    const link = document.getElementById('introVideoLink');
    const file = document.getElementById('introVideo');
    const preview = document.getElementById('introVideoPreviewContent');
    const empty = preview.innerHTML;

    const text = document.getElementById('shortDescription');

    // The course type says it: app/Site/AddCourseFields.php
    const live = document.getElementById('is_live_course')?.closest('.col-md-6');
    if (live) live.style.display = 'none';

    text.addEventListener('input', () => {
        document.getElementById('shortDescriptionCount').textContent = text.value.length;
    });
    file.addEventListener('change', () => {
        if (file.files[0]) link.value = '';
    });
    link.addEventListener('input', () => {
        if (!link.value.trim() || !file.files[0]) return;
        file.value = '';
        preview.innerHTML = empty;
    });

    jQuery.ajaxPrefilter((options, original) => {
        const form = original.data;
        if (!(form instanceof FormData) || !form.has('topics_json')) return;
        form.set(link.name, link.value.trim());
        form.set('course_type', document.querySelector('input[name="course_type"]:checked')?.value ?? '');
        ['courseAudience', 'courseTools'].forEach((id) => {
            const list = document.getElementById(id);
            form.set(list.name, list.value.trim());
        });
        form.set(text.name, text.value.replace(/\s+/g, ' ').trim());
    });
})();
