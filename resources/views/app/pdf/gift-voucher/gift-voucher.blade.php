<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $voucher->voucher_number }}</title>
    <style>
        @page { margin: 24px; }
        body { font-family: DejaVu Sans, sans-serif; color: #222; }
        .card { border: 4px solid {{ $voucher->theme_color }}; padding: 28px; text-align: center; }
        .heading { font-size: 30px; font-weight: bold; color: {{ $voucher->theme_color }}; margin: 14px 0 6px 0; }
        .company { font-size: 14px; color: #555; }
        .value { font-size: 34px; font-weight: bold; margin: 22px 0 4px 0; }
        .for { font-size: 15px; margin: 6px 0; }
        .message { font-size: 13px; margin: 18px 30px; color: #444; }
        .code { display: inline-block; border: 2px dashed {{ $voucher->theme_color }}; padding: 10px 22px; font-size: 22px; letter-spacing: 3px; margin-top: 16px; }
        .small { font-size: 11px; color: #777; margin-top: 14px; }
    </style>
</head>
<body>
<div class="card">
    @if ($logo)<img src="{{ $logo }}" style="max-height: 60px;"><br>@endif
    <div class="company">{{ $company->name }}</div>
    <div class="heading">{{ $voucher->heading ?: 'Gift Voucher' }}</div>
    @if ($voucher->recipient_name)<div class="for">For {{ $voucher->recipient_name }}@if ($voucher->sender_name), from {{ $voucher->sender_name }}@endif</div>@endif
    <div class="value">
        @if ($voucher->item_name)
            {{ rtrim(rtrim(number_format($voucher->quantity, 2, '.', ''), '0'), '.') }} &times; {{ $voucher->item_name }}
        @else
            {{ $voucher->currency?->symbol }} {{ number_format($voucher->amount / 100, 2, '.', ' ') }}
        @endif
    </div>
    @if ($voucher->item_name && $voucher->amount > 0)<div class="company">Value {{ $voucher->currency?->symbol }} {{ number_format($voucher->amount / 100, 2, '.', ' ') }}</div>@endif
    @if ($voucher->message)<div class="message">{{ $voucher->message }}</div>@endif
    <div class="code">{{ $voucher->redeem_code }}</div>
    @isset($qr)<div style="margin:10px 0"><img src="{{ $qr }}" width="130" height="130" alt="QR code of this voucher"></div>@endisset
    <div class="small">Voucher {{ $voucher->voucher_number }}@if ($voucher->expires_at) &middot; valid until {{ $voucher->expires_at->format('Y-m-d') }}@endif</div>
</div>
</body>
</html>
