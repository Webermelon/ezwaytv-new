<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Activate eZWay TV on Roku · eZWay TV</title>
    <link rel="icon" href="https://ezwayott.sfo3.digitaloceanspaces.com/logos/image/logo_icon_6a216e0c6cca2.png">
    <style>
        @font-face { font-family: Manrope; src: url('{{ asset('fonts/manrope/Manrope-Variable.woff2') }}') format('woff2'); font-weight: 200 800; font-display: swap; }
        :root { --bg:#050505; --card:#141414; --line:#2a2a2a; --gold:#D4A843; --text:#f4f4f4; --muted:#a3a3a3; --ok:#4ade80; --err:#f87171; }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px;
               background:var(--bg); color:var(--text); font-family:Manrope, system-ui, -apple-system, Segoe UI, sans-serif; }
        main { width:100%; max-width:440px; background:var(--card); border:1px solid var(--line); border-radius:16px; padding:36px 32px; text-align:center; }
        img.logo { height:52px; margin-bottom:24px; }
        .tv { display:inline-flex; gap:8px; align-items:center; margin:0 0 14px; padding:6px 14px; border:1px solid rgba(212,168,67,.45); border-radius:999px; color:#F0C24D; font-size:12px; font-weight:800; letter-spacing:.18em; text-transform:uppercase; }
        h1 { font-size:24px; margin:0 0 8px; }
        p { color:var(--muted); line-height:1.5; margin:0 0 20px; }
        label { display:block; text-align:left; font-size:14px; color:var(--muted); margin-bottom:8px; }
        input[name=code] { width:100%; padding:14px; border-radius:10px; border:1px solid var(--line); background:#0f0f0f; color:var(--text);
               font:700 28px/1 Manrope, monospace; letter-spacing:6px; text-align:center; text-transform:uppercase; }
        input[name=code]:focus { outline:2px solid var(--gold); border-color:transparent; }
        button { width:100%; margin-top:18px; padding:14px; border:0; border-radius:999px; background:var(--gold); color:#111;
               font:700 16px Manrope, sans-serif; cursor:pointer; }
        button:hover { filter:brightness(1.08); }
        .msg { border-radius:10px; padding:12px 14px; margin-bottom:20px; text-align:left; font-size:15px; }
        .msg.ok { background:rgba(74,222,128,.1); border:1px solid rgba(74,222,128,.35); color:var(--ok); }
        .msg.err { background:rgba(248,113,113,.1); border:1px solid rgba(248,113,113,.35); color:var(--err); }
        .who { margin-top:22px; font-size:14px; color:var(--muted); }
        .who a { color:var(--gold); text-decoration:none; }
    </style>
</head>
<body>
<main>
    <a href="{{ url('/') }}"><img class="logo" src="https://ezwayott.sfo3.digitaloceanspaces.com/logos/image/ezwaytv_white_6a26f75c71a3d.png" alt="eZWay TV"></a>

    @if ($status)
        <div class="msg ok" role="status">{{ $status }}</div>
        <h1>You're all set</h1>
        <p>eZWay TV on your Roku will sign in automatically in a few seconds. You can close this page.</p>
        <a href="{{ url('/') }}"><button type="button">Back to eZWay TV</button></a>
    @else
        <div class="tv">Roku &middot; Smart TV</div>
        <h1>Activate eZWay TV</h1>
        <p>Enter the code shown in the eZWay TV app on your Roku or TV to sign it in to your eZWay TV account.</p>

        @if ($error)
            <div class="msg err" role="alert">{{ $error }}</div>
        @endif

        <form method="POST" action="{{ route('tv.activate.confirm') }}" autocomplete="off">
            @csrf
            <label for="code">Activation code</label>
            <input id="code" name="code" value="{{ old('code', $code) }}" maxlength="9" placeholder="ABC-DEF"
                   inputmode="text" autocapitalize="characters" spellcheck="false" required autofocus>
            <button type="submit">Activate TV</button>
        </form>
    @endif

    <div class="who">Signed in as {{ $user->first_name ?? $user->name ?? $user->email }}</div>
</main>
</body>
</html>
