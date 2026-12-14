<!doctype html>
<html lang="tl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>anee.io emails</title>
<link rel="icon" href="/favicon.ico">
<style>
  :root { --g: #2B3A1C; --leaf: #87B84C; --gold: #E8BE1C; --ink: #1f2a17; --muted: #5f6b55; --line: #e3eadb; --paper: #f6f8f2; }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--paper);
    font-family: 'Nunito Sans', 'Segoe UI', system-ui, -apple-system, Roboto, Helvetica, Arial, sans-serif; color: var(--ink); }
  .card { width: 100%; max-width: 460px; background: #fff; border: 1px solid var(--line); border-radius: 22px; overflow: hidden;
    box-shadow: 0 18px 50px rgba(31,42,23,.12); }
  .head { background: linear-gradient(135deg, #2B3A1C, #44632a); padding: 22px 26px; }
  .head img { height: 30px; display: block; }
  .stripe { height: 4px; background: linear-gradient(90deg, var(--gold), var(--leaf)); }
  .body { padding: 26px; }
  h1 { margin: 0 0 10px; font-size: 22px; line-height: 1.25; color: var(--g); }
  p { margin: 0 0 14px; font-size: 15.5px; line-height: 1.6; color: var(--muted); }
  b { color: var(--ink); }
  .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 0 22px; border-radius: 999px; border: 0;
    font: inherit; font-weight: 800; font-size: 15px; cursor: pointer; text-decoration: none; }
  .btn-gold { background: var(--gold); color: #2B3A1C; box-shadow: 0 4px 14px rgba(232,190,28,.35); }
  .btn-ghost { background: transparent; color: var(--g); border: 1.5px solid var(--line); }
  .acts { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
  @media (prefers-color-scheme: dark) {
    body { background: #0f150b; color: #e6ecdd; }
    .card { background: #1a2413; border-color: #2e3d22; }
    h1 { color: #eef3e7; } p { color: #a8b59a; } b { color: #eef3e7; }
    .btn-ghost { color: #e6ecdd; border-color: #2e3d22; }
  }
</style>
</head>
<body>
  <main class="card">
    <div class="head"><img src="https://anee.io/images/logo-white.png" alt="anee.io"></div>
    <div class="stripe"></div>
    <div class="body">
      @if ($done === null)
        <h1>Ayaw mo na bang makatanggap ng email?</h1>
        @if (! empty($cold))
          <p>Kung mag-unsubscribe ka, hindi ka na makakatanggap ng kahit anong email mula sa anee.io. Isang pindot lang, at tapos na.</p>
        @else
          <p>Kung mag-unsubscribe ka, hindi ka na makakatanggap ng mga email ni Anee mula sa anee.io (pati ang mga pagbati sa holiday). Hindi nito binubura ang account mo.</p>
        @endif
        <form method="post" action="{{ url('/nl/u/' . $token) }}" class="acts">
          <button type="submit" class="btn btn-gold">Oo, i-unsubscribe ako</button>
          <a href="https://anee.io" class="btn btn-ghost">Hindi, babalik ako</a>
        </form>
      @elseif ($done)
        <h1>Tapos na. Hindi ka na namin iistorbohin.</h1>
        <p>Hindi na makakatanggap ng email mula kay Anee ang <b>{{ $done['email'] }}</b>. Salamat sa pagbabasa hanggang dito.</p>
        @if (empty($cold))
          <p>Nandiyan pa rin ang account mo at ang mga gamit sa anee.io kahit kailan mo kailangan.</p>
        @endif
        <div class="acts"><a href="https://anee.io" class="btn btn-gold">Pumunta sa anee.io</a></div>
      @else
        <h1>Hindi namin nakita ang link na ito.</h1>
        <p>Baka luma na ang email na pinanggalingan nito. Kung gusto mong tumigil ang mga email, i-reply mo lang ang kahit anong email ni Anee at sasabihan namin ang team.</p>
        <div class="acts"><a href="https://anee.io" class="btn btn-ghost">Pumunta sa anee.io</a></div>
      @endif
    </div>
  </main>
</body>
</html>
