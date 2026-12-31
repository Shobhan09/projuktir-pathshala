/* A promo video is a file or a link: app/Site/AddVideoLink.php. The form itself is
   assets/front/js/instructor/course-builder.js, it does not know the link */
(() => {
    const link = document.getElementById('introVideoLink');
    const file = document.getElementById('introVideo');
    const preview = document.getElementById('introVideoPreviewContent');
    const empty = preview.innerHTML;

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
        if (form instanceof FormData && form.has('topics_json')) form.set(link.name, link.value.trim());
    });
})();
