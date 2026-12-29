@use('App\Site\AdminLanguage')
@use('App\Site\MessageInbox')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('মেসেজ', 'Messages')])

@section('main-content')
    @include('site.website.message-tabs')

    <form method="GET" action="{{ route('admin.website.messages') }}" class="site-top site-order-search" role="search">
        <label class="site-find">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" name="search" value="{{ $search }}" maxlength="100"
                placeholder="{{ AdminLanguage::pick('নাম, ফোন, ইমেইল বা মেসেজ', 'Name, phone, email or message') }}"
                aria-label="{{ AdminLanguage::pick('মেসেজ খুঁজুন', 'Search messages') }}">
        </label>
        @foreach (Arr::except($choice, 'search') as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <button class="site-button main">{{ AdminLanguage::pick('খুঁজুন', 'Search') }}</button>
        @if ($search !== '')
            <a href="{{ route('admin.website.messages', Arr::except($choice, 'search')) }}" class="site-button">{{ AdminLanguage::pick('মুছুন', 'Clear') }}</a>
        @endif
    </form>

    <div class="site-order-bar">
        <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('ফর্ম', 'Form') }}">
            @foreach (['' => ['সব', 'All']] + MessageInbox::KINDS as $id => $name)
                @php($count = $unread[$id ?: 'all'] ?? 0)
                <a href="{{ route('admin.website.messages', array_filter(['kind' => $id] + $choice)) }}" @if ($id === $kind) class="active" aria-current="page" @endif>{{ AdminLanguage::pick(...$name) }}@if ($count) <small title="{{ AdminLanguage::pick('পড়া হয়নি', 'Not read') }}">{{ $count }}</small>@endif</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.website.messages') }}" class="site-order-choice">
            @foreach (Arr::only($choice, ['kind', 'search']) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label>
                <input type="checkbox" name="unread" value="1" onchange="this.form.submit()" @checked(isset($choice['unread']))>
                {{ AdminLanguage::pick('শুধু না পড়া', 'Only unread') }}
            </label>
            <label>
                {{ AdminLanguage::pick('প্রতি পেজে', 'Per page') }}
                <select name="limit" onchange="this.form.submit()">
                    @foreach (App\Site\MessageController::PAGE_SIZES as $size)
                        <option value="{{ $size }}" @selected($size === $limit)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button class="site-button small">OK</button></noscript>
        </form>
    </div>

    @forelse ($items as $item)
        @php($state = $states["{$item['kind']} {$item['id']}"] ?? null)
        <a href="{{ route('admin.website.messages.show', [$item['kind'], $item['id']]) }}" class="site-mail {{ $item['isRead'] ? '' : 'is-new' }}">
            <span class="site-mail-who">
                <b>{{ $item['name'] }}</b>
                <small>{{ $item['email'] && $item['email'] !== $item['name'] ? $item['email'] : $item['phone'] }}</small>
            </span>
            <span class="site-mail-text">
                <b>{{ $item['subject'] }}</b>
                <small>{{ Str::limit(Str::squish($item['message']), 160) }}</small>
            </span>
            <span class="site-mail-end">
                <small>{{ MessageInbox::time($item['time']) }}</small>
                <span>
                    <i class="site-order-status plain">{{ AdminLanguage::pick(...MessageInbox::KINDS[$item['kind']]) }}</i>
                    @if (! $item['isRead'])
                        <i class="site-order-status new">{{ AdminLanguage::pick('নতুন', 'New') }}</i>
                    @endif
                    @if ($state)
                        <i class="site-order-status {{ $state }}">{{ $state === 'sent' ? AdminLanguage::pick('উত্তর দেওয়া', 'Replied') : AdminLanguage::pick(...App\Site\MessageController::STATUS_NAMES[$state]) }}</i>
                    @endif
                </span>
            </span>
        </a>
    @empty
        <p class="site-nothing">{{ $choice === [] ? AdminLanguage::pick('এখনো কোনো মেসেজ আসেনি।', 'No messages yet.') : AdminLanguage::pick('কোনো মেসেজ পাওয়া যায়নি।', 'No message was found.') }}</p>
    @endforelse

    @if ($items !== [])
        <div class="site-order-bar">
            <p class="site-order-count">
                @php($last = $first + count($items) - 1)
                {{ AdminLanguage::pick("মোট {$total}টির মধ্যে {$first}–{$last}", "Showing {$first}–{$last} of {$total}") }}
            </p>
            @if ($pages > 1)
                <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('পেজ', 'Pages') }}">
                    @foreach ($numbers as $number)
                        @if ($number === null)
                            <span>…</span>
                        @else
                            <a href="{{ route('admin.website.messages', [...$choice, 'page' => $number]) }}" @if ($number === $page) class="active" aria-current="page" @endif>{{ $number }}</a>
                        @endif
                    @endforeach
                </nav>
            @endif
        </div>
    @endif
@endsection
