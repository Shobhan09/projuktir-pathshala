@use('App\Site\AdminLanguage')
@use('App\Site\Batch')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('ব্যাচ', 'Batches')])

@section('main-content')
    <div class="site-top">
        <form method="GET" action="{{ route('admin.website.batches') }}" class="site-top site-order-search site-batch-search" role="search">
            <label class="site-find">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="search" value="{{ $search }}" maxlength="100"
                    placeholder="{{ AdminLanguage::pick('ব্যাচ নম্বর বা কোর্স', 'Batch number or course') }}"
                    aria-label="{{ AdminLanguage::pick('ব্যাচ খুঁজুন', 'Search batches') }}">
            </label>
            <button class="site-button">{{ AdminLanguage::pick('খুঁজুন', 'Search') }}</button>
        </form>
        <a href="{{ config('website.url') }}/batches" target="_blank" class="site-button"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> {{ AdminLanguage::pick('ওয়েবসাইটে দেখুন', 'See on the website') }}</a>
        <a href="{{ route('admin.website.batches.students') }}" class="site-button"><i class="fa-solid fa-user-graduate"></i> {{ AdminLanguage::pick('শিক্ষার্থী ও রোল', 'Students and rolls') }}</a>
        @if ($canAdd)
            <a href="{{ route('admin.website.batches.create') }}" class="site-button main"><i class="fa-solid fa-plus"></i> {{ AdminLanguage::pick('নতুন ব্যাচ', 'New batch') }}</a>
        @endif
    </div>

    @error('code')
        <p class="site-batch-note wrong" role="alert">{{ $message }}</p>
    @enderror
    @if ($without)
        <p class="site-batch-note">
            {{ AdminLanguage::pick("{$without} জন শিক্ষার্থীর এখনো ব্যাচ নেই।", $without === 1 ? '1 student has no batch yet.' : "$without students have no batch yet.") }}
            <a href="{{ route('admin.website.batches.students', ['only' => 'none']) }}">{{ AdminLanguage::pick('ব্যাচ দিন', 'Give a batch') }}</a>
        </p>
    @endif

    @if ($closed->isNotEmpty())
        <details class="site-batch-codes" data-closed @if ($all === 0 && $search === '') open @endif>
            <summary>{{ AdminLanguage::pick('ভর্তি বন্ধ আছে যে কোর্সে', 'Courses without an open admission') }} <small>{{ $closed->count() }}</small></summary>
            <p class="site-note">{{ AdminLanguage::pick(
                'অনলাইন ও অফলাইন কোর্সে ভর্তি খোলা ব্যাচ না থাকলে ওয়েবসাইটে কেউ ভর্তি হতে পারে না।',
                'Nobody can enrol in an online or offline course on the website while it has no batch with an open admission.',
            ) }}</p>
            @foreach ($closed as $id => $title)
                <form method="GET" action="{{ route('admin.website.batches.create') }}">
                    <input type="hidden" name="course" value="{{ $id }}">
                    <label>{{ $title }}</label>
                    <button class="site-button small main">{{ AdminLanguage::pick('ভর্তি খুলুন', 'Open admission') }}</button>
                </form>
            @endforeach
        </details>
    @endif

    @if ($series->isNotEmpty())
        <details class="site-batch-codes" @if ($errors->has('code')) open @endif>
            <summary>{{ AdminLanguage::pick('ক্যাটাগরির ব্যাচ কোড', 'Batch codes of the categories') }} <small>{{ $series->count() }}</small></summary>
            <p class="site-note">{{ AdminLanguage::pick(
                'এক ক্যাটাগরির সব কোর্সের ব্যাচ একসাথে গোনা হয়, শিক্ষক আলাদা হলেও। তাই একই নম্বর দুইবার হয় না। কোড বদলালে শুধু পরের ব্যাচগুলোর নাম বদলাবে।',
                'The batches of all courses of a category count together, also of different teachers. So no number is there twice. A new code is only for the next batches.',
            ) }}</p>
            @foreach ($series as $id => $one)
                <form method="POST" action="{{ route('admin.website.batches.code', $id) }}">
                    @csrf
                    @method('PUT')
                    <label for="code_{{ $id }}">{{ $one['title'] }} <small>{{ AdminLanguage::pick('পরের ব্যাচ', 'Next batch') }}: {{ $one['next'] }}</small></label>
                    <input id="code_{{ $id }}" name="code" value="{{ $one['code'] }}" maxlength="8" class="form-control" autocomplete="off" required>
                    <button class="site-button small">{{ AdminLanguage::pick('সেভ করুন', 'Save') }}</button>
                </form>
            @endforeach
        </details>
    @endif

    <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('ব্যাচের অবস্থা', 'State of the batches') }}">
        @foreach (['all' => ['সব', 'All']] + Batch::STATES as $id => $name)
            <a href="{{ route('admin.website.batches', array_filter(['state' => $id, 'search' => $search])) }}" @if ($id === $state) class="active" aria-current="page" @endif>{{ AdminLanguage::pick(...$name) }} <small>{{ $id === 'all' ? $all : $counts[$id] ?? 0 }}</small></a>
        @endforeach
    </nav>

    @forelse ($batches as $batch)
        <article class="site-order site-batch">
            <div>
                <a href="{{ route('admin.website.batches.show', $batch) }}" class="site-batch-name">{{ $batch->name }}</a>
                @include('site.website.batch-state')
                <small>{{ $batch->course->title }}</small>
            </div>
            <div>@include('site.website.batch-times')</div>
            <div>
                <b>{{ $batch->taken }}{{ $batch->seats ? ' / '.$batch->seats : '' }}</b>
                <small>{{ $batch->seats ? AdminLanguage::pick('আসন ভর্তি', 'seats taken') : AdminLanguage::pick('শিক্ষার্থী', 'students') }}</small>
            </div>
            <div class="site-actions">
                <a href="{{ route('admin.website.batches.show', $batch) }}" class="site-button small">{{ AdminLanguage::pick('শিক্ষার্থী', 'Students') }}</a>
                @unless (in_array($batch->state(), ['draft', 'upcoming'], true))
                    <a href="{{ route('admin.website.batches.create', ['course' => $batch->course_id, 'after' => $batch->id]) }}" class="site-button small">{{ AdminLanguage::pick('পরের ব্যাচ', 'Next batch') }}</a>
                @endunless
                @php($text = AdminLanguage::pick('এডিট', 'Edit').': '.$batch->name)
                <a href="{{ route('admin.website.batches.edit', $batch) }}" class="site-button small icon edit" title="{{ $text }}" aria-label="{{ $text }}"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
                @foreach (array_intersect_key(['open' => AdminLanguage::pick('ভর্তি আবার খুলুন', 'Open admission again'), 'resume' => AdminLanguage::pick('আবার চালু করুন', 'Undo finish')], $batch->actions()) as $action => $text)
                    <form method="POST" action="{{ route('admin.website.batches.take-back', [$batch, $action]) }}" style="display:inline;">
                        @csrf
                        @method('PUT')
                        <button type="submit" class="site-button small">{{ $text }}</button>
                    </form>
                @endforeach
                @if ($batch->canDelete())
                    @php($delText = AdminLanguage::pick('মুছুন', 'Delete').': '.$batch->name)
                    <form method="POST" action="{{ route('admin.website.batches.destroy', $batch) }}" style="display:inline;"
                        onsubmit="return confirm('{{ AdminLanguage::pick($batch->name.' ব্যাচটি মুছবেন?', 'Delete batch '.$batch->name.'?') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="site-button small icon" title="{{ $delText }}" aria-label="{{ $delText }}" style="color:#c9252d;"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <p class="site-nothing">{{ AdminLanguage::pick('এখানে কোনো ব্যাচ নেই।', 'No batches here.') }}</p>
    @endforelse
@endsection
