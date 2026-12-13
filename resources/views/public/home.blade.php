{{-- رابط تحميل التطبيق: ملف APK مستضاف على Google Drive (حد الاستضافة 10MB لا يقبل الـ APK).
     الرابط بصيغة التحميل المباشر drive.usercontent.google.com لتجاوز صفحة فحص الفيروسات.
     عند نشر إصدار جديد: ارفع rattil.apk إلى Drive وغيّر قيمة id هنا وفي config/rattil_app.php --}}
@php $rtDownloadUrl = 'https://drive.usercontent.google.com/download?id=1e50F5_zJSoO-4bNaJIfVKVI1FyWz59N0&export=download&confirm=t'; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="رَتِّل — منظومة مركز الجليل الأعلى لتنظيم الحلقات ومتابعة الحضور وتوثيق الحفظ والمراجعة. حمّل التطبيق وتابع مسيرة ابنك مع القرآن.">
<meta name="theme-color" content="#0f3d2c">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<title>رَتِّل | مركز الجليل الأعلى</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Amiri+Quran&family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>html,body{margin:0;font-family:Cairo,sans-serif;background:#f3f7f4}</style>
<style>
    .rt2 {
        --ink: #10201a;
        --ink-soft: #41554b;
        --muted: #5f7268;
        --line: #dce6e0;
        --bg: #f3f7f4;
        --green: #166a4a;
        --green-light: #3cb887;
        --green-mid: #1f7a56;
        --violet: #5b4bb5;
        --gold: #e8b84a;
        --gold-deep: #c99a2e;
        --ease: cubic-bezier(.22, .8, .24, 1);

        font-family: 'Cairo', sans-serif;
        background: var(--bg);
        color: var(--ink);
        -webkit-font-smoothing: antialiased;
        overflow-x: hidden;
        overflow-x: clip;
    }
    .rt2 *, .rt2 *::before, .rt2 *::after { box-sizing: border-box; }
    .rt2 h1, .rt2 h2, .rt2 h3, .rt2 p, .rt2 ul, .rt2 ol, .rt2 figure { margin: 0; padding: 0; }
    .rt2 ul, .rt2 ol { list-style: none; }
    .rt2 a { text-decoration: none; }
    .rt2 :focus-visible { outline: 3px solid rgba(22, 106, 74, .5); outline-offset: 2px; }
    html { scroll-behavior: smooth; }

    .rt-wrap { max-width: 1140px; margin: 0 auto; padding: 0 20px; }

    /* ---------- Scroll progress + cursor glow ---------- */
    .rt-progress {
        position: fixed; top: 0; right: 0;
        height: 3px; width: 0;
        background: linear-gradient(90deg, var(--gold), var(--green-light), var(--green-mid));
        z-index: 2000;
    }
    .rt-glow {
        position: fixed; top: 0; left: 0;
        width: 320px; height: 320px;
        margin: -160px 0 0 -160px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(60, 184, 135, .14), rgba(232, 184, 74, .08) 45%, transparent 70%);
        pointer-events: none; z-index: 1;
        opacity: 0; transition: opacity .4s;
        will-change: transform;
    }
    .rt-glow.on { opacity: 1; }

    /* ---------- Buttons ---------- */
    .rt-btn {
        display: inline-flex; align-items: center; gap: 10px;
        padding: .85rem 1.9rem;
        border-radius: 999px;
        font-weight: 800; font-size: 1rem;
        border: 1px solid transparent; cursor: pointer;
        transition: transform .25s var(--ease), box-shadow .25s var(--ease);
    }
    .rt-btn:hover { transform: translateY(-2px); }
    .rt-btn svg { width: 18px; height: 18px; }
    .rt-btn-gold {
        background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
        color: #3b2a05;
        box-shadow: 0 10px 24px rgba(201, 154, 46, .35);
    }
    .rt-btn-gold:hover { box-shadow: 0 16px 32px rgba(201, 154, 46, .5); color: #3b2a05; }
    .rt-btn-ghost {
        background: rgba(255, 255, 255, .08);
        border-color: rgba(255, 255, 255, .35);
        color: #fff;
        -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px);
    }
    .rt-btn-ghost:hover { background: rgba(255, 255, 255, .18); border-color: rgba(255, 255, 255, .55); color: #fff; box-shadow: 0 12px 26px rgba(3, 15, 10, .35); }
    .rt-magnetic { transition: transform .2s ease-out, box-shadow .25s var(--ease); }
    .rt-link {
        display: inline-flex; align-items: center;
        color: rgba(255, 255, 255, .9);
        font-weight: 700;
        padding: .85rem 1.4rem;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, .25);
        background: rgba(255, 255, 255, .08);
        transition: background .2s, transform .2s var(--ease);
    }
    .rt-link:hover { background: rgba(255, 255, 255, .18); transform: translateY(-2px); color: #fff; }

    /* ---------- Hero ---------- */
    .rt-hero {
        background: linear-gradient(135deg, #08170f 0%, #0f3d2c 55%, #1c5a3f 100%);
        color: #fff;
        padding: 5rem 0 7.5rem;
        position: relative;
        overflow: hidden;
        isolation: isolate;
    }
    .rt-hero::before {
        content: "";
        position: absolute; inset: 0;
        background-image: url("data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20width=%2780%27%20height=%2780%27%20viewBox=%270%200%2080%2080%27%3E%3Cg%20fill=%27none%27%20stroke=%27%23e8b84a%27%20stroke-opacity=%27.2%27%20stroke-width=%271%27%20stroke-linejoin=%27round%27%3E%3Cpath%20d=%27M20%2020h40v40h-40zM40%2011.7L68.3%2040L40%2068.3L11.7%2040zM-20%20-20h40v40h-40zM0%20-28.3L28.3%200L0%2028.3L-28.3%200zM60%20-20h40v40h-40zM80%20-28.3L108.3%200L80%2028.3L51.7%200zM-20%2060h40v40h-40zM0%2051.7L28.3%2080L0%20108.3L-28.3%2080zM60%2060h40v40h-40zM80%2051.7L108.3%2080L80%20108.3L51.7%2080z%27/%3E%3C/g%3E%3Cg%20fill=%27%23e8b84a%27%20fill-opacity=%27.22%27%3E%3Ccircle%20cx=%2740%27%20cy=%2740%27%20r=%272.2%27/%3E%3Ccircle%20cx=%270%27%20cy=%270%27%20r=%272.2%27/%3E%3Ccircle%20cx=%2780%27%20cy=%270%27%20r=%272.2%27/%3E%3Ccircle%20cx=%270%27%20cy=%2780%27%20r=%272.2%27/%3E%3Ccircle%20cx=%2780%27%20cy=%2780%27%20r=%272.2%27/%3E%3C/g%3E%3C/svg%3E");
        background-size: 80px 80px;
        -webkit-mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
                mask-image: radial-gradient(ellipse at center, #000 30%, transparent 75%);
        z-index: -1;
        transform: scale(calc(1 + var(--p, 0) * .3));
        transform-origin: 50% 40%;
        will-change: transform;
    }
    .rt-spot {
        position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background: radial-gradient(420px circle at var(--mx, 50%) var(--my, 40%), rgba(232, 184, 74, .18), transparent 60%);
        opacity: 0; transition: opacity .4s;
    }
    .rt-hero:hover .rt-spot { opacity: 1; }
    .rt-blob {
        position: absolute; border-radius: 50%; z-index: -1; opacity: .5;
        filter: blur(calc(70px - var(--p, 0) * 52px));
        scale: calc(1 + var(--p, 0) * .45);
        will-change: transform, filter;
    }
    .rt-blob-1 { width: 380px; height: 380px; background: var(--green-light); top: -120px; right: -80px; animation: rtFloatA 14s ease-in-out infinite; }
    .rt-blob-2 { width: 420px; height: 420px; background: var(--green-mid); bottom: -180px; left: -100px; animation: rtFloatB 17s ease-in-out infinite; }
    .rt-blob-3 { width: 240px; height: 240px; background: var(--gold); top: 40%; left: 40%; opacity: .16; animation: rtFloatA 20s ease-in-out infinite reverse; }
    @keyframes rtFloatA { 0%, 100% { transform: translate(0,0) scale(1); } 50% { transform: translate(-50px,40px) scale(1.12); } }
    @keyframes rtFloatB { 0%, 100% { transform: translate(0,0) scale(1); } 50% { transform: translate(60px,-40px) scale(1.1); } }


    .rt-hero-grid {
        transform: scale(calc(1 + var(--p, 0) * .06));
        transform-origin: 50% 0;
        display: grid;
        grid-template-columns: 1.1fr .9fr;
        gap: 3rem;
        align-items: center;
    }
    .rt-tag {
        display: inline-flex; align-items: center; gap: 8px;
        background: rgba(255, 255, 255, .12);
        border: 1px solid rgba(255, 255, 255, .25);
        padding: .4rem 1.1rem;
        border-radius: 999px;
        font-size: .85rem; font-weight: 600;
        margin-bottom: 1.2rem;
    }
    .rt-tag .dot {
        width: 8px; height: 8px; border-radius: 50%;
        background: var(--gold);
        box-shadow: 0 0 0 0 rgba(232, 184, 74, .7);
        animation: rtPulse 2s infinite;
    }
    @keyframes rtPulse { 70% { box-shadow: 0 0 0 10px rgba(232, 184, 74, 0); } 100% { box-shadow: 0 0 0 0 rgba(232, 184, 74, 0); } }
    .rt-h1 {
        font-size: clamp(1.9rem, 4.4vw, 3.1rem);
        font-weight: 900;
        line-height: 1.45;
    }
    .rt-h1 .grad {
        background: linear-gradient(90deg, #a7f3c8, #f3d98b);
        -webkit-background-clip: text; background-clip: text;
        -webkit-text-fill-color: transparent; color: transparent;
    }
    .rt2 .rt-lead {
        color: rgba(255, 255, 255, .82);
        font-size: 1.08rem; line-height: 1.95;
        max-width: 560px;
        margin: 1.1rem 0 2.2rem;
    }
    .rt-actions { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }

    .rt-in { opacity: 0; transform: translateY(26px); animation: rtIn .9s var(--ease) forwards; }
    .rt-in.d1 { animation-delay: .15s; }
    .rt-in.d2 { animation-delay: .3s; }
    .rt-in.d3 { animation-delay: .45s; }
    .rt-in.d4 { animation-delay: .6s; }
    @keyframes rtIn { to { opacity: 1; transform: none; } }

    /* Mushaf card */
    .rt2 .rt-mushaf {
        position: relative;
        text-align: center;
        padding: 2.4rem 1.8rem 1.8rem;
        border-radius: 26px;
        background: rgba(255, 255, 255, .08);
        border: 1px solid rgba(255, 255, 255, .2);
        backdrop-filter: blur(10px);
        box-shadow: 0 30px 70px rgba(3, 15, 10, .4);
    }
    .rt-mushaf::before {
        content: "";
        position: absolute; inset: 10px;
        border-radius: 18px;
        border: 1px solid rgba(232, 184, 74, .4);
        pointer-events: none;
    }
    .rt-basmala {
        font-family: 'Amiri Quran', 'Cairo', serif;
        font-size: 1.35rem;
        color: var(--gold);
        margin-bottom: 1.4rem;
    }
    .rt-verse {
        font-family: 'Amiri Quran', 'Cairo', serif;
        font-size: clamp(1.6rem, 3vw, 2.3rem);
        line-height: 2.2;
        text-wrap: balance;
    }
    .rt-verse .nw { white-space: nowrap; }
    .rt-verse .w {
        color: rgba(255, 255, 255, .38);
        transition: color .5s var(--ease), text-shadow .5s var(--ease);
    }
    .rt-verse .w.on { color: #fff; text-shadow: 0 0 22px rgba(232, 184, 74, .55); }
    .rt-end {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.1rem; height: 2.1rem;
        margin-right: .5rem;
        border-radius: 50%;
        border: 1.5px solid var(--gold);
        color: var(--gold);
        font-family: 'Cairo', sans-serif;
        font-size: .8rem; font-weight: 700;
        vertical-align: middle;
    }
    .rt-mushaf figcaption { color: rgba(255, 255, 255, .7); font-size: .9rem; font-weight: 600; margin-top: .6rem; }
    .rt-bar { height: 4px; border-radius: 4px; background: rgba(255, 255, 255, .14); margin-top: 1.3rem; overflow: hidden; }
    .rt-bar i { display: block; height: 100%; width: 0; background: linear-gradient(90deg, var(--gold), var(--green-light)); border-radius: 4px; transition: width .6s var(--ease); }

    .rt-wave { position: absolute; bottom: -1px; left: 0; width: 100%; line-height: 0; }
    .rt-wave svg { display: block; width: 100%; height: 80px; }

    /* ---------- Feature strip ---------- */
    .rt-strip { margin-top: -3.2rem; position: relative; z-index: 10; }
    .rt-strip-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
    .rt-tile {
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 20px;
        padding: 1.4rem 1rem;
        text-align: center;
        box-shadow: 0 14px 34px rgba(16, 32, 26, .07);
        height: 100%;
    }
    .rt-ic {
        width: 54px; height: 54px;
        border-radius: 16px;
        display: inline-flex; align-items: center; justify-content: center;
        margin-bottom: .7rem;
        transition: transform .4s var(--ease);
    }
    .rt-ic svg { width: 26px; height: 26px; }
    .rt-tile:hover .rt-ic, .rt-role:hover .rt-ic { transform: scale(1.12) rotate(-6deg); }
    .ic-pine   { background: #d8efe3; color: #166a4a; }
    .ic-violet { background: #e9e5fa; color: #5b4bb5; }
    .ic-rose   { background: #fde4e8; color: #be3f58; }
    .ic-amber  { background: #fdf0cf; color: #b7791f; }
    .rt-tile strong { display: block; font-size: 1.02rem; font-weight: 800; }
    .rt-tile span.s { display: block; margin-top: .25rem; color: var(--muted); font-size: .88rem; font-weight: 600; line-height: 1.6; }

    /* ---------- Section heads ---------- */
    .rt-sec { padding: 4.5rem 0 1rem; scroll-margin-top: 70px; }
    .rt-sec-head { margin-bottom: 2rem; }
    .rt-sec-head h2 { font-size: 1.7rem; font-weight: 800; position: relative; padding-right: 16px; margin-bottom: .3rem; }
    .rt-sec-head h2::before {
        content: ""; position: absolute; right: 0; top: 10%; bottom: 10%;
        width: 5px; border-radius: 5px;
        background: linear-gradient(180deg, var(--gold), var(--green-light));
    }
    .rt-sec-head p { color: var(--muted); padding-right: 16px; }

    /* ---------- Roles ---------- */
    .rt-roles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; }
    .rt-role {
        height: 100%;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 22px;
        padding: 1.8rem 1.6rem;
        box-shadow: 0 10px 28px rgba(16, 32, 26, .05);
        position: relative;
        overflow: hidden;
    }
    .rt-role::before {
        content: "";
        position: absolute; top: 0; right: 0; left: 0; height: 4px;
        background: linear-gradient(90deg, var(--green), var(--green-mid));
    }
    .rt-role:nth-child(2)::before { background: linear-gradient(90deg, var(--green-mid), var(--violet)); }
    .rt-role:nth-child(3)::before { background: linear-gradient(90deg, var(--gold-deep), var(--green)); }
    .rt-role h3 { font-size: 1.2rem; font-weight: 800; margin-bottom: .35rem; }
    .rt-role > p { color: var(--muted); font-size: .92rem; line-height: 1.9; margin-bottom: 1rem; }
    .rt-role li {
        position: relative;
        padding: .45rem 1.9rem .45rem 0;
        font-size: .95rem; font-weight: 600; color: var(--ink-soft);
        border-top: 1px dashed var(--line);
    }
    .rt-role li::before {
        content: "";
        position: absolute; right: 0; top: 50%;
        width: 18px; height: 18px; margin-top: -9px;
        border-radius: 50%;
        background: #d8efe3
            url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23166a4a' stroke-width='3.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 12.5l4 4 8-9'/%3E%3C/svg%3E")
            center / 11px no-repeat;
    }

    /* ---------- Steps ---------- */
    .rt-steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; }
    .rt-step-card {
        height: 100%;
        position: relative;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 22px;
        padding: 2.2rem 1.6rem 1.7rem;
        text-align: center;
        box-shadow: 0 10px 28px rgba(16, 32, 26, .05);
    }
    .rt-step-card::before {
        content: counter(rt-step, arabic-indic);
        counter-increment: none;
        position: absolute; top: -18px; right: 50%; margin-right: -18px;
        width: 36px; height: 36px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--green), var(--green-mid));
        color: #fff; font-weight: 800;
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 8px 18px rgba(22, 106, 74, .3);
    }
    .rt-steps { counter-reset: rt-step; }
    .rt-step { counter-increment: rt-step; }
    .rt-step-card > svg { width: 38px; height: 38px; color: var(--green); margin-bottom: .8rem; }
    .rt-step-card h3 { font-size: 1.08rem; font-weight: 800; margin-bottom: .35rem; }
    .rt-step-card p { color: var(--muted); font-size: .92rem; line-height: 1.9; }

    /* ---------- Closing band ---------- */
    .rt-close { padding: 4.5rem 20px 2rem; }
    .rt-close .rt-wrap {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1.5rem;
        background: linear-gradient(135deg, #08170f 0%, #0f3d2c 55%, #1c5a3f 100%);
        color: #fff;
        border-radius: 28px;
        padding: 2.6rem 2.4rem;
        max-width: 1100px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 24px 50px rgba(10, 31, 23, .25);
    }
    .rt-close .rt-wrap::after {
        content: "";
        position: absolute; width: 260px; height: 260px; border-radius: 50%;
        left: -80px; bottom: -120px;
        background: rgba(232, 184, 74, .16);
        pointer-events: none;
    }
    .rt-close h2 { font-size: 1.7rem; font-weight: 800; margin-bottom: .3rem; }
    .rt-close p { color: rgba(255, 255, 255, .8); }
    .rt-close .rt-btn { position: relative; z-index: 1; }

    /* ---------- Credit ---------- */
    .rt-credit { padding: 0 20px 2.5rem; text-align: center; }
    .rt-credit-box {
        display: inline-flex; align-items: center; gap: 14px;
        padding: .65rem 1.3rem .65rem 1.1rem;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 18px;
        box-shadow: 0 10px 28px rgba(16, 32, 26, .05);
        text-align: right;
    }
    .rt-credit-logo { display: block; height: 44px; width: auto; max-width: 120px; object-fit: contain; }
    .rt-credit-box:not(.no-logo) .rt-credit-text { padding-right: 14px; border-right: 1px solid var(--line); }
    .rt-credit-text small { display: block; color: var(--muted); font-size: .78rem; font-weight: 600; line-height: 1.5; }
    .rt-credit-text strong { display: block; color: var(--ink); font-size: 1rem; font-weight: 800; line-height: 1.6; }


    .rt-credit-box {
        position: relative; overflow: hidden;
        color: inherit; cursor: pointer;
        transition: transform .2s ease-out, box-shadow .35s var(--ease), border-color .35s;
        will-change: transform;
    }
    .rt-credit-box:hover { border-color: rgba(201, 154, 46, .6); box-shadow: 0 18px 40px rgba(16, 32, 26, .13); color: inherit; }
    .rt-credit-box:not(.is-tilting):hover { transform: translateY(-4px); }
    .rt-credit-box.is-tilting { transform: perspective(900px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)) translateY(-4px); }
    /* gold light sweeping across every few seconds */
    .rt-credit-box::before {
        content: ""; position: absolute; inset: 0;
        background: linear-gradient(110deg, transparent 35%, rgba(232, 184, 74, .28) 50%, transparent 65%);
        transform: translateX(-130%);
        animation: rtCreditShine 5.5s ease-in-out infinite;
        pointer-events: none;
    }
    /* soft light that follows the cursor */
    .rt-credit-box::after {
        content: ""; position: absolute; inset: 0;
        background: radial-gradient(220px circle at var(--px, 50%) var(--py, 50%), rgba(60, 184, 135, .16), transparent 60%);
        opacity: 0; transition: opacity .3s; pointer-events: none;
    }
    .rt-credit-box:hover::after { opacity: 1; }
    @keyframes rtCreditShine { 0%, 60% { transform: translateX(-130%); } 85%, 100% { transform: translateX(130%); } }

    .rt-credit-logo { animation: rtCreditFloat 4s ease-in-out infinite; transition: transform .5s var(--ease); }
    .rt-credit-box:hover .rt-credit-logo { transform: rotate(-6deg) scale(1.1); }
    @keyframes rtCreditFloat { 0%, 100% { translate: 0 0; } 50% { translate: 0 -3px; } }

    .rt-credit-text strong { transition: color .3s; }
    .rt-credit-box:hover .rt-credit-text strong { color: var(--green); }

    .rt-credit-fb {
        display: inline-flex; align-items: center; justify-content: center;
        width: 32px; height: 32px; flex: none;
        border-radius: 50%;
        background: #e7f3ec; color: var(--green);
        transition: background .3s, color .3s, transform .4s var(--ease);
    }
    .rt-credit-fb svg { width: 18px; height: 18px; }
    .rt-credit-box:hover .rt-credit-fb { background: #1877f2; color: #fff; transform: translateX(-3px) rotate(-8deg) scale(1.12); }

    /* ---------- Reveal (only when JS is on) ---------- */
    .rt-js .rt-reveal {
        opacity: 0; transform: translateY(30px);
        transition: opacity .7s var(--ease), transform .7s var(--ease);
        transition-delay: var(--d, 0s);
    }
    .rt-js .rt-reveal.visible { opacity: 1; transform: none; }

    /* ---------- 3D tilt ---------- */
    .rt-tilt .rt-tile, .rt-tilt .rt-role, .rt-tilt .rt-step-card {
        transition: transform .15s ease-out, box-shadow .4s var(--ease), border-color .4s;
        will-change: transform;
        position: relative;
    }
    .rt-tilt .rt-tile::after, .rt-tilt .rt-role::after, .rt-tilt .rt-step-card::after {
        content: "";
        position: absolute; inset: 0; border-radius: inherit;
        background: radial-gradient(260px circle at var(--px, 50%) var(--py, 50%), rgba(255,255,255,.35), transparent 60%);
        opacity: 0; transition: opacity .3s; pointer-events: none;
    }
    .rt-tilt .rt-tile:hover::after, .rt-tilt .rt-role:hover::after, .rt-tilt .rt-step-card:hover::after { opacity: 1; }
    .rt-tilt .is-tilting {
        transform: perspective(900px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)) translateY(-6px);
        box-shadow: 0 26px 50px rgba(16, 32, 26, .13);
    }
    @media (hover: none) {
        .rt-tile:active, .rt-role:active, .rt-step-card:active { transform: translateY(-3px); }
    }

    /* ---------- Bottom contact sheet (appears at page end) ---------- */
    .rt2 { padding-bottom: 6rem; }
    .rt-sheet {
        position: fixed; z-index: 70; left: 0; right: 0;
        bottom: calc(12px + env(safe-area-inset-bottom, 0px));
        padding: 0 12px; display: flex; justify-content: center;
        transform: translateY(140%); opacity: 0; visibility: hidden; pointer-events: none;
        transition: transform .6s var(--ease), opacity .35s, visibility 0s linear .6s;
    }
    .rt-sheet.show { transform: none; opacity: 1; visibility: visible; pointer-events: auto; transition: transform .6s var(--ease), opacity .35s, visibility 0s; }
    .rt-sheet-in {
        position: relative; width: 100%; max-width: 780px;
        display: flex; align-items: center; gap: 14px;
        padding: .9rem 1.1rem; background: rgba(255, 255, 255, .96);
        -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
        border: 1px solid rgba(15, 61, 44, .12); border-radius: 22px;
        box-shadow: 0 18px 50px rgba(8, 23, 15, .28);
    }
    .rt-sheet-in::before {
        content: ""; position: absolute; top: 0; left: 24px; right: 24px; height: 3px;
        border-radius: 0 0 4px 4px; background: linear-gradient(90deg, var(--gold), var(--green-light));
    }
    .rt-sheet .ico { width: 46px; height: 46px; border-radius: 14px; flex: none; display: grid; place-items: center; color: #fff; background: linear-gradient(135deg, #1f7a56, #0f3d2c); }
    .rt-sheet .ico svg { width: 24px; height: 24px; }
    .rt-sheet .txt { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .rt-sheet .txt strong { font-size: 1rem; font-weight: 800; color: #0f3d2c; line-height: 1.4; }
    .rt-sheet .txt span { font-size: .85rem; color: #5a6b62; line-height: 1.5; }
    .rt-sheet .acts { display: flex; gap: 8px; flex: none; }
    .rt-sheet .acts a {
        display: inline-flex; align-items: center; gap: 7px; padding: .6rem 1.05rem; border-radius: 999px;
        font-size: .9rem; font-weight: 800; text-decoration: none; white-space: nowrap;
        transition: transform .2s var(--ease), box-shadow .2s;
    }
    .rt-sheet .acts a[hidden] { display: none; }
    .rt-sheet .acts a svg { width: 17px; height: 17px; }
    .rt-sheet .acts .wa { background: #25a864; color: #fff; box-shadow: 0 8px 18px rgba(37, 168, 100, .35); }
    .rt-sheet .acts .tel { background: #fff; color: #0f3d2c; border: 1.5px solid rgba(15, 61, 44, .25); }
    .rt-sheet .acts a:hover { transform: translateY(-2px); }
    .rt-sheet a:focus-visible { outline: 3px solid var(--green-light); outline-offset: 2px; }
    @media (max-width: 575px) {
        .rt2 { padding-bottom: 11rem; }
        .rt-sheet-in { flex-wrap: wrap; gap: 10px 12px; padding: 1rem 1rem .9rem; }
        .rt-sheet .txt { flex: 1 1 calc(100% - 62px); }
        .rt-sheet .acts { flex: 1 1 100%; }
        .rt-sheet .acts a { flex: 1; justify-content: center; }
    }

    /* ---------- Responsive ---------- */
    @media (max-width: 991px) {
        .rt-hero { padding: 3.5rem 0 6.5rem; }
        .rt-hero-grid { grid-template-columns: 1fr; gap: 2.2rem; text-align: center; }
        .rt2 .rt-lead { margin-left: auto; margin-right: auto; }
        .rt-actions { justify-content: center; }
        .rt-strip-grid { grid-template-columns: repeat(2, 1fr); }
        .rt-roles, .rt-steps { grid-template-columns: 1fr; }
        .rt-steps { gap: 30px; }
        .rt-close .rt-wrap { justify-content: center; text-align: center; }
    }

    @media (max-width: 575px) {
        .rt-wrap { padding: 0 16px; }
        .rt-hero { padding: 3rem 0 6rem; }
        .rt-actions { flex-direction: column; align-items: stretch; }
        .rt-actions .rt-btn, .rt-actions .rt-link { justify-content: center; }
        .rt-mushaf { padding: 2.2rem 1.2rem 1.5rem; }
        .rt-strip-grid { gap: 12px; }
        .rt-tile { padding: 1.1rem .7rem; }
        .rt-sec { padding-top: 3.5rem; }
        .rt-sec-head h2, .rt-close h2 { font-size: 1.45rem; }
        .rt-close { padding: 3.5rem 16px 1.6rem; }
        .rt-credit { padding: 0 16px 2rem; }
        .rt-close .rt-wrap { padding: 2rem 1.4rem; }
        .rt-close .rt-btn { width: 100%; justify-content: center; }
    }

    /* ---------- Reduced motion ---------- */
    @media (prefers-reduced-motion: reduce) {
        .rt2 *, .rt2 *::before, .rt2 *::after { animation: none !important; transition: none !important; }
        html { scroll-behavior: auto; }
        .rt-in, .rt-js .rt-reveal { opacity: 1 !important; transform: none !important; }
        .rt-glow, .rt-spot { display: none; }
    }

    /* ---------- Launch announcement popup ---------- */
    .rt-close-acts { display: flex; flex-wrap: wrap; gap: 12px; position: relative; z-index: 1; }
    .rt-ann { position: fixed; inset: 0; z-index: 3000; display: none; align-items: center; justify-content: center; padding: 16px; background: rgba(5, 18, 12, .72); backdrop-filter: blur(4px); }
    .rt-ann.open { display: flex; animation: rtAnnIn .35s var(--ease); }
    @keyframes rtAnnIn { from { opacity: 0; } to { opacity: 1; } }
    .rt-ann-box { position: relative; width: min(460px, 100%); max-height: 100%; overflow: auto; background: #0f3d2c; border: 1px solid rgba(232, 184, 74, .5); border-radius: 24px; box-shadow: 0 30px 80px rgba(0, 0, 0, .5); }
    .rt-ann-box img { display: block; width: 100%; height: auto; }
    .rt-ann-acts { display: flex; gap: 10px; padding: 14px 16px 18px; background: #12483a; }
    .rt-ann-acts .rt-btn { flex: 1; justify-content: center; padding: .75rem 1rem; }
    .rt-ann-acts .rt-link { padding: .75rem 1.2rem; }
    .rt-ann-x { position: absolute; top: 10px; left: 10px; z-index: 2; width: 38px; height: 38px; border-radius: 50%; border: 1px solid rgba(255, 255, 255, .35); background: rgba(8, 23, 15, .7); color: #fff; font-size: 22px; line-height: 1; cursor: pointer; }
    .rt-ann-x:hover { background: rgba(8, 23, 15, .95); }
    @media (max-width: 480px) { .rt-ann-acts { flex-direction: column; } }
    @media (prefers-reduced-motion: reduce) { .rt-ann.open { animation: none; } }
</style>
</head>
<body>

<script>document.documentElement.classList.add('rt-js');</script>

<div class="rt2" dir="rtl">
    <div class="rt-progress" id="rtProgress"></div>
    <div class="rt-glow" id="rtGlow" aria-hidden="true"></div>

    
    <section class="rt-hero" id="rtHero">
        <span class="rt-spot"></span>
        <span class="rt-blob rt-blob-1"></span>
        <span class="rt-blob rt-blob-2"></span>
        <span class="rt-blob rt-blob-3"></span>


        <div class="rt-wrap rt-hero-grid">
            <div class="rt-hero-copy">
                <span class="rt-tag rt-in"><span class="dot"></span> منصة تجمعنا على كتاب الله</span>
                <h1 class="rt-h1 rt-in d1">بالقرآن نرتقي… <span class="grad">وبالإتقان نمضي</span></h1>
                <p class="rt-lead rt-in d2">رَتِّل هي منظومة مركز الجليل الأعلى لتنظيم الحلقات ومتابعة الحضور وتوثيق الحفظ والمراجعة، لتطمئنّ على مسيرة ابنك مع كتاب الله، ويتعرّف الزائر على المركز بسهولة.</p>
                <div class="rt-actions rt-in d3">
                    <a class="rt-btn rt-btn-gold rt-magnetic" id="rtDownloadHero" href="{{ $rtDownloadUrl }}" download="rattil.apk"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0l-5-5m5 5l5-5M5 21h14"/></svg> حمّل التطبيق</a>
                    <a class="rt-btn rt-btn-ghost" href="{{ route('login') }}">تسجيل الدخول
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
                    </a>
                </div>
            </div>

            <figure class="rt-mushaf rt-in d4" aria-label="سورة القمر، الآية ١٧">
                <div class="rt-basmala">بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ</div>
                <p class="rt-verse" id="rtVerse"><span class="w">وَلَقَدْ</span> <span class="w">يَسَّرْنَا</span> <span class="w">الْقُرْآنَ</span> <span class="w">لِلذِّكْرِ</span> <span class="w">فَهَلْ</span> <span class="w">مِن</span> <span class="nw"><span class="w">مُّدَّكِرٍ</span><span class="rt-end">١٧</span></span></p>
                <figcaption>سورة القمر</figcaption>
                <div class="rt-bar" aria-hidden="true"><i id="rtFill"></i></div>
            </figure>
        </div>

        <div class="rt-wave">
            <svg viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true">
                <path fill="#f3f7f4" d="M0,0 C360,76 1080,76 1440,0 L1440,80 L0,80 Z"/>
            </svg>
        </div>
    </section>

    
    <section class="rt-strip">
        <div class="rt-wrap">
            <div class="rt-strip-grid rt-tilt">
                <div class="rt-reveal" style="--d:0s">
                    <div class="rt-tile">
                        <span class="rt-ic ic-pine"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg></span>
                        <strong>حلقات منظّمة</strong>
                        <span class="s">مواعيد واضحة لابنك</span>
                    </div>
                </div>
                <div class="rt-reveal" style="--d:.1s">
                    <div class="rt-tile">
                        <span class="rt-ic ic-violet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M8 3v4M16 3v4M9 13l2.2 2.2L15.5 11"/></svg></span>
                        <strong>متابعة الحضور</strong>
                        <span class="s">اطمئنان على انتظامه</span>
                    </div>
                </div>
                <div class="rt-reveal" style="--d:.2s">
                    <div class="rt-tile">
                        <span class="rt-ic ic-rose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v13M3 5.5C5 4.5 8 4.5 12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5-4-2.5-7-2.5-9-1.5z"/></svg></span>
                        <strong>توثيق الحفظ</strong>
                        <span class="s">سجل إنجاز لكل طالب</span>
                    </div>
                </div>
                <div class="rt-reveal" style="--d:.3s">
                    <div class="rt-tile">
                        <span class="rt-ic ic-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20h18M6 16v-4M11 16V8M16 16v-6M20 7l-3 3"/></svg></span>
                        <strong>مراجعة مستمرة</strong>
                        <span class="s">تقدّم يظهر بوضوح</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    
    <section class="rt-sec" id="about">
        <div class="rt-wrap">
            <div class="rt-sec-head rt-reveal">
                <h2>أهلًا بكم… ولكلٍّ ما يحتاجه</h2>
                <p>للأهل طمأنينة، وللطالب إنجاز، وللزائر بابٌ مفتوح.</p>
            </div>
            <div class="rt-roles rt-tilt">
                <div class="rt-reveal" style="--d:0s">
                    <article class="rt-role">
                        <span class="rt-ic ic-pine"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg></span>
                        <h3>وليّ الأمر</h3>
                        <p>اطمئنان على ابنك ومعرفة بمسيرته مع القرآن.</p>
                        <ul>
                            <li>معرفة موعد حلقة ابنك</li>
                            <li>متابعة انتظامه في الحضور</li>
                            <li>الاطّلاع على حفظه ومراجعته</li>
                        </ul>
                    </article>
                </div>
                <div class="rt-reveal" style="--d:.12s">
                    <article class="rt-role">
                        <span class="rt-ic ic-violet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M8 3v4M16 3v4M9 13l2.2 2.2L15.5 11"/></svg></span>
                        <h3>الزائر</h3>
                        <p>تعرّف على المركز وحلقاته بكل سهولة.</p>
                        <ul>
                            <li>التعرّف على المركز وحلقاته</li>
                            <li>التواصل مع الإدارة لتسجيل طالب جديد</li>
                            <li>متابعة أخبار المركز على فيسبوك</li>
                        </ul>
                    </article>
                </div>
                <div class="rt-reveal" style="--d:.24s">
                    <article class="rt-role">
                        <span class="rt-ic ic-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg></span>
                        <h3>الطالب</h3>
                        <p>مسار تعلّمه واضح وإنجازه موثّق.</p>
                        <ul>
                            <li>متابعة الحفظ والمراجعة</li>
                            <li>معرفة مواعيد الحلقة</li>
                            <li>متابعة سجل الحضور</li>
                        </ul>
                    </article>
                </div>
            </div>
        </div>
    </section>

    
    <section class="rt-sec">
        <div class="rt-wrap">
            <div class="rt-sec-head rt-reveal">
                <h2>كيف تبدأ مع ابنك؟</h2>
                <p>ثلاث خطوات بسيطة لتكون قريبًا من مسيرته.</p>
            </div>
            <ol class="rt-steps rt-tilt">
                <li class="rt-step rt-reveal" style="--d:0s">
                    <div class="rt-step-card">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/></svg>
                        <h3>سجّل ابنك في المركز</h3>
                        <p>تواصل مع إدارة المركز لتسجيله وتحديد حلقته.</p>
                    </div>
                </li>
                <li class="rt-step rt-reveal" style="--d:.12s">
                    <div class="rt-step-card">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v13M3 5.5C5 4.5 8 4.5 12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5-4-2.5-7-2.5-9-1.5z"/></svg>
                        <h3>استلم بيانات الدخول</h3>
                        <p>يوفّر لك المركز بيانات الدخول لتبدأ المتابعة.</p>
                    </div>
                </li>
                <li class="rt-step rt-reveal" style="--d:.24s">
                    <div class="rt-step-card">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20h18M6 16v-4M11 16V8M16 16v-6M20 7l-3 3"/></svg>
                        <h3>تابع تقدّمه</h3>
                        <p>اطّلع على الحضور والحفظ والمراجعة باستمرار.</p>
                    </div>
                </li>
            </ol>
        </div>
    </section>

    
    <section class="rt-close rt-reveal">
        <div class="rt-wrap">
            <div>
                <h2>أنت شريكه في كل خطوة مع القرآن</h2>
                <p>سجّل دخولك وتابع مسيرته، أو تواصل مع إدارة المركز للتسجيل.</p>
            </div>
            <div class="rt-close-acts">
                <a class="rt-btn rt-btn-gold rt-magnetic" id="rtDownloadClose" href="{{ $rtDownloadUrl }}" download="rattil.apk"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0l-5-5m5 5l5-5M5 21h14"/></svg> حمّل التطبيق</a>
                <a class="rt-link" href="{{ route('login') }}">تسجيل الدخول</a>
            </div>
        </div>
    </section>

    
    <footer class="rt-credit rt-reveal">
        
        <a class="rt-credit-box" href="https://www.facebook.com/profile.php?id=100064844764991" target="_blank" rel="noopener noreferrer" title="صفحة مركز الجليل الأعلى على فيسبوك" aria-label="صُنع لصالح مركز الجليل الأعلى — فتح صفحته على فيسبوك">
            <img class="rt-credit-logo" src="{{ asset('assets/img/jalil-logo.png') }}" alt="شعار مركز الجليل الأعلى" height="44" onerror="this.parentNode.classList.add('no-logo');this.remove();">
            <span class="rt-credit-text">
                <small>صُنع لصالح</small>
                <strong>مركز الجليل الأعلى</strong>
            </span>
            <span class="rt-credit-fb" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.5 21v-8h2.7l.4-3.2h-3.1V7.8c0-.9.3-1.5 1.6-1.5h1.7V3.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4.1 1.5-4.1 4.2v2.3H7.5V13h2.8v8z"/></svg></span>
        </a>
    </footer>

    
    {{-- نافذة إعلان إطلاق التطبيق: صورة الإعلان في public/assets/img/ratil-launch.png --}}
    <div class="rt-ann" id="rtAnn" role="dialog" aria-modal="true" aria-label="إعلان إطلاق منصة وتطبيق رَتِّل" aria-hidden="true">
        <div class="rt-ann-box">
            <button type="button" class="rt-ann-x" id="rtAnnClose" aria-label="إغلاق">&times;</button>
            <img src="{{ asset('assets/img/ratil-launch.png') }}" alt="إطلاق منصة وتطبيق رَتِّل - مركز الجليل الأعلى" onerror="document.getElementById('rtAnn').style.display='none';">
            <div class="rt-ann-acts">
                <a class="rt-btn rt-btn-gold" id="rtDownloadPopup" href="{{ $rtDownloadUrl }}" download="rattil.apk"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0l-5-5m5 5l5-5M5 21h14"/></svg> حمّل التطبيق</a>
                <a class="rt-link" href="{{ route('login') }}">تسجيل الدخول</a>
            </div>
        </div>
    </div>

    <aside class="rt-sheet" id="rtSheet" aria-label="التواصل مع إدارة المركز" aria-hidden="true">
        <div class="rt-sheet-in">
            <span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3Z"/><path d="M21 16v2a4 4 0 0 1-4 4h-5"/></svg></span>
            <div class="txt">
                <strong>هل لديك استفسار أو تودّ تسجيل ابنك؟</strong>
                <span>إدارة المركز بخدمتكم، تواصلوا معنا مباشرة.</span>
            </div>
            <div class="acts">
                <a class="wa" id="rtSheetWa" hidden target="_blank" rel="noopener noreferrer" tabindex="-1">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 20.5l1.6-5.4A8.4 8.4 0 1 1 21 11.5z"/></svg>
                    واتساب
                </a>
                <a class="tel" id="rtSheetTel" hidden tabindex="-1">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>
                    اتصال
                </a>
            </div>
        </div>
    </aside>
</div>


<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var bar = document.getElementById('rtProgress');

    /* Scroll progress */
    function onScroll() {
        var y = window.pageYOffset || document.documentElement.scrollTop;
        var h = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.width = (h > 0 ? (y / h) * 100 : 0) + '%';
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* Hero: scroll-linked zoom + de-blur (--p goes 0 -> 1 across the hero height) */
    if (!reduce) {
        var heroEl = document.getElementById('rtHero');
        var ticking = false;
        function heroScroll() {
            var y = window.pageYOffset || document.documentElement.scrollTop;
            var p = Math.min(1, Math.max(0, y / (heroEl.offsetHeight * 0.9)));
            heroEl.style.setProperty('--p', p.toFixed(3));
            ticking = false;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(heroScroll); }
        }, { passive: true });
        heroScroll();
    }

    /* Reveal on scroll */
    var revealEls = document.querySelectorAll('.rt-reveal');
    if ('IntersectionObserver' in window && !reduce) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) { e.target.classList.add('visible'); io.unobserve(e.target); }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        revealEls.forEach(function (el) { io.observe(el); });
    } else {
        revealEls.forEach(function (el) { el.classList.add('visible'); });
    }

    /* Verse: words light up one by one, looping */
    var words = document.querySelectorAll('#rtVerse .w');
    var fill = document.getElementById('rtFill');
    if (words.length) {
        if (reduce) {
            words.forEach(function (w) { w.classList.add('on'); });
            fill.style.width = '100%';
        } else {
            var idx = 0;
            (function stepVerse() {
                if (idx < words.length) {
                    words[idx].classList.add('on');
                    idx++;
                    fill.style.width = (idx / words.length * 100) + '%';
                    setTimeout(stepVerse, 750);
                } else {
                    setTimeout(function () {
                        words.forEach(function (w) { w.classList.remove('on'); });
                        fill.style.width = '0%';
                        idx = 0;
                        setTimeout(stepVerse, 600);
                    }, 2600);
                }
            })();
        }
    }

    /* Mouse effects (desktop only) */
    var canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    if (canHover && !reduce) {
        /* Cursor glow */
        var glow = document.getElementById('rtGlow');
        var gx = 0, gy = 0, tx = 0, ty = 0, running = false;
        function loop() {
            gx += (tx - gx) * 0.12; gy += (ty - gy) * 0.12;
            glow.style.transform = 'translate(' + gx + 'px,' + gy + 'px)';
            if (Math.abs(tx - gx) > 0.5 || Math.abs(ty - gy) > 0.5) requestAnimationFrame(loop);
            else running = false;
        }
        document.addEventListener('mousemove', function (e) {
            tx = e.clientX; ty = e.clientY;
            glow.classList.add('on');
            if (!running) { running = true; requestAnimationFrame(loop); }
        });
        document.addEventListener('mouseleave', function () { glow.classList.remove('on'); });

        /* Hero spotlight + parallax */
        var hero = document.getElementById('rtHero');
        var layers = hero.querySelectorAll('.rt-float');
        var blobs = hero.querySelectorAll('.rt-blob');
        hero.addEventListener('mousemove', function (e) {
            var r = hero.getBoundingClientRect();
            var nx = (e.clientX - r.left) / r.width - 0.5;
            var ny = (e.clientY - r.top) / r.height - 0.5;
            hero.style.setProperty('--mx', (nx + 0.5) * 100 + '%');
            hero.style.setProperty('--my', (ny + 0.5) * 100 + '%');
            layers.forEach(function (el) {
                var d = parseFloat(el.getAttribute('data-depth')) || 20;
                el.style.transform = 'translate(' + (-nx * d) + 'px,' + (-ny * d) + 'px)';
            });
            blobs.forEach(function (el, i) {
                var d = 18 + i * 10;
                el.style.translate = (nx * d) + 'px ' + (ny * d) + 'px';
            });
        });
        hero.addEventListener('mouseleave', function () {
            layers.forEach(function (el) { el.style.transform = ''; });
            blobs.forEach(function (el) { el.style.translate = ''; });
        });

        /* 3D tilt + shine */
        document.querySelectorAll('.rt-tilt .rt-tile, .rt-tilt .rt-role, .rt-tilt .rt-step-card').forEach(function (card) {
            card.addEventListener('mousemove', function (e) {
                var r = card.getBoundingClientRect();
                var x = (e.clientX - r.left) / r.width;
                var y = (e.clientY - r.top) / r.height;
                card.classList.add('is-tilting');
                card.style.setProperty('--ry', ((x - 0.5) * -8).toFixed(2) + 'deg');
                card.style.setProperty('--rx', ((y - 0.5) * 8).toFixed(2) + 'deg');
                card.style.setProperty('--px', (x * 100) + '%');
                card.style.setProperty('--py', (y * 100) + '%');
            });
            card.addEventListener('mouseleave', function () {
                card.classList.remove('is-tilting');
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
            });
        });

        /* Credit box: tilt + cursor light */
        var credit = document.querySelector('.rt-credit-box');
        if (credit) {
            credit.addEventListener('mousemove', function (e) {
                var r = credit.getBoundingClientRect();
                var x = (e.clientX - r.left) / r.width;
                var y = (e.clientY - r.top) / r.height;
                credit.classList.add('is-tilting');
                credit.style.setProperty('--ry', ((x - 0.5) * -10).toFixed(2) + 'deg');
                credit.style.setProperty('--rx', ((y - 0.5) * 10).toFixed(2) + 'deg');
                credit.style.setProperty('--px', (x * 100) + '%');
                credit.style.setProperty('--py', (y * 100) + '%');
            });
            credit.addEventListener('mouseleave', function () {
                credit.classList.remove('is-tilting');
                credit.style.setProperty('--rx', '0deg');
                credit.style.setProperty('--ry', '0deg');
            });
        }

        /* Magnetic buttons */
        document.querySelectorAll('.rt-magnetic').forEach(function (btn) {
            btn.addEventListener('mousemove', function (e) {
                var r = btn.getBoundingClientRect();
                var dx = (e.clientX - (r.left + r.width / 2)) * 0.25;
                var dy = (e.clientY - (r.top + r.height / 2)) * 0.35;
                btn.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
            });
            btn.addEventListener('mouseleave', function () { btn.style.transform = ''; });
        });
    }

    /* Contact sheet: slides up when the visitor reaches the end of the page */
    (function () {
        /* أرقام التواصل: بصيغة دولية بدون + ولا أصفار. اتركها فارغة لإخفاء الخيار. */
        var CONTACT = { whatsapp: '970567252624', phone: '970567252624' };

        var sheet = document.getElementById('rtSheet');
        var sWa = document.getElementById('rtSheetWa');
        var sTel = document.getElementById('rtSheetTel');
        var digits = function (v) { return String(v || '').replace(/[^\d]/g, ''); };
        var w = digits(CONTACT.whatsapp), p = digits(CONTACT.phone);
        if (w) { sWa.href = 'https://wa.me/' + w; sWa.hidden = false; }
        if (p) { sTel.href = 'tel:+' + p; sTel.hidden = false; }

        var sheetOn = false;
        function setSheet(on) {
            if (on === sheetOn) return;
            sheetOn = on;
            sheet.classList.toggle('show', on);
            sheet.setAttribute('aria-hidden', on ? 'false' : 'true');
            [sWa, sTel].forEach(function (el) { el.tabIndex = on ? 0 : -1; });
        }
        function checkEnd() {
            if (!w && !p) return;
            var d = document.documentElement;
            var y = window.pageYOffset || d.scrollTop;
            var left = d.scrollHeight - (y + window.innerHeight);
            var longPage = d.scrollHeight > window.innerHeight * 1.6;
            setSheet(longPage && left < 140);
        }
        window.addEventListener('scroll', checkEnd, { passive: true });
        window.addEventListener('resize', checkEnd);
    })();
})();
</script>

<script>
(function(){
    var box=document.getElementById('rtAnn'); if(!box) return;
    var KEY='rtLaunchAnn1';
    function open(){ box.classList.add('open'); box.setAttribute('aria-hidden','false'); }
    function close(){ box.classList.remove('open'); box.setAttribute('aria-hidden','true'); try{sessionStorage.setItem(KEY,'1');}catch(e){} }
    var seen=false; try{seen=sessionStorage.getItem(KEY)==='1';}catch(e){}
    /* لا تفتح النافذة إلا بعد تحميل صورة الإعلان بنجاح (الصورة اختيارية) */
    var img=box.querySelector('img');
    function schedule(){ if(!seen) setTimeout(open,900); }
    if(img){
        if(img.complete && img.naturalWidth>0) schedule();
        else if(img.complete) box.remove();
        else {
            img.addEventListener('load',schedule);
            img.addEventListener('error',function(){ box.remove(); });
        }
    }
    document.getElementById('rtAnnClose').addEventListener('click',close);
    box.addEventListener('click',function(e){ if(e.target===box) close(); });
    document.addEventListener('keydown',function(e){ if(e.key==='Escape' && box.classList.contains('open')) close(); });
})();
</script>
</body>
</html>
