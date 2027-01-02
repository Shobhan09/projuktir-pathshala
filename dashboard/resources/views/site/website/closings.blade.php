{{-- app/Site/ClosingController.php --}}
@use('App\Site\AdminLanguage')
@use('App\Site\Closing')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('বাতিল ও বন্ধ', 'Cancelled & closed')])

@section('main-content')
    <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('কার', 'Whose') }}">
        @foreach (Closing::GROUPS as $id => [$bn, $en])
            <a href="{{ route('admin.website.closings', ['group' => $id]) }}" @if ($id === $group) class="active" aria-current="page" @endif>{{ AdminLanguage::pick($bn, $en) }} <small>{{ $counts[$id] ?? 0 }}</small></a>
        @endforeach
    </nav>
    <p class="site-note mb-3">{{ AdminLanguage::pick(
        'বন্ধ করার আগে আপনার ইমেইলে একটি কোড যাবে, তারপর কারণ লিখবেন। আপনি আর সংশ্লিষ্ট ব্যক্তি দুজনেই ইমেইল পাবেন। সব আবার চালু করা যায়। টাকা ফেরত আপনাকেই দিতে হবে।',
        'Before closing, a code goes to your email, then you write the reason. You and the person both get an email. Everything can be opened again. Money is not given back by itself.',
    ) }}</p>

    @if ($people === null)
        <p>{{ AdminLanguage::pick('কোর্স বাতিল করুন', 'Cancel a course on') }} <a href="{{ route('admin.website.overview') }}">{{ AdminLanguage::pick('ভর্তি ও ক্লাস', 'Admission & classes') }}</a> {{ AdminLanguage::pick('পেজ থেকে, আর ব্যাচ বাতিল করুন', 'and a batch on') }} <a href="{{ route('admin.website.batches') }}">{{ AdminLanguage::pick('ব্যাচ', 'Batches') }}</a> {{ AdminLanguage::pick('পেজে সেই ব্যাচের "শিক্ষার্থী" থেকে।', 'under "Students" of that batch.') }}</p>
    @endif
    <nav class="site-tabs">
        <a href="{{ route('admin.website.closings', ['group' => $group]) }}" @if (! $isPast) class="active" aria-current="page" @endif>{{ AdminLanguage::pick('এখন বন্ধ', 'Closed now') }}</a>
        <a href="{{ route('admin.website.closings', ['group' => $group, 'show' => 'past']) }}" @if ($isPast) class="active" aria-current="page" @endif>{{ AdminLanguage::pick('আবার চালু হয়েছে', 'Opened again') }}</a>
    </nav>
    @forelse ($closings as $closing)
        <section class="site-overview" data-closing="{{ $closing->id }}">
            <article style="border-top: 0">
                <div><b>{{ $closing->title }}</b><small>{{ AdminLanguage::pick(...Closing::KINDS[$closing->kind]) }}</small></div>
                <div>
                    <span>{{ $closing->reason }}</span>
                    <small style="display: block">{{ $closing->closed_by }} · {{ $closing->created_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</small>
                    @if ($closing->reopened_at)
                        <small style="display: block">{{ AdminLanguage::pick('আবার চালু', 'Opened again') }}: {{ $closing->reopened_by }} · {{ $closing->reopened_at->timezone(config('website.timezone'))->format('j M Y, g:i A') }}</small>
                    @endif
                </div>
                <div class="site-actions">
                    @if ($closing->active_key)
                        <form method="POST" action="{{ route('admin.website.closings.reopen', $closing) }}" onsubmit="return confirm(@js(AdminLanguage::pick('আবার চালু করবেন?', 'Open it again?')))">
                            @csrf
                            @method('PUT')
                            <button class="site-button small main">{{ AdminLanguage::pick('আবার চালু', 'Open again') }}</button>
                        </form>
                    @endif
                </div>
            </article>
        </section>
    @empty
        <p class="site-nothing">{{ AdminLanguage::pick('এখানে কিছু নেই।', 'Nothing here.') }}</p>
    @endforelse
    {{ $closings->links() }}
    @if ($people !== null && ! $isPast)
        <section class="site-overview" data-people>
            <h2>{{ $group === 'students' ? AdminLanguage::pick('শিক্ষার্থীর আইডি বন্ধ করুন', 'Close the id of a student') : AdminLanguage::pick('শিক্ষকের আইডি বন্ধ করুন', 'Close the id of a teacher') }}</h2>
            <form method="GET" class="site-overview-find" role="search">
                <input type="search" name="find" value="{{ $find }}" class="form-control" maxlength="100"
                    placeholder="{{ $group === 'students' ? AdminLanguage::pick('রোল, নাম, ফোন বা ইমেইল', 'Roll, name, phone or email') : AdminLanguage::pick('নাম, ফোন বা ইমেইল', 'Name, phone or email') }}" aria-label="{{ AdminLanguage::pick('খুঁজুন', 'Search') }}">
                <button class="site-button">{{ AdminLanguage::pick('খুঁজুন', 'Search') }}</button>
            </form>
            @forelse ($people as $person)
                <article>
                    <div><b>{{ $person->name }}</b><small>{{ $rolls[$person->id] ?? '' }}</small></div>
                    <div><small>{{ implode(' · ', array_filter([$person->phone, $person->email])) }}</small></div>
                    <div class="site-actions"><a class="site-button small" href="{{ route('admin.website.closings.create', [$group === 'students' ? 'student' : 'teacher', $person->id]) }}">{{ AdminLanguage::pick('আইডি বন্ধ', 'Close id') }}</a></div>
                </article>
            @empty
                <p class="site-nothing">{{ AdminLanguage::pick('কাউকে পাওয়া যায়নি।', 'Nobody found.') }}</p>
            @endforelse
        </section>
    @endif
@endsection
