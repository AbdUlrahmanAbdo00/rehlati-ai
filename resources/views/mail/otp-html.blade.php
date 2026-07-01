<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: Arial, sans-serif; background:#f4f4f4; margin:0; padding:20px; }
  .card { background:#fff; max-width:480px; margin:auto; border-radius:12px; padding:40px; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,.08); }
  .logo { font-size:1.4rem; font-weight:bold; color:#1a56db; margin-bottom:24px; }
  h1 { font-size:1.1rem; color:#111; margin-bottom:8px; }
  p  { color:#555; font-size:.95rem; margin:0 0 24px; }
  .otp { font-size:2.4rem; font-weight:bold; letter-spacing:.35em; color:#1a56db;
         background:#f0f5ff; border-radius:8px; padding:16px 32px; display:inline-block; margin-bottom:20px; }
  .note { font-size:.8rem; color:#999; }
</style>
</head>
<body>
<div class="card">
  <div class="logo">رحلاتي ✈</div>
  <h1>رمز التحقق الخاص بك</h1>
  <p>استخدم الرمز التالي لتسجيل الدخول. لا تشاركه مع أحد.</p>
  <div class="otp">{{ $otpCode }}</div>
  <p>ينتهي الرمز في: <strong>{{ $expiresAt->format('H:i') }}</strong> (خلال 5 دقائق)</p>
  <p class="note">إذا لم تطلب هذا الرمز، تجاهل هذا البريد بأمان.</p>
</div>
</body>
</html>
