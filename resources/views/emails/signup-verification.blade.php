<x-mail::message>
# Confirm your email

Hi {{ $name }}, confirm your email address to finish creating your account.

<x-mail::button :url="$verifyUrl">
Confirm email
</x-mail::button>

This link expires in 24 hours. If you did not sign up, ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
