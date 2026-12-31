@use('App\Site\AdminLanguage')
@php([$start, $end, $time] = [App\Site\Batch::dateText($batch->starts_on), App\Site\Batch::dateText($batch->ends_on), $batch->time()])
<b>{{ AdminLanguage::pick(...App\Site\Batch::MODES[$batch->mode]) }}</b>
<small>{{ $start ? AdminLanguage::pick($start['bn'], $start['en']).($end ? ' – '.AdminLanguage::pick($end['bn'], $end['en']) : '') : AdminLanguage::pick('তারিখ দেওয়া হয়নি', 'No dates yet') }}</small>
@if ($batch->admission_ends_on)
    @php($last = App\Site\Batch::dateText($batch->admission_ends_on))
    <small>{{ AdminLanguage::pick('ভর্তির শেষ দিন', 'Admission until') }}: {{ AdminLanguage::pick($last['bn'], $last['en']) }}</small>
@endif
@if ($time)
    <small>{{ AdminLanguage::pick($time['bn'], $time['en']) }}</small>
@endif
@foreach (App\Site\Batch::supportTexts($batch->support) as $text)
    <small>{{ AdminLanguage::pick('সাপোর্ট', 'Support') }}: {{ AdminLanguage::pick($text['bn'], $text['en']) }}</small>
@endforeach
