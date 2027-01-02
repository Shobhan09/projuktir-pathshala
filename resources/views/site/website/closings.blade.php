{{-- app/Site/ClosingController.php --}}
@use('App\Site\AdminLanguage')
@use('App\Site\Closing')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('বাতিল ও বন্ধ', 'Cancelled & closed')])

@section('main-content')
    <p class="site-note mb-3">{{ AdminLanguage::pick(
        'যা বাতিল বা বন্ধ করা হয়েছে, কারণ আর কে করেছে সহ। সব আবার চালু করা যায়। ব্যাচ ও কোর্স বাতিল করা যায় "ব্যাচ" এবং "ভর্তি ও ক্লাস" পেজ থেকে। টাকা ফেরত আপনাকেই দিতে হবে।',
        'What was cancelled or closed, with the reason and who did it. Everything can be opened again. Batches and courses are cancelled on the pages "Batches" and "Admission & classes". Money is not given back by itself.',
    ) }}</p>

    <form method="GET" class="site-overview-find" role="search">
        <input type="search" name="find" value="{{ $find }}" class="form-control" maxlength="100" minlength="2"
            placeholder="{{ AdminLanguage::pick('রোল, নাম, ফোন বা ইমেইল', 'Roll, name, phone or email') }}" aria-label="{{ AdminLanguage::pick('যার আইডি বন্ধ করবেন', 'Whose id to close') }}">
        <button class="site-button">{{ AdminLanguage::pick('আইডি খুঁজুন', 'Find an id') }}</button>
    </form>
    @if ($people !== null)
        <section class="site-overview" data-people>
            @forelse ($people as $person)
                <article>
                    <div><b>{{ $person->name }}</b><small>{{ $person->role === 'student' ? AdminLanguage::pick('শিক্ষার্থী', 'Student') : AdminLanguage::pick('শিক্ষক', 'Teacher') }}{{ isset($rolls[$person->id]) ? ' · '.$rolls[$person->id] : '' }}</small></div>
                    <div><small>{{ implode(' · ', array_filter([$person->phone, $person->email])) }}</small></div>
                    <div class="site-actions"><a class="site-button small" href="{{ route('admin.website.closings.create', [$person->role === 'student' ? 'student' : 'teacher', $person->id]) }}">{{ AdminLanguage::pick('আইডি বন্ধ', 'Close id') }}</a></div>
                </article>
            @empty
                <p class="site-nothing">{{ AdminLanguage::pick('কাউকে পাওয়া যায়নি।', 'Nobody found.') }}</p>
            @endforelse
        </section>
    @endif

    <nav class="site-tabs">
        <a href="{{ route('admin.website.closings') }}" @if (! $isPast) class="active" aria-current="page" @endif>{{ AdminLanguage::pick('এখন বন্ধ', 'Closed now') }} <small>{{ $count }}</small></a>
        <a href="{{ route('admin.website.closings', ['show' => 'past']) }}" @if ($isPast) class="active" aria-current="page" @endif>{{ AdminLanguage::pick('আবার চালু হয়েছে', 'Opened again') }}</a>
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
@endsection
