<?php

/* The website (Next.js) that this dashboard changes: app/Site/WebsiteController.php */
return [
    'url' => rtrim(env('WEBSITE_URL', ''), '/'), // for example https://projuktirpathshala.com
    'key' => env('WEBSITE_KEY', ''), // the same as DASHBOARD_KEY of our API

    // Who gets the answers to the emails of the dashboard: they come from an address nobody reads
    'reply_to' => env('WEBSITE_REPLY_TO', ''),

    // The office: gets an email whenever somebody signs up or in (app/Site/OfficeNotice.php)
    'office_email' => env('WEBSITE_OFFICE_EMAIL', ''),

    // Who gets the messages of the contact page. It has a value here, so they are not lost when the .env has none
    'contact_email' => env('WEBSITE_CONTACT_EMAIL') ?: 'info@projuktirpathshalabd.com',

    // In the emails: how to reach us. The number is also the one of WhatsApp
    'phone' => '01733-662435',
    'address' => ['en' => "Sector 06, Uttara, Dhaka\u{00A0}1230", 'bn' => "সেক্টর ০৬, উত্তরা, ঢাকা\u{00A0}১২৩০"],

    'timezone' => 'Asia/Dhaka', // of the times that are typed in the dashboard
];
