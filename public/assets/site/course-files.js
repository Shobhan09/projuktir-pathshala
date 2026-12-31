/* The course form: app/Site/CourseFiles.php. The form itself is assets/front/js/instructor/course-builder.js */
(() => {
    const MB = 1024 * 1024;
    const { video, all } = document.currentScript.dataset;
    const sizeOf = (bytes) => `${(bytes / MB).toFixed(1)} MB`;

    function biggest(input) {
        if (input.id === 'featuredImage') return 5;
        if (input.id === 'introVideo' || input.id.startsWith('lesson-video-')) return Number(video);
        return null; // the form checks the others itself
    }

    /* Before the form gets the file */
    document.addEventListener(
        'change',
        (event) => {
            const input = event.target;
            const limit = input.type === 'file' ? biggest(input) : null;
            const file = input.files?.[0];
            if (!limit || !file || file.size <= limit * MB) return;

            event.stopImmediatePropagation();
            input.value = '';
            alert(`"${file.name}" is ${sizeOf(file.size)}. Please choose a file of up to ${limit} MB.`);
        },
        true
    );

    /* "Saving... 45%" on the button. The form writes its own text again when the answer is there */
    function showProgress({ loaded, total, lengthComputable }) {
        if (!lengthComputable || total < MB) return;
        const text = loaded < total ? `Uploading... ${Math.floor((loaded / total) * 100)}%` : 'Saving...';
        document.querySelectorAll('button:disabled .spinner-border').forEach((spinner) => {
            while (spinner.nextSibling) spinner.nextSibling.remove();
            spinner.after(` ${text}`);
        });
    }

    jQuery.ajaxPrefilter((options, original, request) => {
        const form = original.data;
        if (!(form instanceof FormData)) return;

        // The form adds every lesson video twice, under two names. The server looks at the first one
        for (const name of [...form.keys()]) {
            const place = name.match(/^lesson_video_(\d+)_(\d+)$/);
            if (place) form.delete(`topics[${place[1]}][lessons][${place[2]}][video_file]`);
        }

        const size = [...form.values()].reduce((sum, value) => sum + (value.size || 0), 0);
        const isTooBig = size > all * MB;

        options.xhr = () => {
            const xhr = new XMLHttpRequest();
            xhr.upload.addEventListener('progress', showProgress);
            if (isTooBig) {
                // Not sent at all. The form shows this text and wakes its buttons
                request.responseJSON = {
                    message: `All new files together are ${sizeOf(size)}, more than ${all} MB. Please save with fewer files, then add the others.`,
                };
                xhr.send = () => setTimeout(() => xhr.onerror());
            }
            return xhr;
        };
    });
})();
