@php
    $loginAccess = $loginAccess ?? old('access');
    $isStaffLogin = $loginAccess === 'staff';
    $loginTitle = $isStaffLogin ? 'Masuk petugas' : ($loginAccess === 'customer' ? 'Masuk customer' : 'Masuk ke akunmu');
    $loginSubtitle = $isStaffLogin
        ? 'Untuk Manager, Kasir, dan Mekanik yang terdaftar.'
        : ($loginAccess === 'customer' ? 'Masuk untuk booking, tracking, dan melihat invoice.' : 'Masuk untuk melanjutkan ke workspace.');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $loginTitle }} | Bengkel Apps</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
        .login-page{min-height:100vh;margin:0;background:#f7f7f6;color:#1a2224}.login-layout{min-height:100vh;display:grid;grid-template-columns:1fr 1fr}.login-visual{padding:46px 9vw 46px 8vw;display:flex;flex-direction:column;color:#fff;background:linear-gradient(145deg,#111617,#2b3435)}.login-brand{display:flex;align-items:center;gap:10px}.login-mark{width:35px;height:35px;border-radius:8px;display:grid;place-items:center;background:#efb05e;color:#282016;font-weight:800;font-size:12px}.login-brand strong{font:700 15px Manrope}.login-quote{margin:auto 0;max-width:470px}.login-quote span{font-size:10px;letter-spacing:.15em;color:#c7d2d0}.login-quote h1{font:700 clamp(31px,4vw,45px)/1.14 Manrope;letter-spacing:-1.5px;margin:19px 0}.login-quote p{margin:0;color:#c3cbca;line-height:1.7;font-size:14px}.login-stat{margin-top:30px}.login-stat strong,.login-stat small{display:block}.login-stat strong{font:700 22px Manrope}.login-stat small{color:#b9c3c1;margin-top:3px}.login-form-wrap{padding:42px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#fff,#f4f4f2)}.login-form{width:min(390px,100%)}.login-kicker{font-size:10px;letter-spacing:.14em;color:#386b68;font-weight:700;margin-top:28px}.login-form h2{font:700 26px Manrope;margin:10px 0 7px}.login-subtitle{color:#6f7d80;font-size:12px;margin:0 0 25px}.login-form label{display:block;font-size:12px;color:#485a5e;font-weight:600;margin:0 0 16px}.login-form input{display:block;width:100%;margin-top:6px;border:1px solid #d5dddb;border-radius:8px;padding:12px;color:#1a2224;background:#fff;font-size:13px}.login-form input:focus{outline:0;border-color:#5a8985;box-shadow:0 0 0 3px #e3efed}.password-input{position:relative}.password-input input{padding-right:112px}.password-input input::-ms-reveal,.password-input input::-ms-clear{display:none}.password-toggle{position:absolute;right:7px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#236e68;font-weight:700;font-size:11px;display:inline-flex;align-items:center;gap:6px;padding:7px}.password-toggle svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2}.login-options{display:flex;justify-content:space-between;align-items:center;margin:4px 0 20px;font-size:12px}.login-options a,.login-help a{color:#176c65;text-decoration:none;font-weight:700}.remember{display:flex!important;gap:6px;align-items:center;margin:0!important;font-weight:400!important;color:#718084!important}.remember input{width:auto!important;margin:0!important}.login-submit{width:100%;border:0;border-radius:8px;padding:12px;background:#efb05e;color:#2e261c;font-size:13px;font-weight:700}.login-error{background:#fff0ed;color:#ae5c50;border:1px solid #f2d3cc;border-radius:7px;padding:10px 12px;font-size:12px;margin-bottom:15px}.login-help{text-align:center;margin:22px 0 0;color:#718084;font-size:12px}.login-footer{text-align:center;margin-top:30px;color:#8d999b;font-size:10px}@media(max-width:720px){.login-layout{grid-template-columns:1fr}.login-visual{display:none}.login-form-wrap{min-height:100vh;padding:24px}}
        /* Ponsel: form memakai abu gelap, tetap kontras, dan seluruh login muat satu layar. */
        @media(max-width:720px){
            html,body,.login-page,.login-layout,.login-form-wrap{height:100dvh;min-height:100dvh;overflow:hidden}
            .login-page{background:#1d2527;color:#f4f7f6}
            .login-form-wrap{padding:18px 16px;background:radial-gradient(circle at 50% 42%,#3a4748 0%,#242e30 44%,#182123 100%)}
            .login-form{box-sizing:border-box;width:min(390px,calc(100vw - 32px));max-width:calc(100vw - 32px);padding:22px 20px 18px;border:1px solid rgba(203,222,218,.18);border-radius:14px;background:linear-gradient(145deg,#344143,#283335);box-shadow:0 20px 48px rgba(0,0,0,.28)}
            .login-form>.login-brand{padding-bottom:14px;border-bottom:1px solid rgba(203,222,218,.13)}
            .login-form>.login-brand .login-mark{width:32px;height:32px;border-radius:7px}
            .login-brand strong,.login-form h2{color:#f5f7f6}
            .login-kicker{margin:15px 0 7px;color:#9ed1ca;font-size:9px}
            .login-form h2{font-size:24px;line-height:1.15;margin:0 0 6px}
            .login-subtitle{margin-bottom:16px;color:#b6c1c0;line-height:1.45}
            .login-form label{margin-bottom:11px;color:#d2dcda}
            .login-form input,.login-form .password-input{box-sizing:border-box;max-width:100%;min-width:0}.login-form input{padding:10px 11px;background:#162022;border-color:#526364;color:#f6f8f7}
            .login-form input:focus{border-color:#81bdb5;box-shadow:0 0 0 3px #315250}
            .password-toggle{color:#9ed1ca}
            .remember{color:#c2cfcd!important}.login-options{margin:2px 0 14px}
            .login-options a,.login-help a{color:#9ed1ca}
            .login-help{margin-top:14px;color:#c2cfcd}.login-footer{margin-top:12px;color:#aebdbc}
        }
        @media(max-height:620px) and (max-width:720px){
            .login-form-wrap{padding-top:12px;padding-bottom:12px}.login-form{padding:17px 17px 14px;border-radius:14px}.login-form>.login-brand{padding-bottom:10px}.login-kicker{margin-top:10px}.login-form h2{font-size:22px;margin:0 0 4px}.login-subtitle{margin-bottom:11px}.login-form label{margin-bottom:8px}.login-help{margin-top:10px}.login-footer{margin-top:8px}
        }
        /* Desktop: samakan dengan daftar, seluruh login pas dalam satu viewport. */
        @media(min-width:721px){
            .login-page,.login-layout{height:100vh;min-height:0;overflow:hidden}
            .login-visual,.login-form-wrap{box-sizing:border-box;height:100vh}
        }
    </style>
</head>
<body class="login-page"><main class="login-layout"><section class="login-visual"><div class="login-brand"><span class="login-mark">BA</span><strong>Bengkel Apps</strong></div><div class="login-quote"><span>WORKSHOP OPERATING SYSTEM</span><h1>Operasional bengkel lebih rapi, dari jemput sampai selesai.</h1><p>Satu tempat untuk booking, servis, antar jemput, invoice, dan pembayaran.</p></div><div class="login-stat"><strong>2.480+</strong><small>kendaraan ditangani bulan ini</small></div></section><section class="login-form-wrap"><div class="login-form"><div class="login-brand"><span class="login-mark">BA</span><strong>Bengkel Apps</strong></div><p class="login-kicker">SELAMAT DATANG</p><h2>Masuk ke akunmu</h2><p class="login-subtitle">Masuk untuk melanjutkan ke workspace.</p>@if($errors->any())<div class="login-error">Email atau password belum sesuai.</div>@endif<form method="post" action="{{ route('login.store') }}">@csrf<label>Email<input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="nama@email.com"></label><label>Password<div class="password-input"><input type="password" name="password" required placeholder="Masukkan password"><button class="password-toggle" type="button" aria-label="Tampilkan password"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg><span data-password-label>Lihat</span></button></div></label><div class="login-options"><label class="remember"><input type="checkbox" name="remember"> Ingat saya</label><a href="#">Lupa password?</a></div><button class="login-submit">Masuk</button></form><p class="login-help">Belum punya akun? <a href="{{ route('register') }}">Daftar sebagai pelanggan</a></p><p class="login-footer">© 2026 Bengkel Apps</p></div></section></main><script>document.querySelector('.password-toggle').addEventListener('click',(event)=>{const input=event.currentTarget.previousElementSibling;const label=event.currentTarget.querySelector('[data-password-label]');input.type=input.type==='password'?'text':'password';label.textContent=input.type==='password'?'Lihat':'Sembunyikan';event.currentTarget.setAttribute('aria-label',input.type==='password'?'Tampilkan password':'Sembunyikan password');});</script></body></html>
