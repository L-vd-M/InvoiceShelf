@component('mail::message')
# {{ $voucher->heading ?: 'A gift for you' }}

@if ($voucher->recipient_name)
Hi {{ $voucher->recipient_name }},

@endif
{{ $body ?: ($voucher->sender_name ? $voucher->sender_name.' has sent you a gift voucher from '.$company->name.'.' : $company->name.' has sent you a gift voucher.') }}

**Voucher {{ $voucher->voucher_number }}** · code **{{ $voucher->redeem_code }}**

@component('mail::button', ['url' => $url])
View your voucher
@endcomponent

The voucher is attached as a PDF you can print.
@endcomponent
