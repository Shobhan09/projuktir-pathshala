@use('App\Site\AdminLanguage')
@extends('site.website.layout', ['heading' => AdminLanguage::pick('ইনস্ট্রাক্টরের আবেদন ফর্ম', 'Instructor application form')])

@section('path')
    <div class="breadcrumb-item"><a href="{{ route('admin.instructors.pending') }}">{{ AdminLanguage::pick('অপেক্ষমাণ ইনস্ট্রাক্টর', 'Pending instructors') }}</a></div>
@endsection

@section('main-content')
    <form method="POST" action="{{ route('admin.instructor-form.update') }}" class="card">
        @csrf
        @method('PUT')
        <div class="card-body">
            <p class="site-note">{{ AdminLanguage::pick(
                'নতুন ইনস্ট্রাক্টর ইমেইল নিশ্চিত করার পর ড্যাশবোর্ডে এই ফর্মটি পান। আপনি অনুমোদন দিলে তাঁর ড্যাশবোর্ড খোলে।',
                'A new instructor finds this form in the dashboard after confirming the email address. The dashboard opens when you approve.',
            ) }}</p>
            <div class="form-group">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="isOn" name="isOn" value="1" @checked(old('_token') ? old('isOn') : $settings['isOn'])>
                    <label class="custom-control-label" for="isOn">{{ AdminLanguage::pick('ফর্ম চালু', 'Form is on') }}</label>
                </div>
                <small class="form-text text-muted">{{ AdminLanguage::pick('বন্ধ থাকলে শুধু "আবেদন যাচাই হচ্ছে" নোটিশ দেখাবে।', 'When it is off there is only the notice "under review".') }}</small>
            </div>
            <div class="form-group mb-0">
                <label for="documents">{{ AdminLanguage::pick('যে ডকুমেন্টগুলো লাগবে', 'Required documents') }}</label>
                <textarea id="documents" name="documents" class="form-control" rows="6" style="height: 150px !important;" maxlength="1000">{{ old('documents', implode("\n", $settings['documents'])) }}</textarea>
                <small class="form-text text-muted">{{ AdminLanguage::pick(
                    "প্রতি লাইনে একটি নাম, সর্বোচ্চ {$most}টি। পুরো নাম ও NID নম্বর ফর্মে সব সময় থাকে।",
                    "One name on each line, at most $most. The full name and NID number are always in the form.",
                ) }}</small>
                @error('documents')<small class="site-problem">{{ $message }}</small>@enderror
            </div>
        </div>
        <div class="card-footer site-form-end">
            <a href="{{ route('admin.instructors.pending') }}" class="site-button">{{ AdminLanguage::pick('ফিরে যান', 'Back') }}</a>
            <button type="submit" class="site-button main">{{ AdminLanguage::pick('সেভ করুন', 'Save') }}</button>
        </div>
    </form>
@endsection
