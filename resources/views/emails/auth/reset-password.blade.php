<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="color-scheme" content="light">
  <title>{{ $subject ?? 'Atur Ulang Kata Sandi — Bugar.in' }}</title>
</head>

<body style="margin:0; padding:0; background-color:#F0F7FF; font-family:'Plus Jakarta Sans', 'Segoe UI', Arial, Helvetica, sans-serif; color:#0F172A;">

  {{-- Preheader --}}
  <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">
    Permintaan untuk mengatur ulang kata sandi akun {{ $accountLabel ?? 'Bugar.in' }} (berlaku {{ $expireMinutes ?? 60 }} menit).
  </div>

  <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"
    style="background-color:#F0F7FF; width:100%;">
    <tr>
      <td align="center" style="padding:40px 16px;">

        {{-- Main Container --}}
        <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"
          style="max-width:600px; background-color:#FFFFFF; border-radius:20px; overflow:hidden; border:1px solid #E2E8F0;">

          {{-- Header --}}
          <tr>
            <td align="center" style="background:linear-gradient(135deg, #2563EB 0%, #0284C7 100%); background-color:#2563EB; padding:32px 24px;">
              @if(file_exists(public_path('images/brand/logo.png')))
                <img src="{{ asset('images/brand/logo.png') }}"
                  alt="Bugar.in"
                  width="48"
                  height="48"
                  style="display:block; margin:0 auto 12px auto; border-radius:12px;">
              @endif

              <h1 style="margin:0; color:#FFFFFF; font-size:30px; line-height:38px; font-weight:800; letter-spacing:-0.8px;">
                Bugar<span style="color:#67E8F9;">.in</span>
              </h1>

              <p style="margin:8px 0 0 0; color:#DBEAFE; font-size:13px; line-height:20px; font-weight:500;">
                Temukan komunitas, mulai bergerak, hidup lebih bugar.
              </p>
            </td>
          </tr>

          {{-- Content --}}
          <tr>
            <td style="padding:36px 32px 28px 32px;">

              <p style="margin:0 0 8px 0; color:#2563EB; font-size:12px; line-height:18px; font-weight:700; text-transform:uppercase; letter-spacing:0.8px;">
                Keamanan Akun {{ $accountLabel ?? 'Bugar.in' }}
              </p>

              <h2 style="margin:0 0 16px 0; color:#0F172A; font-size:24px; line-height:32px; font-weight:800; letter-spacing:-0.4px;">
                Atur Ulang Kata Sandi
              </h2>

              <p style="margin:0 0 14px 0; color:#475569; font-size:15px; line-height:24px;">
                Halo <strong style="color:#0F172A;">{{ $userName }}</strong>,
              </p>

              <p style="margin:0 0 26px 0; color:#475569; font-size:15px; line-height:25px;">
                Kami menerima permintaan untuk mengatur ulang kata sandi akun {{ $accountLabel ?? 'Bugar.in' }} kamu.
                Klik tombol di bawah untuk membuat kata sandi baru secara aman.
              </p>

              {{-- Reset Button --}}
              <table cellpadding="0" cellspacing="0" border="0" role="presentation" align="center">
                <tr>
                  <td align="center" bgcolor="#2563EB" style="border-radius:12px;">
                    <a href="{{ $resetUrl }}"
                      target="_blank"
                      rel="noopener noreferrer"
                      style="display:inline-block; padding:15px 32px; color:#FFFFFF; font-size:15px; line-height:20px; font-weight:700; text-decoration:none; border-radius:12px;">
                      Atur Ulang Kata Sandi
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:28px 0 8px 0; color:#64748B; font-size:13px; line-height:21px;">
                Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut melalui browser:
              </p>

              <p style="margin:0 0 24px 0; word-break:break-all; font-size:12px; line-height:20px; background-color:#F8FAFC; padding:12px 14px; border-radius:10px; border:1px solid #E2E8F0;">
                <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer" style="color:#2563EB; text-decoration:underline;">
                  {{ $resetUrl }}
                </a>
              </p>

              {{-- Security Notice --}}
              <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"
                style="background-color:#EFF6FF; border:1px solid #BFDBFE; border-radius:12px;">
                <tr>
                  <td style="padding:16px 18px;">
                    <p style="margin:0 0 6px 0; color:#1E40AF; font-size:14px; line-height:21px; font-weight:700;">
                      Informasi Keamanan
                    </p>

                    <p style="margin:0; color:#475569; font-size:13px; line-height:21px;">
                      Tautan ini hanya berlaku selama <strong style="color:#0F172A;">{{ $expireMinutes ?? 60 }} menit</strong> dan hanya dapat digunakan satu kali.
                      Jika kamu tidak meminta pengaturan ulang kata sandi, abaikan email ini.
                      Jangan pernah membagikan tautan ini kepada siapa pun.
                    </p>
                  </td>
                </tr>
              </table>

              <p style="margin:24px 0 0 0; color:#64748B; font-size:13px; line-height:22px;">
                Salam bugar,<br>
                <strong style="color:#0F172A;">Tim Bugar.in</strong>
              </p>

            </td>
          </tr>

          {{-- Footer --}}
          <tr>
            <td align="center"
              style="padding:22px 24px 26px 24px; background-color:#F8FAFC; border-top:1px solid #E2E8F0;">

              <p style="margin:0 0 6px 0; color:#64748B; font-size:12px; line-height:19px;">
                Email ini dikirim secara otomatis oleh sistem Bugar.in. Mohon jangan membalas email ini.
              </p>

              <p style="margin:0; color:#94A3B8; font-size:11px; line-height:18px;">
                &copy; {{ date('Y') }} Bugar.in. All rights reserved.
              </p>

            </td>
          </tr>

        </table>

      </td>
    </tr>
  </table>

</body>
</html>
