@use('App\Site\AdminLanguage')
@use('App\Site\MessageController')
@use('App\Site\MessageInbox')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('মেসেজ', 'Messages')])

@section('main-content')
    @include('site.website.message-tabs')
    @include('site.website.message-warnings')

    @forelse ($replies as $reply)
        <a href="{{ route('admin.website.messages.show', [$reply->kind, $reply->message_id, ...($reply->isOpen() ? ['reply' => $reply->id] : [])]) }}" class="site-mail">
            <span class="site-mail-who">
                <b>{{ $reply->person }}</b>
                <small>{{ $reply->email }}</small>
            </span>
            <span class="site-mail-text">
                <b>{{ $reply->subject ?: AdminLanguage::pick('(বিষয় নেই)', '(no subject)') }}</b>
                <small>{{ Str::limit(Str::squish($reply->body), 160) }}</small>
            </span>
            <span class="site-mail-end">
                <small>{{ MessageInbox::time($reply->sent_at ?? $reply->send_at ?? $reply->updated_at) }}</small>
                <span>
                    @if ($reply->files)
                        <i class="fa-solid fa-paperclip" title="{{ count($reply->files) }}"></i>
                    @endif
                    <i class="site-order-status plain">{{ $reply->sender_name }}</i>
                    <i class="site-order-status {{ $reply->status }}">{{ AdminLanguage::pick(...MessageController::STATUS_NAMES[$reply->status]) }}</i>
                </span>
            </span>
        </a>
    @empty
        <p class="site-nothing">{{ AdminLanguage::pick('এখানে কিছু নেই।', 'Nothing here.') }}</p>
    @endforelse

    @if ($replies->hasPages())
        <nav class="site-tabs" aria-label="{{ AdminLanguage::pick('পেজ', 'Pages') }}">
            @foreach (App\Site\OrderController::pageNumbers($replies->currentPage(), $replies->lastPage()) as $number)
                @if ($number === null)
                    <span>…</span>
                @else
                    <a href="{{ $replies->url($number) }}" @if ($number === $replies->currentPage()) class="active" aria-current="page" @endif>{{ $number }}</a>
                @endif
            @endforeach
        </nav>
    @endif
@endsection
