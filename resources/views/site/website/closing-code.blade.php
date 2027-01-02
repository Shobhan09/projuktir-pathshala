{{-- The code in the email of the admin, before the page that asks why: app/Site/ClosingCode.php --}}
@use('App\Site\AdminLanguage')
@extends('site.website.layout', ['heading' => AdminLanguage::pick(...App\Site\Closing::ACTIONS[$kind])])

@section('path')
    <div class="breadcrumb-item"><a href="{{ route('admin.website.closings', ['group' => $group]) }}">{{ AdminLanguage::pick('বাতিল ও বন্ধ', 'Cancelled & closed') }}</a></div>
@endsection

@section('main-content')
    <section class="site-overview site-closing">
        <h2>{{ $title }}</h2>
        @if ($isSent)
            <p>{{ AdminLanguage::pick("আপনার ইমেইল $email-এ ৬ সংখ্যার একটি কোড পাঠানো হয়েছে। কোডটি ১০ মিনিট চলবে। না পেলে Spam ফোল্ডার দেখুন।", "A code of 6 digits is in your email $email. It works for 10 minutes. Not there? Look in the spam folder.") }}</p>
            <form method="POST" action="{{ route('admin.website.closings.check', [$kind, $id]) }}">
                @csrf
                @method('PUT')
                <label for="code"><b>{{ AdminLanguage::pick('কোড', 'Code') }}</b></label>
                <input id="code" name="code" class="form-control site-code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9০-৯]{6}" maxlength="6" required autofocus>
                @error('code')<small class="site-problem">{{ $message }}</small>@enderror
                <div class="site-actions">
                    <button class="site-button main">{{ AdminLanguage::pick('এগিয়ে যান', 'Go on') }}</button>
                    <button class="site-button" form="send-code">{{ AdminLanguage::pick('নতুন কোড পাঠান', 'Send a new code') }}</button>
                    <a class="site-button" href="{{ route('admin.website.closings', ['group' => $group]) }}">{{ AdminLanguage::pick('থাক, করব না', 'Cancel') }}</a>
                </div>
            </form>
        @else
            <p>{{ AdminLanguage::pick("নিরাপত্তার জন্য আগে আপনার ইমেইল $email-এ একটি কোড যাবে। কোড মিললে কারণ লেখার পেজ আসবে।", "To be safe, a code goes to your email $email first. After the code you write the reason.") }}</p>
            @error('code')<small class="site-problem">{{ $message }}</small>@enderror
            <div class="site-actions">
                <button class="site-button main" form="send-code">{{ AdminLanguage::pick('কোড পাঠান', 'Send the code') }}</button>
                <a class="site-button" href="{{ route('admin.website.closings', ['group' => $group]) }}">{{ AdminLanguage::pick('থাক, করব না', 'Cancel') }}</a>
            </div>
        @endif
        <form id="send-code" method="POST" action="{{ route('admin.website.closings.send', [$kind, $id]) }}">@csrf</form>
    </section>
@endsection
