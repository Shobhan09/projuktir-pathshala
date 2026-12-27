{{-- The look of all emails: app/Site/SiteMail.php has the texts. Programs for email know only tables and
     inline styles, so there is no CSS file. The three colors under the header are the ones of the logo.
     The pictures are on the website: client/public/images/email --}}
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $texts['subject'] }}</title>
    <style>
        @media (max-width: 520px) {
            .page { padding: 0 !important; }
            .card { border-radius: 0 !important; }
            .space { padding-left: 22px !important; padding-right: 22px !important; }
            .title { font-size: 26px !important; }
            .label { padding-left: 14px !important; font-size: 14px !important; }
            .value { padding-left: 0 !important; padding-right: 14px !important; font-size: 14px !important; }
            .step { padding-left: 4px !important; padding-right: 4px !important; font-size: 13px !important; }
            .way { display: block !important; width: auto !important; padding: 0 0 22px !important; }
            .way-last { padding-bottom: 0 !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#e9f0f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Hind Siliguri','Noto Sans Bengali',Arial,sans-serif;color:#2a3448;">
{{-- The line after the subject in the inbox --}}
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $texts['text'] }}</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#e9f0f9">
    <tr>
        <td class="page" align="center" style="padding:40px 16px;">
            <table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px;background:#ffffff;border-radius:20px;overflow:hidden;">
                <tr>
                    <td class="space" bgcolor="#0f5fb4" style="padding:32px 40px 36px;background:#0f5fb4;background-image:linear-gradient(135deg,#0a3f7a 0%,#0f5fb4 60%,#1672cf 100%);">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td bgcolor="#ffffff" style="padding:6px;background:#ffffff;border-radius:14px;">
                                    <a href="{{ $website }}"><img src="{{ $website }}/images/logo.png" width="60" height="60" alt="{{ config('mail.from.name') }}" style="display:block;border:0;color:#0a3f7a;font-size:10px;"></a>
                                </td>
                                <td style="padding-left:16px;font-size:17px;line-height:1.35;font-weight:600;color:#ffffff;">{{ config('mail.from.name') }}</td>
                            </tr>
                        </table>
                        <h1 class="title" style="margin:32px 0 0;font-size:30px;line-height:1.35;font-weight:700;color:#ffffff;">{{ $texts['subject'] }}</h1>
                    </td>
                </tr>
                <tr>
                    <td style="font-size:0;line-height:0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td width="33%" height="5" bgcolor="#0b1424" style="height:5px;">&nbsp;</td>
                                <td width="33%" height="5" bgcolor="#e3242b" style="height:5px;">&nbsp;</td>
                                <td width="34%" height="5" bgcolor="#1ba3e0" style="height:5px;">&nbsp;</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td class="space" align="center" style="padding:36px 48px 44px;font-size:16px;line-height:1.65;text-align:center;">
                        <img src="{{ $pictures }}/{{ $picture }}.png" width="270" height="171" alt="" style="display:block;margin:0 auto 24px;border:0;">
                        <p style="margin:0 0 10px;font-size:23px;line-height:1.4;color:#0b1424;">{{ $hello[0] }}<strong>{{ $hello[1] }}</strong>{{ $hello[2] }}</p>
                        <p style="margin:0 auto;max-width:420px;color:#4a566e;">{{ $texts['text'] }}</p>

                        <table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:26px auto 28px;">
                            <tr><td width="64" height="1" bgcolor="#cbd7e6" style="width:64px;height:1px;font-size:0;line-height:0;">&nbsp;</td></tr>
                        </table>

                        @if ($rows)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f4f8fd" style="margin:0 0 32px;background:#f4f8fd;border:1px solid #dfe8f4;border-radius:14px;font-size:15px;line-height:1.5;text-align:left;">
                                @foreach ($rows as $label => $value)
                                    <tr>
                                        <td class="label" style="padding:13px 12px 13px 22px;color:#64708a;white-space:nowrap;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #dfe8f4;' }}">{{ $label }}</td>
                                        <td class="value" align="right" style="padding:13px 22px 13px 8px;color:#0b1424;font-weight:600;text-align:right;word-break:break-word;{{ $loop->last ? '' : 'border-bottom:1px solid #dfe8f4;' }}">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if ($steps)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 32px;">
                                <tr>
                                    @foreach ($steps as $icon => $step)
                                        <td class="step" width="33%" align="center" style="padding:0 10px;font-size:14px;line-height:1.5;color:#2a3448;text-align:center;vertical-align:top;">
                                            <img src="{{ $pictures }}/step-{{ $icon }}.png" width="64" height="64" alt="" style="display:block;margin:0 auto 12px;border:0;">
                                            <span style="display:block;margin:0 0 2px;font-size:13px;font-weight:700;color:#0f5fb4;">{{ $texts['step'] }} {{ $number($loop->iteration) }}</span>
                                            {{ $step }}
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        @endif

                        <table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:0 auto;">
                            <tr>
                                <td bgcolor="#0f5fb4" style="border-radius:12px;background:#0f5fb4;">
                                    <a href="{{ $link }}" style="display:inline-block;padding:15px 38px;font-size:16px;font-weight:600;color:#ffffff;text-decoration:none;">{{ $texts['button'] }}</a>
                                </td>
                            </tr>
                        </table>

                        @isset($texts['note'])
                            <p style="margin:26px auto 0;max-width:420px;color:#64708a;font-size:13px;line-height:1.6;">{{ $texts['note'] }}</p>
                        @endisset
                    </td>
                </tr>
            </table>

            {{-- Three ways to reach us. The office knows them --}}
            @if ($ways)
                <table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px;margin-top:16px;background:#ffffff;border-radius:20px;">
                    <tr>
                        <td class="space" align="center" style="padding:36px 36px 38px;text-align:center;">
                            <h2 style="margin:0 0 6px;font-size:21px;line-height:1.4;font-weight:700;color:#0b1424;">{{ $texts['help'] }}</h2>
                            <p style="margin:0 0 28px;font-size:15px;line-height:1.6;color:#64708a;">{{ $texts['help-text'] }}</p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    @foreach ($ways as $icon => $way)
                                        <td class="way{{ $loop->last ? ' way-last' : '' }}" width="33%" align="center" style="padding:0 10px;font-size:14px;line-height:1.55;text-align:center;vertical-align:top;">
                                            <img src="{{ $pictures }}/{{ $icon }}.png" width="52" height="52" alt="" style="display:block;margin:0 auto 10px;border:0;">
                                            <strong style="display:block;color:#0b1424;font-size:15px;">{{ $way['title'] }}</strong>
                                            <a href="{{ $way['link'] }}" style="color:#0f5fb4;text-decoration:none;">{{ $way['text'] }}</a>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            @endif

            <table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" bgcolor="#0b1424" style="max-width:600px;margin-top:16px;background:#0b1424;border-radius:20px;">
                <tr>
                    <td class="space" align="center" style="padding:32px 36px 34px;font-size:13px;line-height:1.7;color:#a9b6cc;text-align:center;">
                        <p style="margin:0 0 20px;font-size:14px;">
                            @foreach ($pages as $page => $title)
                                <a href="{{ $website }}{{ $page }}" style="color:#ffffff;font-weight:600;text-decoration:none;white-space:nowrap;">{{ $title }}</a>@if (! $loop->last)<span style="color:#44536e;">&nbsp;&nbsp;&nbsp;|&nbsp;&nbsp; </span>@endif
                            @endforeach
                        </p>
                        @if ($social)
                            <table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:0 auto 22px;">
                                <tr>
                                    @foreach ($social as $name => ['icon' => $icon, 'link' => $address])
                                        <td style="padding:0 6px;"><a href="{{ $address }}"><img src="{{ $pictures }}/{{ $icon }}.png" width="36" height="36" alt="{{ $name }}" style="display:block;border:0;color:#ffffff;font-size:12px;"></a></td>
                                    @endforeach
                                </tr>
                            </table>
                        @endif
                        <p style="margin:0;color:#ffffff;font-size:15px;font-weight:600;">{{ config('mail.from.name') }}</p>
                        <p style="margin:2px 0 14px;">{{ $texts['about'] }}</p>
                        <p style="margin:0;">{{ $texts['sent-to'] }} <a href="mailto:{{ $sentTo }}" style="color:#d5deec;text-decoration:none;">{{ $sentTo }}</a><br>
                            &copy; {{ $number(now()->year) }} {{ config('mail.from.name') }} &middot; <a href="{{ $website }}" style="color:#d5deec;text-decoration:none;">{{ parse_url($website, PHP_URL_HOST) }}</a></p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
