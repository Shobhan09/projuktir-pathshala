{{-- app/Site/ClosingController.php --}}
@use('App\Site\AdminLanguage')
@php
    $heading = [
        'batch' => ['ব্যাচ বাতিল', 'Cancel batch'], 'course' => ['কোর্স বাতিল', 'Cancel course'], 'enrolment' => ['কোর্স থেকে বাদ', 'Take out of the course'],
        'student' => ['শিক্ষার্থীর আইডি বন্ধ', 'Close student id'], 'teacher' => ['শিক্ষকের আইডি বন্ধ', 'Close teacher id'],
    ][$kind];
    $effect = [
        'batch' => ['ওয়েবসাইটে এই ব্যাচে আর কেউ ভর্তি হতে পারবে না। ব্যাচ নম্বরটি আর ব্যবহার হবে না।', 'Nobody can enrol in this batch any more. Its number is not used again.'],
        'course' => ['কোর্সটি ওয়েবসাইটে আর দেখাবে না, নতুন ভর্তিও হবে না।', 'The course is not on the website any more, and nobody new can enrol.'],
        'enrolment' => ['শিক্ষার্থী এই কোর্সের ক্লাস আর দেখতে পাবে না, আসন খালি হবে, অর্ডারও বাতিল হবে। অন্য কোর্সগুলো থাকবে।', 'The student can not open the classes any more, the seat is free, and the order is cancelled. Other courses stay.'],
        'student' => ['শিক্ষার্থী ওয়েবসাইট ও ড্যাশবোর্ডে আর লগইন করতে পারবে না। রোল নম্বর অন্য কাউকে দেওয়া হবে না। কোর্স ও আসন থেকে যাবে।', 'The student can not log in any more. Nobody else gets the roll number. The courses and seats stay.'],
        'teacher' => ['শিক্ষক আর লগইন করতে পারবেন না। তাঁর কোর্সগুলো ওয়েবসাইটে দেখাবে না, নতুন ভর্তি হবে না। আগের শিক্ষার্থীদের কোর্স থাকবে।', 'The teacher can not log in any more. The courses are not on the website and nobody new can enrol. The students keep their courses.'],
    ][$kind];
    $options = $kind === 'batch' ? [
        'move' => ['অন্য ব্যাচে যাবে', 'They go to another batch'],
        'wait' => ['কোর্স থাকবে, ব্যাচ পরে দেব', 'They keep the course, I choose a batch later'],
        'end' => ['ভর্তি বাতিল হবে, অর্ডারও বাতিল', 'Their enrolment and order are cancelled'],
    ] : [
        'keep' => ['আগের শিক্ষার্থীরা কোর্স শেষ করবে', 'The students finish the course'],
        'end' => ['সবার ভর্তি ও অর্ডার বাতিল হবে', 'All enrolments and orders are cancelled'],
    ];
@endphp
@extends('site.website.layout', ['heading' => AdminLanguage::pick(...$heading)])

@section('path')
    <div class="breadcrumb-item"><a href="{{ route('admin.website.closings') }}">{{ AdminLanguage::pick('বাতিল ও বন্ধ', 'Cancelled & closed') }}</a></div>
@endsection

@section('main-content')
    <form method="POST" action="{{ route('admin.website.closings.store', [$kind, $id]) }}" class="site-overview site-closing"
        onsubmit="return confirm(@js(AdminLanguage::pick(...$heading).': '.$title.'?'))">
        @csrf
        <h2>{{ $title }}</h2>
        <p>{{ AdminLanguage::pick(...$effect) }}</p>
        @if (in_array($kind, ['batch', 'course', 'teacher'], true))
            <p><b>{{ AdminLanguage::pick("এখন শিক্ষার্থী: $count জন", "Students now: $count") }}</b></p>
        @endif

        @if ($choices)
            <fieldset>
                <legend>{{ AdminLanguage::pick('শিক্ষার্থীদের কী হবে?', 'What happens to the students?') }}</legend>
                @foreach ($choices as $choice)
                    @php($isOff = $choice === 'move' && $targets->isEmpty())
                    <label><input type="radio" name="choice" value="{{ $choice }}" required @checked(old('choice') === $choice) @disabled($isOff)> {{ AdminLanguage::pick(...$options[$choice]) }}
                        @if ($isOff)<small>{{ AdminLanguage::pick('(এত আসন খালি আছে এমন অন্য ব্যাচ নেই)', '(no other batch has enough free seats)') }}</small>@endif
                    </label>
                    @if ($choice === 'move' && ! $isOff)
                        <select name="target" class="form-control" aria-label="{{ AdminLanguage::pick('নতুন ব্যাচ', 'New batch') }}">
                            @foreach ($targets as $target)
                                <option value="{{ $target->id }}" @selected((int) old('target') === $target->id)>{{ $target->name }} ({{ AdminLanguage::pick(...App\Site\Batch::MODES[$target->mode]) }}){{ $target->starts_on ? ' · '.AdminLanguage::pick(...array_values(App\Site\Batch::dateText($target->starts_on))) : '' }}</option>
                            @endforeach
                        </select>
                    @endif
                @endforeach
                @error('choice')<small class="site-problem">{{ $message }}</small>@enderror
                @error('target')<small class="site-problem">{{ $message }}</small>@enderror
            </fieldset>
        @endif

        <label for="reason"><b>{{ AdminLanguage::pick('কারণ', 'Reason') }}</b>
            <small>{{ in_array($kind, ['batch', 'course'], true) ? AdminLanguage::pick('শিক্ষক এটি দেখবেন', 'The teacher sees it') : AdminLanguage::pick('শুধু অ্যাডমিন দেখবেন', 'Only admins see it') }}</small></label>
        <textarea id="reason" name="reason" class="form-control" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea>
        @error('reason')<small class="site-problem">{{ $message }}</small>@enderror
        <div class="site-actions">
            <button class="site-button main">{{ AdminLanguage::pick(...$heading) }}</button>
            <a class="site-button" href="{{ url()->previous() }}">{{ AdminLanguage::pick('ফিরে যান', 'Back') }}</a>
        </div>
    </form>
@endsection
