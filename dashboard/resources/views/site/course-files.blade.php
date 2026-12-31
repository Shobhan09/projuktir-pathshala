{{-- After the script of the course form: app/Site/CourseFiles.php --}}
<script src="{{ asset('assets/site/course-files.js') }}?v={{ filemtime(public_path('assets/site/course-files.js')) }}"
    data-video="{{ $video }}" data-all="{{ $all }}"></script>
