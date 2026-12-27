{{-- "Back" on every page of the admin area: app/Site/AddBackButton.php --}}
@use('App\Site\AdminLanguage')
<a href="{{ route('admin.dashboard') }}" class="site-back" data-site-back>
    <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ AdminLanguage::pick('পেছনে', 'Back') }}
</a>
<style>
    .site-back {
        display: inline-flex;
        flex: none;
        align-items: center;
        gap: 8px;
        margin-right: 16px;
        padding: 8px 16px;
        border-radius: 50px;
        font-size: 14px;
        font-weight: 600;
        line-height: 1.4;
        color: #1d1d1f;
        background: #e8e8ed;
        transition: background .2s;
    }

    .site-back:hover {
        color: #1d1d1f;
        background: #dcdce2;
        text-decoration: none;
    }

    .site-back:focus-visible {
        outline: 3px solid #6777ef;
        outline-offset: 2px;
    }

    @media print {
        .site-back {
            display: none;
        }
    }
</style>
<script src="{{ asset('assets/site/back.js') }}?v={{ filemtime(public_path('assets/site/back.js')) }}" defer></script>
