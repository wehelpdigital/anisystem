@extends('layouts.public')

@section('title', 'This farm\'s plan has ended')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="pe-wrap">
    <div class="pe-card">
        <span class="pe-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="10" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 018 0v3"/></svg>
        </span>
        <h1>{{ $farm !== '' ? $farm . '\'s farm is closed for now' : 'This farm is closed for now' }}</h1>
        <p>The farm's plan has ended, so its seasons and records are shut until the farm owner renews it. Nothing is lost. Ask the owner to open anee.io and choose a plan, and you can work again right away.</p>
        <div class="pe-acts">
            <form method="POST" action="{{ route('worker.switch') }}">
                @csrf
                <input type="hidden" name="bossId" value="0">
                <button type="submit" class="pe-btn">Go to my own farm</button>
            </form>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="pe-link">Log out</button>
            </form>
        </div>
    </div>
</div>
<style>
    .pe-wrap { min-height: 65vh; display: grid; place-items: center; padding: 2rem 1rem; background: #f6f9f1; }
    .pe-card { max-width: 30rem; text-align: center; background: #fff; border-radius: 1.25rem; padding: 2rem 1.5rem; border: 1px solid #e7eadf; box-shadow: 0 10px 30px rgba(20, 33, 12, .08); animation: peIn .4s cubic-bezier(.22, 1, .36, 1) both; }
    @keyframes peIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    .pe-ico { display: inline-grid; place-items: center; width: 3.5rem; height: 3.5rem; border-radius: 999px; background: #fff4d6; color: #9a6a00; margin-bottom: .75rem; }
    .pe-ico svg { width: 1.7rem; height: 1.7rem; }
    .pe-card h1 { font-size: 1.4rem; font-weight: 900; color: #14210c; margin: 0 0 .5rem; }
    .pe-card p { color: #4b5563; line-height: 1.55; margin: 0 0 1.25rem; }
    .pe-acts { display: flex; flex-direction: column; gap: .5rem; align-items: center; }
    .pe-btn { background: #f5c518; color: #3b2f00; font-weight: 900; border: 0; border-radius: .8rem; padding: .75rem 1.3rem; cursor: pointer; }
    .pe-link { background: none; border: 0; color: #6b7280; text-decoration: underline; cursor: pointer; }
</style>
@endsection
