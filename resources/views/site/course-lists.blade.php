{{-- Before "Course Requirements" in the course form: app/Site/AddCourseFields.php --}}
<div class="form-group mb-4">
    <label class="form-label-styled" for="courseAudience">Who This Course Is For</label>
    <textarea class="form-control form-control-styled" id="courseAudience" name="course_audience" rows="4" maxlength="2000"
        placeholder="Complete beginners&#10;Students and recent graduates">{{ $audience }}</textarea>
    <small class="text-muted mt-1 d-block" style="font-size: 11.5px;">One on each line. Empty: it is not on the course page.</small>
</div>
<div class="form-group mb-4">
    <label class="form-label-styled" for="courseTools">Tools Students Will Learn</label>
    <textarea class="form-control form-control-styled" id="courseTools" name="course_tools" rows="4" maxlength="1000"
        placeholder="Canva&#10;Photoshop&#10;ChatGPT">{{ $tools }}</textarea>
    <small class="text-muted mt-1 d-block" style="font-size: 11.5px;">One on each line, known tools get their logo. Empty: it is not on the course page.</small>
</div>
