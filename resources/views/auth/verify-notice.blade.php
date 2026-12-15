@extends('layouts.public')

@section('title', 'Confirm Your Email')

{{-- The code page (2026-12-15, the owner: "last step is to confirm email ... have a code entered in the verification,
     not link, no need to have open gmail button. just ask for the code being sent to the client. 3 digit code is
     already good"). The last step of a signup, after the payment; also where an older account confirms its address.
     RegisterController::notice sends the code when the page opens without a live one. --}}
@push('head')
    <style>
        .vn-card { animation: vnIn .28s cubic-bezier(.22,1,.36,1) both; }
        @keyframes vnIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
        .vn-ico { margin: 0 auto; width: 4rem; height: 4rem; border-radius: 999px; display: grid; place-items: center; background: #f1f7ea; box-shadow: inset 0 0 0 1px #dcebc9; color: #3d6b22; }
        .vn-ico svg { width: 2rem; height: 2rem; }
        html.dark .vn-ico { background: #16240d; box-shadow: inset 0 0 0 1px #2a3a22; color: #a8cc7e; }
        /* Not finished yet (2026-11-19, the owner: "registration is not yet complete if email is not yet verified"). */
        .vn-pill { display: inline-flex; align-items: center; gap: .4rem; margin-top: 1rem; padding: .3rem .75rem; border-radius: 999px;
            background: #fff8e1; border: 1px solid #f3dd9a; color: #7a5b05; font-size: .76rem; font-weight: 800; }
        .vn-pill i { width: .45rem; height: .45rem; border-radius: 999px; background: #d4a106; }
        html.dark .vn-pill { background: #2e2a12; border-color: #5b4e17; color: #f3e6b5; }
        /* The payment, done: the step before this one. */
        .vn-paid { display: flex; align-items: flex-start; gap: .6rem; margin-bottom: 1.1rem; padding: .7rem .85rem; border-radius: .9rem; text-align: left;
            background: #f1f7ea; border: 1px solid #dcebc9; color: #2d4a17; font-size: .84rem; line-height: 1.45; }
        .vn-paid svg { flex: none; width: 1.15rem; height: 1.15rem; margin-top: .05rem; color: #3d6b22; }
        .vn-paid b { display: block; }
        html.dark .vn-paid { background: #16240d; border-color: #2a3a22; color: #d9ead0; }
        .vn-lock { display: flex; gap: .6rem; align-items: flex-start; margin-top: 1rem; padding: .75rem .85rem; border-radius: .9rem; text-align: left;
            background: #fff8e1; border: 1px solid #f3dd9a; color: #5b4a12; font-size: .84rem; line-height: 1.5; }
        .vn-lock svg { flex: none; width: 1.1rem; height: 1.1rem; margin-top: .1rem; color: #b8860b; }
        html.dark .vn-lock { background: #2e2a12; border-color: #5b4e17; color: #f3e6b5; }

        /* Three boxes, one digit each, like any code a bank sends. */
        .vn-code { display: flex; justify-content: center; gap: .7rem; margin-top: 1.4rem; }
        .vn-code input { width: 4rem; height: 4.6rem; border-radius: 1rem; border: 2px solid #d1d5db; background: #fff; text-align: center;
            font-size: 2.1rem; font-weight: 800; color: #14210c; caret-color: #4a7c2a; font-variant-numeric: tabular-nums;
            transition: border-color .2s cubic-bezier(.22,1,.36,1), box-shadow .2s cubic-bezier(.22,1,.36,1), transform .2s cubic-bezier(.22,1,.36,1); }
        .vn-code input:focus { outline: none; border-color: #4a7c2a; box-shadow: 0 0 0 4px rgb(74 124 42 / .16); }
        .vn-code input.is-filled { border-color: #4a7c2a; animation: vnPop .22s cubic-bezier(.22,1,.36,1); }
        @keyframes vnPop { from { transform: scale(.9); } to { transform: none; } }
        .vn-code.is-wrong input { border-color: #dc2626; }
        .vn-code.is-wrong { animation: vnShake .4s cubic-bezier(.36,.07,.19,.97) both; }
        @keyframes vnShake { 10%, 90% { transform: translateX(-1px); } 20%, 80% { transform: translateX(2px); } 30%, 50%, 70% { transform: translateX(-4px); } 40%, 60% { transform: translateX(4px); } }
        html.dark .vn-code input { background: #111827; border-color: #4b5563; color: #f3f4f6; }
        .vn-err { margin-top: .75rem; font-size: .84rem; font-weight: 600; color: #b91c1c; animation: vnIn .24s cubic-bezier(.22,1,.36,1) both; }
        html.dark .vn-err { color: #fca5a5; }
        .vn-go { margin-top: 1.25rem; transition: opacity .2s cubic-bezier(.22,1,.36,1); }
        .vn-go:disabled { opacity: .55; cursor: not-allowed; }
        .vn-go.is-busy { pointer-events: none; opacity: .8; }

        .vn-tips { margin-top: 1.1rem; text-align: left; font-size: .82rem; line-height: 1.5; color: #4b5563; }
        .vn-tips summary { cursor: pointer; font-weight: 700; color: #2d5016; list-style: none; text-align: center; }
        .vn-tips summary::-webkit-details-marker { display: none; }
        .vn-tips ul { margin-top: .6rem; padding: .7rem .9rem .7rem 1.9rem; border-radius: .9rem; background: #f9fafb; list-style: disc; }
        .vn-tips[open] ul, .vn-fix[open] .vn-fix-in { animation: vnIn .24s cubic-bezier(.22,1,.36,1) both; }
        .vn-tips li + li { margin-top: .3rem; }
        html.dark .vn-tips { color: #d1d5db; } html.dark .vn-tips summary { color: #a8cc7e; } html.dark .vn-tips ul { background: #111827; }
        .vn-fix { margin-top: 1.1rem; font-size: .875rem; color: #4b5563; }
        .vn-fix summary { cursor: pointer; list-style: none; text-align: center; }
        .vn-fix summary::-webkit-details-marker { display: none; }
        .vn-fix summary b { color: #2d5016; }
        .vn-fix-in { margin-top: .7rem; display: flex; gap: .5rem; }
        .vn-fix-in input { flex: 1 1 auto; min-width: 0; }
        html.dark .vn-fix { color: #d1d5db; } html.dark .vn-fix summary b { color: #a8cc7e; }
        @media (max-width: 380px) { .vn-code input { width: 3.5rem; height: 4.2rem; font-size: 1.9rem; } .vn-fix-in { flex-direction: column; } }
        @media (prefers-reduced-motion: reduce) {
            .vn-card, .vn-err, .vn-code.is-wrong, .vn-code input.is-filled, .vn-tips[open] ul, .vn-fix[open] .vn-fix-in { animation: none; }
            .vn-code input { transition: none; }
        }
    </style>
@endpush

@section('content')
@php
    $vnExisting = (bool) ($existing ?? false);
    $vnLogin = route('login') . ($reading ? '?read=' . urlencode((string) parse_url($reading['url'], PHP_URL_PATH)) : '');
    // Just sent (the page opened, or a new code was asked for): the button rests a minute, as the server does.
    $vnRest = ($justSent ?? false) || session('vn.rest');
@endphp
<div class="bg-gray-50 py-10 md:py-16 px-4 min-h-[70vh] flex items-start justify-center">
    <div class="w-full max-w-md">
        @unless ($vnExisting)
            @include('auth.partials.signup-steps', ['at' => 4, 'reading' => $reading])
        @endunless

        @if (! $user)
            {{-- Nobody signed in here (a new browser, or the session ran out): the code is asked of the account itself. --}}
            <div class="card card-body text-center vn-card">
                <div class="vn-ico" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg></div>
                <h1 class="mt-4 text-2xl font-bold text-gray-900">Log in to finish</h1>
                <p class="mt-2 text-sm text-gray-600 leading-relaxed">
                    Your registration is not complete yet. Log in with your email and password, and we take you to your next step: the payment, or the code we email you.
                    @if ($email)<span class="block mt-1 font-semibold text-gray-900" style="overflow-wrap:anywhere">{{ $email }}</span>@endif
                </p>
                <a href="{{ $vnLogin }}" class="btn btn-accent w-full mt-5">Log in</a>
            </div>
        @else
            <div class="card card-body text-center vn-card">
                @if ($order)
                    <div class="vn-paid" role="status">
                        <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>
                            <b>{{ $order->status === \App\Models\AsOrder::APPROVED ? 'Payment approved' : 'Payment sent' }}</b>
                            {{ $order->itemName }}, order {{ $order->orderNumber }}.
                            {{ $order->status === \App\Models\AsOrder::APPROVED ? 'Your plan is ready.' : 'We are checking it, and your plan turns on by itself once it is approved.' }}
                        </span>
                    </div>
                @endif

                <div class="vn-ico" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg></div>
                @unless ($vnExisting)
                    <p class="vn-pill"><i aria-hidden="true"></i>Registration not complete yet</p>
                @endunless
                <h1 class="{{ $vnExisting ? 'mt-4' : 'mt-3' }} text-2xl font-bold text-gray-900">{{ $reading ? 'Confirm your email to keep reading' : ($vnExisting ? 'Confirm your email to continue' : 'Last step: verify your account') }}</h1>

                @if (! ($reachable ?? true))
                    <p class="mt-2 text-sm text-gray-600 leading-relaxed">
                        The address on this account, <span class="font-semibold text-gray-900" style="overflow-wrap:anywhere">{{ $email }}</span>, cannot receive our mail.
                        Tell us on the <a href="{{ route('contact') }}" class="font-bold text-brand-700 underline">contact page</a> and we fix it.
                    </p>
                @else
                    <p class="mt-2 text-sm text-gray-600 leading-relaxed">
                        We sent a 3 digit code to <span class="font-semibold text-gray-900" style="overflow-wrap:anywhere">{{ $email }}</span>. Type it here {{ $vnExisting ? 'to confirm your email' : 'to complete your registration' }}.
                    </p>

                    @if ($reading)
                        <div class="vn-lock">
                            <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg>
                            <span><b>{{ $reading['title'] }}</b> waits for you. Type the code and we take you straight back to it.</span>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('verify.code') }}" id="vnForm" novalidate>
                        @csrf
                        <input type="hidden" name="code" id="vnCode">
                        <div class="vn-code {{ $errors->has('code') ? 'is-wrong' : '' }}" id="vnBoxes" role="group" aria-label="The 3 digit code">
                            @for ($d = 0; $d < 3; $d++)
                                <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" data-vn-digit
                                       @if ($d === 0) autocomplete="one-time-code" autofocus @else autocomplete="off" @endif
                                       aria-label="Digit {{ $d + 1 }} of 3" @error('code') aria-invalid="true" aria-describedby="vnErr" @enderror>
                            @endfor
                        </div>
                        @error('code')<p class="vn-err" id="vnErr" role="alert">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-accent btn-lg w-full vn-go" id="vnGo" disabled>{{ $vnExisting ? 'Confirm my email' : 'Verify my account' }}</button>
                    </form>
                    <p class="mt-3 text-xs text-gray-500">The code works for {{ \App\Support\EmailConfirm::CODE_HOURS }} hours. Only the newest one counts.</p>

                    <details class="vn-tips">
                        <summary>No code after a minute?</summary>
                        <ul>
                            <li>Look in the Spam, Promotions or Updates folder. Mark it "Not spam" so our next emails reach you.</li>
                            <li>Search your mail for <b>anee.io</b>.</li>
                            <li>Check that the address above is right.</li>
                            <li>Still nothing? Send a new code below.</li>
                        </ul>
                    </details>

                    <form method="POST" action="{{ route('verify.resend') }}" class="mt-4">
                        @csrf
                        <button type="submit" class="btn btn-outline w-full" id="vnResendBtn" @if ($vnRest) data-rest="60" @endif>Send a new code</button>
                    </form>

                    @if ($vnExisting)
                        <p class="vn-fix" style="text-align:center">Wrong address? <a href="{{ route('contact') }}" class="font-bold text-brand-700 hover:underline">Tell us, and we fix it</a></p>
                    @else
                        {{-- A typo in the address: fixed here, the payment and the account kept. --}}
                        <details class="vn-fix" @if ($errors->has('email')) open @endif>
                            <summary>Wrong address? <b>Change it</b></summary>
                            <form method="POST" action="{{ route('verify.change') }}">
                                @csrf
                                <div class="vn-fix-in">
                                    <input name="email" type="email" class="form-input" value="{{ old('email') }}" placeholder="you@example.com" required autocomplete="email" aria-label="Your right email address">
                                    <button type="submit" class="btn btn-primary">Send the code here</button>
                                </div>
                                @error('email')<p class="vn-err" role="alert">{{ $message }}</p>@enderror
                            </form>
                        </details>
                    @endif
                @endif
            </div>

            <form method="POST" action="{{ route('logout') }}" class="text-center mt-5">
                @csrf
                <button type="submit" class="text-sm text-gray-500 hover:text-gray-700 hover:underline py-2">Not you? Log out</button>
            </form>
        @endif
    </div>
</div>
<script>
    (() => {
        // ---- the three boxes: one digit each, the next box after a digit, back on Backspace, a pasted code fills all ----
        const boxes = [...document.querySelectorAll('[data-vn-digit]')];
        const hidden = document.getElementById('vnCode');
        const go = document.getElementById('vnGo');
        if (go) go.dataset.label = go.textContent.trim();
        const wrap = document.getElementById('vnBoxes');
        const sync = () => {
            const code = boxes.map((b) => b.value).join('');
            if (hidden) hidden.value = code;
            if (go) go.disabled = code.length !== 3;
            boxes.forEach((b) => b.classList.toggle('is-filled', b.value !== ''));
        };
        const fill = (from, digits) => {
            let i = from;
            for (const ch of digits) { if (i >= boxes.length) break; boxes[i].value = ch; i++; }
            sync();
            (boxes[Math.min(i, boxes.length - 1)] || boxes[0]).focus();
        };
        boxes.forEach((b, i) => {
            b.addEventListener('input', () => {
                wrap?.classList.remove('is-wrong');
                const digits = b.value.replace(/\D/g, '');
                b.value = '';
                if (digits) fill(i, digits); else sync();
            });
            b.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !b.value && i > 0) { boxes[i - 1].value = ''; boxes[i - 1].focus(); sync(); e.preventDefault(); }
                if (e.key === 'ArrowLeft' && i > 0) { boxes[i - 1].focus(); e.preventDefault(); }
                if (e.key === 'ArrowRight' && i < boxes.length - 1) { boxes[i + 1].focus(); e.preventDefault(); }
            });
            b.addEventListener('paste', (e) => {
                const digits = (e.clipboardData?.getData('text') || '').replace(/\D/g, '');
                if (!digits) return;
                e.preventDefault();
                wrap?.classList.remove('is-wrong');
                fill(i, digits);
            });
            b.addEventListener('focus', () => b.select());
        });
        document.getElementById('vnForm')?.addEventListener('submit', (e) => {
            if (hidden && hidden.value.length !== 3) { e.preventDefault(); boxes.find((b) => !b.value)?.focus(); return; }
            go.classList.add('is-busy');
            go.textContent = 'Checking…';
        });
        window.addEventListener('pageshow', () => { if (go) { go.classList.remove('is-busy'); go.textContent = go.dataset.label; } sync(); });

        // ---- the new code button rests a minute after a code went out ----
        const btn = document.getElementById('vnResendBtn');
        let left = Number(btn?.dataset.rest || 0);
        const rest = () => {
            if (!btn) return;
            if (left <= 0) { btn.disabled = false; btn.textContent = 'Send a new code'; return; }
            btn.disabled = true;
            btn.textContent = 'Send a new code in ' + left + ' s';
            left--;
            setTimeout(rest, 1000);
        };
        rest();
    })();
</script>
@endsection
