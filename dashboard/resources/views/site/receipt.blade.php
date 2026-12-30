{{-- The receipt of one payment, to print or to save as a PDF: app/Site/StudentPaymentController.php --}}
@php($isPaid = $payment->status === App\Models\Payment::STATUS_COMPLETED)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $number }} | Projuktir Pathshala Institute</title>
    <style>
        @font-face { font-family: Taka; src: url("{{ asset('assets/site/fonts/ekush.woff2') }}") format("woff2"); font-weight: 400 700; unicode-range: U+9F3; } /* only ৳ */
        * { box-sizing: border-box; margin: 0; }
        body { background: #eef2f7; color: #0f172a; font: 15px/1.5 Taka, Inter, "Segoe UI", Arial, sans-serif; padding: 32px 16px; }
        .tools { max-width: 720px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .back-link { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 18px; font-weight: 600; text-decoration: none; }
        .back-link:hover { border-color: #0d5cb6; color: #0d5cb6; }
        button { background: #0d5cb6; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font: inherit; font-weight: 600; cursor: pointer; }
        .paper { max-width: 720px; margin: auto; background: #fff; border-radius: 12px; border-top: 6px solid #0d5cb6; padding: 40px; }
        header, .two { display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
        .brand { display: flex; align-items: center; gap: 14px; }
        .brand img { width: 64px; height: 64px; object-fit: contain; }
        .brand strong { font-size: 18px; display: block; }
        small, .label { color: #64748b; font-size: 13px; }
        h1 { font-size: 26px; }
        .state { display: inline-block; margin-top: 4px; padding: 3px 14px; border-radius: 99px; font-size: 13px; font-weight: 700; background: #dcfce7; color: #166534; }
        .state.back { background: #fee2e2; color: #991b1b; }
        .two { margin: 32px 0; padding: 20px 0; border: solid #e2e8f0; border-width: 1px 0; }
        .two > div { flex: 1 1 240px; }
        .two p { overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; color: #64748b; font-size: 13px; font-weight: 600; }
        th, td { padding: 12px 0; border-bottom: 1px solid #e2e8f0; }
        th:last-child, td:last-child { text-align: right; white-space: nowrap; padding-left: 16px; }
        .total td { border: 0; font-size: 19px; font-weight: 700; }
        footer { margin-top: 36px; text-align: center; }
        @media (max-width: 480px) { .paper { padding: 24px 20px; } }
        @media print {
            @page { margin: 14mm; }
            body { background: #fff; padding: 0; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .tools { display: none; }
            .paper { max-width: none; padding: 24px 0; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="tools"><a class="back-link" href="{{ route('student.payments') }}">&larr; Back</a><button type="button" onclick="window.print()">Print or save as PDF</button></div>
    <main class="paper">
        <header>
            <div class="brand">
                <img src="{{ asset('assets/site/brand/favicon.png') }}" alt="">
                <div>
                    <strong>Projuktir Pathshala Institute</strong>
                    <small>{{ config('website.address.en') }}<br>{{ config('website.phone') }}</small>
                </div>
            </div>
            <div>
                <h1>Receipt</h1>
                <span class="state {{ $isPaid ? '' : 'back' }}">{{ $isPaid ? 'Paid' : 'Refunded' }}</span>
            </div>
        </header>

        <div class="two">
            <div>
                <div class="label">Student</div>
                <p><strong>{{ $student->name }}</strong></p>
                @if ($roll)<p>Roll: {{ $roll }}</p>@endif
                <p>{{ $student->email }}</p>
                @if ($student->phone)<p>{{ $student->phone }}</p>@endif
            </div>
            <div>
                <div class="label">Payment</div>
                <p><strong>Order {{ $number }}</strong></p>
                <p>{{ $time }}</p>
                <p>Method: {{ $method }}</p>
                @if ($payment->transaction_id && $payment->transaction_id !== $number)<p>Transaction: {{ $payment->transaction_id }}</p>@endif
            </div>
        </div>

        <table>
            <thead><tr><th>Course</th><th>Amount</th></tr></thead>
            <tbody>
                <tr><td>{{ $payment->enrollment->course?->title ?? 'Course' }}</td><td>{{ $money($payment->amount + $payment->discount_amount) }}</td></tr>
                @if ($payment->discount_amount > 0)
                    <tr><td>Discount</td><td>-{{ $money($payment->discount_amount) }}</td></tr>
                @endif
                <tr class="total"><td>{{ $isPaid ? 'Total paid' : 'Refunded' }}</td><td>{{ $money($payment->amount) }}</td></tr>
            </tbody>
        </table>

        <footer><small>This receipt was made by a computer and needs no signature.</small></footer>
    </main>
</body>
</html>
