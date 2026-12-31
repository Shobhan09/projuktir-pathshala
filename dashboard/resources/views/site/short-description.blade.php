{{-- Before "Detailed Description" in the course form: app/Site/AddCourseFields.php --}}
<div class="form-group mb-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <label class="form-label-styled mb-0" for="shortDescription">Short Description</label>
        <span class="text-muted small"><span id="shortDescriptionCount">{{ mb_strlen($text) }}</span> / {{ $most }}</span>
    </div>
    <textarea class="form-control form-control-styled" id="shortDescription" name="short_description" rows="2" maxlength="{{ $most }}"
        placeholder="One or two sentences about the course">{{ $text }}</textarea>
    <small class="text-muted d-block mt-1">It stands at the top of the course page, under the title. Empty: the beginning of the detailed description. The detailed description itself stands under the video.</small>
</div>

