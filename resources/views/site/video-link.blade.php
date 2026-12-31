{{-- Under "Intro / Promo Video" in the course form: app/Site/AddCourseFields.php --}}
<div class="mt-3">
    <label class="form-label-styled small mb-1" for="introVideoLink">Or paste a video link</label>
    <input type="url" class="form-control form-control-styled" id="introVideoLink" name="intro_video_link" value="{{ $link }}" maxlength="500"
        placeholder="https://www.youtube.com/watch?v=...">
    <small class="text-muted">YouTube, Vimeo, Google Drive (shared with everyone) or a link to an MP4 file</small>
</div>
