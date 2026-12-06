<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'zh' ? 'zh-CN' : 'en' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('Atur ulang password') }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f1ef;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f1ef;padding:32px 12px;">
  <tr><td align="center">
    <table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(31,41,55,.08);">
      <tr>
        <td style="background:#c62a27;background-image:linear-gradient(135deg,#c62a27 0%,#8f1a18 100%);padding:28px 36px;">
          <table role="presentation" cellspacing="0" cellpadding="0"><tr>
            <td style="width:40px;height:40px;background:#ffffff;border-radius:10px;text-align:center;font-size:22px;font-weight:800;color:#c62a27;line-height:40px;">Y</td>
            <td style="padding-left:12px;color:#ffffff;font-size:18px;font-weight:700;letter-spacing:.2px;">Yifang Blog</td>
          </tr></table>
        </td>
      </tr>
      <tr>
        <td style="padding:36px 36px 8px 36px;">
          <h1 style="margin:0 0 12px 0;font-size:22px;line-height:1.3;color:#111827;">{{ __('Atur ulang password Anda') }}</h1>
          <p style="margin:0 0 12px 0;font-size:15px;line-height:1.65;color:#374151;">{{ __('Halo :name,', ['name' => $user->name]) }}</p>
          <p style="margin:0 0 24px 0;font-size:15px;line-height:1.65;color:#374151;">
            {{ __('Kami menerima permintaan untuk mengatur ulang password akun Yifang Blog Anda. Klik tombol di bawah untuk membuat password baru.') }}
          </p>
          <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 24px 0;"><tr>
            <td style="background:#c62a27;border-radius:10px;">
              <a href="{{ $url }}" style="display:inline-block;padding:13px 28px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;">{{ __('Atur Ulang Password') }}</a>
            </td>
          </tr></table>
          <p style="margin:0 0 8px 0;font-size:13px;line-height:1.6;color:#6b7280;">
            {{ __('Tautan ini berlaku selama') }} <strong>{{ $expireMinutes }} {{ __('menit') }}</strong> {{ __('dan hanya bisa dipakai sekali.') }}
          </p>
          <p style="margin:0 0 24px 0;font-size:13px;line-height:1.6;color:#6b7280;">
            {{ __('Jika Anda tidak merasa meminta ini, abaikan saja email ini. Password Anda tidak akan berubah.') }}
          </p>
        </td>
      </tr>
      <tr>
        <td style="padding:0 36px 32px 36px;">
          <div style="border-top:1px solid #eee7e3;padding-top:18px;font-size:12px;line-height:1.6;color:#9ca3af;">
            {{ __('Tombol tidak berfungsi? Salin dan tempel alamat berikut ke peramban Anda:') }}<br>
            <a href="{{ $url }}" style="color:#c62a27;word-break:break-all;">{{ $url }}</a>
          </div>
        </td>
      </tr>
    </table>
    <p style="margin:18px 0 0 0;font-size:12px;color:#9ca3af;">© {{ date('Y') }} Yifang Group. {{ __('Email otomatis, mohon tidak dibalas.') }}</p>
  </td></tr>
</table>
</body>
</html>
