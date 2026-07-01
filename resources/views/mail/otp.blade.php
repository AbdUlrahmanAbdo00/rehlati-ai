<x-mail::message>
<div dir="rtl" style="text-align:right">

# رمز التحقق الخاص بك

مرحباً، استخدم الرمز التالي لتسجيل الدخول في **رحلاتي**:

<x-mail::panel>
<div style="font-size:2rem;font-weight:bold;letter-spacing:0.3em;text-align:center">
{{ $otpCode }}
</div>
</x-mail::panel>

الرمز صالح حتى الساعة **{{ $expiresAt->format('H:i') }}** (5 دقائق).

إذا لم تطلب هذا الرمز، تجاهل هذا البريد بأمان.

</div>
</x-mail::message>
