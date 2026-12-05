@extends('layouts.auth')

@section('title', 'تسجيل الدخول')

@section('content')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
    .rt-login {
        --ink: #10201a;
        --ink-soft: #41554b;
        --muted: #5f7268;
        --line: #dce6e0;
        --green: #166a4a;
        --green-light: #3cb887;
        --green-mid: #1f7a56;
        --gold: #e8b84a;
        --gold-deep: #c99a2e;
        --ease: cubic-bezier(.22, .8, .24, 1);

        position: fixed; inset: 0; z-index: 1000;
        display: flex;
        overflow-y: auto;
        font-family: 'Cairo', sans-serif;
        color: var(--ink);
        background: linear-gradient(135deg, #08170f 0%, #0f3d2c 55%, #1c5a3f 100%);
        -webkit-font-smoothing: antialiased;
        isolation: isolate;
    }
    .rt-login *, .rt-login *::before, .rt-login *::after { box-sizing: border-box; }
    .rt-login a { text-decoration: none; }
    .rt-login :focus-visible { outline: 3px solid rgba(22, 106, 74, .5); outline-offset: 2px; }

    /* background: grid + soft blobs (same language as the home hero) */
    .rt-login::before {
        content: "";
        position: fixed; inset: 0; z-index: -1;
        background-image: url("data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%2780%27%20height=%2780%27%20viewBox=%270%200%2080%2080%27%3E%3Cg%20fill=%27none%27%20stroke=%27%23e8b84a%27%20stroke-opacity=%27.2%27%20stroke-width=%271%27%20stroke-linejoin=%27round%27%3E%3Cpath%20d=%27M20%2020h40v40h-40zM40%2011.7L68.3%2040L40%2068.3L11.7%2040zM-20%20-20h40v40h-40zM0%20-28.3L28.3%200L0%2028.3L-28.3%200zM60%20-20h40v40h-40zM80%20-28.3L108.3%200L80%2028.3L51.7%200zM-20%2060h40v40h-40zM0%2051.7L28.3%2080L0%20108.3L-28.3%2080zM60%2060h40v40h-40zM80%2051.7L108.3%2080L80%20108.3L51.7%2080z%27/%3E%3C/g%3E%3Cg%20fill=%27%23e8b84a%27%20fill-opacity=%27.22%27%3E%3Ccircle%20cx=%2740%27%20cy=%2740%27%20r=%272.2%27/%3E%3Ccircle%20cx=%270%27%20cy=%270%27%20r=%272.2%27/%3E%3Ccircle%20cx=%2780%27%20cy=%270%27%20r=%272.2%27/%3E%3Ccircle%20cx=%270%27%20cy=%2780%27%20r=%272.2%27/%3E%3Ccircle%20cx=%2780%27%20cy=%2780%27%20r=%272.2%27/%3E%3C/g%3E%3C/svg%3E");
        background-size: 80px 80px;
        -webkit-mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
                mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
        pointer-events: none;
    }
    .rt-login-blob { position: fixed; border-radius: 50%; filter: blur(70px); opacity: .45; z-index: -1; pointer-events: none; }
    .rt-login-blob.b1 { width: 340px; height: 340px; background: var(--green-light); top: -120px; right: -90px; }
    .rt-login-blob.b2 { width: 380px; height: 380px; background: var(--green-mid); bottom: -160px; left: -100px; }
    .rt-login-blob.b3 { width: 200px; height: 200px; background: var(--gold); top: 55%; left: 45%; opacity: .14; }

    .rt-login-inner {
        width: 100%; max-width: 460px;
        margin: auto;
        padding: 2rem 1rem;
        position: relative; z-index: 1;
    }
    .rt-login-inner > * { animation: rtLoginIn .8s var(--ease) backwards; }
    .rt-login-inner > :nth-child(2) { animation-delay: .25s; }
    @keyframes rtLoginIn { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: none; } }

    /* brand (inside the card) + animated mushaf mark */
    .rt-login .rt-login-brand {
        display: flex; width: fit-content; align-items: center; gap: 12px;
        margin-bottom: 1.3rem;
        color: var(--ink); font-size: 1.5rem; font-weight: 800;
        transition: color .2s;
    }
    .rt-login .rt-login-brand:hover { color: var(--green); }
    .rt-login-brand .mark {
        position: relative; overflow: hidden;
        display: inline-flex; align-items: center; justify-content: center;
        width: 46px; height: 46px;
        border-radius: 14px;
        background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
        color: #3b2a05;
        box-shadow: 0 8px 18px rgba(201, 154, 46, .35);
        transform: perspective(220px) rotateX(var(--mrx, 0deg)) rotateY(var(--mry, 0deg)) scale(var(--ms, 1));
        transition: transform .2s ease-out;
        animation: rtMarkHalo 3s infinite;
    }
    .rt-login-brand:hover .mark { --ms: 1.1; }
    .rt-login-brand .mark::after {
        content: ""; position: absolute; inset: 0;
        background: linear-gradient(115deg, transparent 35%, rgba(255, 255, 255, .7) 50%, transparent 65%);
        transform: translateX(-130%);
        animation: rtMarkShine 4.5s ease-in-out infinite;
        pointer-events: none;
    }
    .rt-login-brand .mark svg { width: 26px; height: 26px; animation: rtMarkBob 4s ease-in-out infinite; }
    .rt-login-brand .pg-l, .rt-login-brand .pg-r { transform-origin: 12px 13px; transition: transform .5s var(--ease); }
    .rt-login-brand:hover .pg-l { transform: rotate(-8deg); }
    .rt-login-brand:hover .pg-r { transform: rotate(8deg); }
    @keyframes rtMarkBob { 0%, 100% { transform: translateY(0) rotate(0); } 50% { transform: translateY(-2px) rotate(3deg); } }
    @keyframes rtMarkShine { 0%, 55% { transform: translateX(-130%); } 80%, 100% { transform: translateX(130%); } }
    @keyframes rtMarkHalo {
        0%   { box-shadow: 0 8px 18px rgba(201, 154, 46, .35), 0 0 0 0 rgba(232, 184, 74, .55); }
        70%, 100% { box-shadow: 0 8px 18px rgba(201, 154, 46, .35), 0 0 0 12px rgba(232, 184, 74, 0); }
    }

    /* card */
    .rt-login .login-card {
        width: 100%; max-width: none; margin: 0;
        padding: 2.2rem 2rem 1.8rem;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 24px;
        box-shadow: 0 30px 70px rgba(3, 15, 10, .4);
        text-align: right;
        position: relative;
        overflow: hidden;
    }
    .rt-login .login-card::before {
        content: "";
        position: absolute; top: 0; right: 0; left: 0; height: 4px;
        background: linear-gradient(90deg, var(--green), var(--green-light));
    }
    .rt-login .eyebrow {
        display: inline-flex; align-items: center; gap: 8px;
        margin: 0 0 .9rem; padding: .35rem 1rem;
        border-radius: 999px;
        background: #e7f3ec; color: var(--green);
        font-size: .85rem; font-weight: 700;
        letter-spacing: 0; text-transform: none;
    }
    .rt-login .eyebrow::before {
        content: ""; width: 8px; height: 8px; border-radius: 50%;
        background: var(--gold-deep);
    }
    .rt-login h1 { margin: 0 0 .3rem; font-size: 1.7rem; font-weight: 800; color: var(--ink); }
    .rt-login .text-muted { color: var(--muted) !important; font-size: .95rem; }

    /* form */
    .rt-login .form-label { margin-bottom: .4rem; font-size: .95rem; font-weight: 700; color: var(--ink-soft); }
    .rt-login .form-control {
        padding: .75rem 1rem;
        font-family: inherit; font-size: 1.02rem;
        color: var(--ink);
        background: #f6faf7;
        border: 1.5px solid var(--line);
        border-radius: 14px;
        transition: border-color .2s, box-shadow .2s, background .2s;
    }
    .rt-login .form-control:focus {
        background: #fff;
        border-color: var(--green);
        box-shadow: 0 0 0 4px rgba(22, 106, 74, .15);
    }
    .rt-login .form-check-input { border-color: #b9cbc1; cursor: pointer; }
    .rt-login .form-check-input:checked { background-color: var(--green); border-color: var(--green); }
    .rt-login .form-check-input:focus { border-color: var(--green); box-shadow: 0 0 0 4px rgba(22, 106, 74, .15); }
    .rt-login .form-check-label { color: var(--ink-soft); font-weight: 600; font-size: .93rem; cursor: pointer; }

    .rt-login .btn-brand {
        display: inline-flex; align-items: center; justify-content: center; gap: 10px;
        padding: .85rem 1.9rem;
        font-family: inherit; font-size: 1.05rem; font-weight: 800;
        color: #3b2a05;
        background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
        border: 1px solid transparent;
        border-radius: 999px;
        box-shadow: 0 10px 24px rgba(201, 154, 46, .35);
        transition: transform .25s var(--ease), box-shadow .25s var(--ease);
    }
    .rt-login .btn-brand:hover, .rt-login .btn-brand:focus {
        color: #3b2a05;
        background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
        transform: translateY(-2px);
        box-shadow: 0 16px 32px rgba(201, 154, 46, .5);
    }

    .rt-login .alert-danger {
        padding: .75rem 1rem;
        font-size: .93rem; font-weight: 600;
        color: #9b1c1c; background: #fdecec;
        border: 0; border-radius: 14px;
    }

    .rt-login .login-help {
        margin: 1.4rem 0 0; padding-top: 1rem;
        border-top: 1px dashed var(--line);
        color: var(--muted); font-size: .88rem; line-height: 1.8; text-align: center;
    }
    .rt-login .login-help-link {
        color: var(--green); font-weight: 700; font-size: .86rem; line-height: 1.9;
        transition: color .2s;
    }
    .rt-login .login-help-link .wa { display: inline-block; width: 16px; height: 16px; margin-inline-end: 6px; vertical-align: -3px; color: #25a864; }
    .rt-login .login-help-link:hover { color: #0f3d2c; text-decoration: underline; text-underline-offset: 5px; }
    .rt-login-back {
        display: block; margin-top: 1.2rem;
        text-align: center; font-weight: 700; font-size: .93rem;
        color: rgba(255, 255, 255, .8);
    }
    .rt-login-back:hover { color: #fff; }


    /* ---------- Motion & mouse effects ---------- */
    .rt-login-blob { will-change: transform; }
    .rt-login-blob.b1 { animation: rtLgFloatA 14s ease-in-out infinite; }
    .rt-login-blob.b2 { animation: rtLgFloatB 17s ease-in-out infinite; }
    @keyframes rtLgFloatA { 0%, 100% { transform: translate(0,0) scale(1); } 50% { transform: translate(-50px,40px) scale(1.12); } }
    @keyframes rtLgFloatB { 0%, 100% { transform: translate(0,0) scale(1); } 50% { transform: translate(60px,-40px) scale(1.1); } }

    .rt-login-glow {
        position: fixed; top: 0; left: 0;
        width: 340px; height: 340px; margin: -170px 0 0 -170px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(60, 184, 135, .22), rgba(232, 184, 74, .10) 45%, transparent 70%);
        pointer-events: none; z-index: 0;
        opacity: 0; transition: opacity .4s;
        will-change: transform;
    }
    .rt-login-glow.on { opacity: 1; }

    .rt-login .eyebrow::before { animation: rtLgPulse 2s infinite; }
    @keyframes rtLgPulse { 0% { box-shadow: 0 0 0 0 rgba(201, 154, 46, .6); } 70%, 100% { box-shadow: 0 0 0 9px rgba(201, 154, 46, 0); } }

    /* 3D tilt + shine on the card */
    .rt-login .login-card { transition: transform .15s ease-out, box-shadow .4s var(--ease); will-change: transform; }
    .rt-login .login-card::after {
        content: "";
        position: absolute; inset: 0; border-radius: inherit;
        background: radial-gradient(300px circle at var(--px, 50%) var(--py, 50%), rgba(60, 184, 135, .12), transparent 60%);
        opacity: 0; transition: opacity .3s; pointer-events: none;
    }
    .rt-login .login-card:hover::after { opacity: 1; }
    .rt-login .login-card.is-tilting {
        transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)) translateY(-4px);
        box-shadow: 0 40px 80px rgba(3, 15, 10, .5);
    }

    /* small responses to the person's actions */
    .rt-login .mb-3 .form-label { transition: color .2s; }
    .rt-login .mb-3:focus-within .form-label { color: var(--green); }
    .rt-login .btn-brand { transition: transform .2s ease-out, box-shadow .25s var(--ease); }
    .rt-login .btn-brand span { display: inline-block; transition: transform .25s var(--ease); }
    .rt-login .btn-brand:hover span { transform: translateX(-5px); }
    .rt-login-back { transition: color .2s, transform .25s var(--ease); }
    .rt-login-back:hover { transform: translateX(4px); }


    /* show / hide password */
    .rt-login .rt-pass { position: relative; }
    .rt-login .rt-pass .form-control { padding-left: 3.1rem; }
    .rt-login .rt-eye {
        position: absolute; top: 50%; left: .55rem;
        width: 38px; height: 38px; margin-top: -19px;
        display: inline-flex; align-items: center; justify-content: center;
        padding: 0;
        color: var(--muted); background: transparent;
        border: 0; border-radius: 12px;
        cursor: pointer;
        transition: color .2s, background .2s;
    }
    .rt-login .rt-eye:hover { color: var(--green); background: #e7f3ec; }
    .rt-login .rt-eye svg { width: 22px; height: 22px; }
    .rt-login .rt-eye .eye-off { display: none; }
    .rt-login .rt-eye.is-on { color: var(--green); }
    .rt-login .rt-eye.is-on .eye-on { display: none; }
    .rt-login .rt-eye.is-on .eye-off { display: block; }

    @media (max-width: 480px) {
        .rt-login-inner { padding: 1.5rem .9rem; }
        .rt-login .login-card { padding: 1.9rem 1.3rem 1.5rem; border-radius: 22px; }
        .rt-login h1 { font-size: 1.45rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .rt-login *, .rt-login *::before, .rt-login *::after { animation: none !important; transition: none !important; }
    }
</style>

<div class="rt-login" id="rtLogin" dir="rtl">
    <div class="rt-login-glow" id="rtLoginGlow" aria-hidden="true"></div>
    <span class="rt-login-blob b1" aria-hidden="true"></span>
    <span class="rt-login-blob b2" aria-hidden="true"></span>
    <span class="rt-login-blob b3" aria-hidden="true"></span>


    <div class="rt-login-inner">
        <section class="login-card">
            <a class="rt-login-brand" href="{{ route('home') }}"><span class="mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v13"/><path class="pg-l" d="M12 7C8 4.5 5 4.5 3 5.5V18c2-1 5-1 9 1.5"/><path class="pg-r" d="M12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5"/></svg></span> رَتِّل</a>
            <span class="eyebrow">أهلًا بعودتك</span>
            <h1>تسجيل الدخول</h1>
            <p class="text-muted mb-4">أدخل بيانات حسابك للمتابعة.</p>
            @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <div class="mb-3"><label for="username" class="form-label">اسم المستخدم</label><input id="username" name="username" type="text" class="form-control form-control-lg" value="{{ old('username') }}" autocomplete="username" required autofocus></div>
                <div class="mb-3"><label for="password" class="form-label">كلمة المرور</label><div class="rt-pass"><input id="password" name="password" type="password" class="form-control form-control-lg" autocomplete="current-password" required><button type="button" class="rt-eye" id="rtEye" aria-label="إظهار كلمة المرور" aria-pressed="false" aria-controls="password"><svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.5 6.6A17 17 0 0 0 2 12s3.6 7 10 7c1.7 0 3.2-.4 4.5-1M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button></div></div>
                <div class="form-check mb-4"><input class="form-check-input" type="checkbox" name="remember" id="remember"><label class="form-check-label" for="remember">تذكرني على هذا الجهاز</label></div>
                <button class="btn btn-brand btn-lg w-100" type="submit">تسجيل الدخول<span aria-hidden="true">←</span></button>
            </form>
            <p class="login-help">
                <a class="login-help-link" href="https://wa.me/970567252624?text=%D8%A7%D9%84%D8%B3%D9%84%D8%A7%D9%85%20%D8%B9%D9%84%D9%8A%D9%83%D9%85%D8%8C%20%D8%A3%D8%B1%D8%BA%D8%A8%20%D9%81%D9%8A%20%D8%A5%D9%86%D8%B4%D8%A7%D8%A1%20%D8%AD%D8%B3%D8%A7%D8%A8%20%D9%81%D9%8A%20%D9%85%D9%86%D8%B8%D9%88%D9%85%D8%A9%20%D8%B1%D9%8E%D8%AA%D9%90%D9%91%D9%84." target="_blank" rel="noopener noreferrer"><svg class="wa" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 20.5l1.6-5.4A8.4 8.4 0 1 1 21 11.5z"/></svg>كل بداية مع القرآن تبدأ بخطوة… تواصل مع الإدارة لاستلام حسابك.</a>
            </p>
        </section>

        <a class="rt-login-back" href="{{ route('home') }}">العودة إلى الصفحة الرئيسية</a>
    </div>
</div>

<script>
(function () {
    var root = document.getElementById('rtLogin');
    if (!root) return;
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    if (reduce || !canHover) return;

    /* Cursor glow */
    var glow = document.getElementById('rtLoginGlow');
    var gx = 0, gy = 0, tx = 0, ty = 0, running = false;
    function loop() {
        gx += (tx - gx) * 0.12; gy += (ty - gy) * 0.12;
        glow.style.transform = 'translate(' + gx + 'px,' + gy + 'px)';
        if (Math.abs(tx - gx) > 0.5 || Math.abs(ty - gy) > 0.5) requestAnimationFrame(loop);
        else running = false;
    }

    /* Parallax: floating icons and blobs follow the cursor */
    var floats = root.querySelectorAll('.rt-login-float');
    var blobs = root.querySelectorAll('.rt-login-blob');
    var mark = root.querySelector('.rt-login-brand .mark');
    root.addEventListener('mousemove', function (e) {
        tx = e.clientX; ty = e.clientY;
        glow.classList.add('on');
        if (!running) { running = true; requestAnimationFrame(loop); }

        var nx = e.clientX / window.innerWidth - 0.5;
        var ny = e.clientY / window.innerHeight - 0.5;
        if (mark) {
            var mr = mark.getBoundingClientRect();
            var mx = (e.clientX - (mr.left + mr.width / 2)) / (window.innerWidth / 2);
            var my = (e.clientY - (mr.top + mr.height / 2)) / (window.innerHeight / 2);
            mark.style.setProperty('--mry', (Math.max(-1, Math.min(1, mx)) * 22).toFixed(1) + 'deg');
            mark.style.setProperty('--mrx', (Math.max(-1, Math.min(1, my)) * -22).toFixed(1) + 'deg');
        }
        floats.forEach(function (el) {
            var d = parseFloat(el.getAttribute('data-depth')) || 20;
            el.style.transform = 'translate(' + (-nx * d) + 'px,' + (-ny * d) + 'px)';
        });
        blobs.forEach(function (el, i) {
            var d = 18 + i * 10;
            el.style.translate = (nx * d) + 'px ' + (ny * d) + 'px';
        });
    });
    root.addEventListener('mouseleave', function () {
        glow.classList.remove('on');
        if (mark) { mark.style.setProperty('--mrx', '0deg'); mark.style.setProperty('--mry', '0deg'); }
        floats.forEach(function (el) { el.style.transform = ''; });
        blobs.forEach(function (el) { el.style.translate = ''; });
    });

    /* Card: gentle 3D tilt + soft light (paused while typing) */
    var card = root.querySelector('.login-card');
    if (card) {
        card.addEventListener('mousemove', function (e) {
            if (card.contains(document.activeElement) && document.activeElement.matches('input')) return;
            var r = card.getBoundingClientRect();
            var x = (e.clientX - r.left) / r.width;
            var y = (e.clientY - r.top) / r.height;
            card.classList.add('is-tilting');
            card.style.setProperty('--ry', ((x - 0.5) * -6).toFixed(2) + 'deg');
            card.style.setProperty('--rx', ((y - 0.5) * 6).toFixed(2) + 'deg');
            card.style.setProperty('--px', (x * 100) + '%');
            card.style.setProperty('--py', (y * 100) + '%');
        });
        card.addEventListener('mouseleave', function () {
            card.classList.remove('is-tilting');
            card.style.setProperty('--rx', '0deg');
            card.style.setProperty('--ry', '0deg');
        });
        card.addEventListener('focusin', function (e) {
            if (e.target.matches('input')) {
                card.classList.remove('is-tilting');
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
            }
        });
    }

    /* Magnetic submit button */
    var btn = root.querySelector('.btn-brand');
    if (btn) {
        btn.addEventListener('mousemove', function (e) {
            var r = btn.getBoundingClientRect();
            var dx = (e.clientX - (r.left + r.width / 2)) * 0.12;
            var dy = (e.clientY - (r.top + r.height / 2)) * 0.3;
            btn.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
        });
        btn.addEventListener('mouseleave', function () { btn.style.transform = ''; });
    }
})();
</script>

<script>
(function () {
    var btn = document.getElementById('rtEye');
    var input = document.getElementById('password');
    if (!btn || !input) return;
    btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.classList.toggle('is-on', show);
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
        input.focus();
    });
})();
</script>
@endsection
