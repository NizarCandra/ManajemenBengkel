<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa password | Bengkel Apps</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .auth-page{min-height:100dvh;margin:0;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at 50% 35%,#3a4748,#182123 70%);color:#f5f7f6}
        .auth-card{box-sizing:border-box;width:min(420px,100%);padding:30px;border:1px solid #ffffff20;border-radius:16px;background:linear-gradient(145deg,#344143,#283335);box-shadow:0 20px 48px #0005}
        .auth-brand{display:flex;align-items:center;gap:10px;padding-bottom:16px;border-bottom:1px solid #ffffff1e}
        .auth-mark{display:grid;place-items:center;width:34px;height:34px;border-radius:8px;background:#efb05e;color:#282016;font-weight:800;font-size:12px}
        .auth-brand strong{font:700 15px Manrope}.auth-kicker{margin:20px 0 7px;color:#9ed1ca;font-size:10px;letter-spacing:.14em;font-weight:700}
        .auth-card h1{font:700 25px Manrope;margin:0 0 8px}.auth-card p{margin:0 0 20px;color:#c2cfcd;font-size:12px;line-height:1.6}
        .auth-card label{display:block;color:#d2dcda;font-size:12px;font-weight:600}.auth-card input{box-sizing:border-box;width:100%;margin-top:7px;padding:11px;border:1px solid #526364;border-radius:8px;background:#162022;color:#f5f7f6}
        .auth-card button{width:100%;margin-top:18px;padding:12px;border:0;border-radius:8px;background:#efb05e;color:#2e261c;font-weight:700}
        .auth-status,.auth-error{padding:10px 12px;border-radius:7px;font-size:12px;margin-bottom:15px}.auth-status{color:#bce4da;background:#2b5a55}.auth-error{color:#ffd0c8;background:#633d39}
        .auth-back{display:block;margin-top:18px;text-align:center;color:#9ed1ca;font-size:12px;text-decoration:none;font-weight:700}
    </style>
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-brand"><span class="auth-mark">BA</span><strong>Bengkel Apps</strong></div>
        <p class="auth-kicker">RESET PASSWORD</p>
        <h1>Lupa password?</h1>
        <p>Masukkan email akunmu. Kami akan mengirim tautan untuk membuat password baru.</p>

        @if(session('status'))
            <div class="auth-status">{{ session('status') }}</div>
        @endif

        @if($errors->any())
            <div class="auth-error">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ route('password.email') }}">
            @csrf
            <label>Email
                <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="nama@email.com">
            </label>
            <button type="submit">Kirim tautan reset</button>
        </form>

        <a class="auth-back" href="{{ route('login') }}">← Kembali ke login</a>
    </main>
</body>
</html>
