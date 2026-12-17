<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $voucher->voucher_number }} - {{ $company->name }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; padding: 24px 16px; color: #222; }
        .card { max-width: 520px; margin: 0 auto; background: #fff; border: 4px solid {{ $voucher->theme_color }}; border-radius: 12px; padding: 28px; text-align: center; }
        .heading { font-size: 28px; font-weight: 700; color: {{ $voucher->theme_color }}; margin: 12px 0 4px; }
        .value { font-size: 30px; font-weight: 700; margin: 18px 0 4px; }
        .code { display: inline-block; border: 2px dashed {{ $voucher->theme_color }}; padding: 10px 18px; font-size: 22px; letter-spacing: 3px; margin-top: 14px; }
        .status { display: inline-block; margin-top: 16px; padding: 4px 12px; border-radius: 999px; background: #eef2ff; font-size: 13px; }
        .muted { color: #666; font-size: 13px; }
        button { margin-top: 20px; padding: 10px 18px; border: 0; border-radius: 8px; background: {{ $voucher->theme_color }}; color: #fff; font-size: 15px; }
        @media print { body { background: #fff; padding: 0; } button { display: none; } }
    </style>
</head>
<body>
<div class="card">
    <div class="muted">{{ $company->name }}</div>
    <div class="heading">{{ $voucher->heading ?: 'Gift Voucher' }}</div>
    @if ($voucher->recipient_name)<div>For {{ $voucher->recipient_name }}@if ($voucher->sender_name), from {{ $voucher->sender_name }}@endif</div>@endif
    <div class="value">
        @if ($voucher->item_name)
            {{ rtrim(rtrim(number_format($voucher->quantity, 2, '.', ''), '0'), '.') }} &times; {{ $voucher->item_name }}
        @else
            {{ $voucher->currency?->symbol }} {{ number_format($voucher->amount / 100, 2, '.', ' ') }}
        @endif
    </div>
    @if ($voucher->message)<p>{{ $voucher->message }}</p>@endif
    <div class="code">{{ $voucher->redeem_code }}</div>
    @isset($qr)<div style="margin:10px 0"><img src="{{ $qr }}" width="130" height="130" alt="QR code of this voucher"></div>@endisset
    <div><span class="status">{{ ucfirst(strtolower($voucher->display_status)) }}</span></div>
    <p class="muted">Voucher {{ $voucher->voucher_number }}@if ($voucher->expires_at) &middot; valid until {{ $voucher->expires_at->format('Y-m-d') }}@endif</p>
    <button type="button" onclick="window.print()">Print</button>
</div>
</body>
</html>
