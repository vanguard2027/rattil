@extends('layouts.dashboard')

@section('title', 'الإشعارات')

@section('content')
<div class="notifications-heading">
    <div class="notifications-heading-icon" aria-hidden="true">🔔</div>
    <div class="notifications-heading-copy">
        <span class="eyebrow">مساحة الطالب</span>
        <h2>الإشعارات</h2>
        <p>رسائل إدارة المركز وتنبيهاته الخاصة بك.</p>
    </div>
    <div class="notifications-summary"><strong>{{ $unreadCount }}</strong><span>غير مقروء</span></div>
</div>

<section class="notifications-list" aria-label="قائمة الإشعارات">
    @forelse($messages as $message)
        <article class="notification-card {{ $message->read_at ? 'is-read' : 'is-unread' }}">
            <div class="notification-card-top">
                <div class="notification-title-wrap">
                    <span class="notification-dot" aria-hidden="true"></span>
                    <h3>{{ $message->title }}</h3>
                </div>
                <span class="notification-status {{ $message->read_at ? 'read' : 'unread' }}">{{ $message->read_at ? 'مقروء' : 'جديد' }}</span>
            </div>
            <p class="notification-body">{{ $message->body }}</p>
            <div class="notification-card-footer">
                <span class="notification-meta"><span aria-hidden="true">إدارة المركز</span><span class="notification-meta-separator">·</span><time>{{ $message->created_at->format('Y-m-d · H:i') }}</time></span>
                @if(!$message->read_at)
                    <form method="POST" action="{{ route('student.notifications.read', $message) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-brand" type="submit">تحديد كمقروء</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <div class="notifications-empty">
            <span class="notifications-empty-icon" aria-hidden="true">✓</span>
            <h3>ما في إشعارات حاليًا</h3>
            <p>رح تظهر هون أي رسالة بتوصلك من إدارة المركز.</p>
        </div>
    @endforelse
</section>

<div class="notifications-pagination">{{ $messages->links() }}</div>
@endsection

@push('styles')
<style>
    .notifications-heading { display:flex; align-items:center; gap:1rem; margin-bottom:1.25rem; padding:1.25rem 1.5rem; border:1px solid #e2ebe5; border-radius:1.1rem; background:linear-gradient(120deg,#fff 55%,#f0f8f3); box-shadow:0 8px 24px rgba(19,55,37,.045); }
    .notifications-heading-icon { display:grid; place-items:center; flex:0 0 3.2rem; width:3.2rem; height:3.2rem; border-radius:1rem; background:#e8f4ed; font-size:1.35rem; }
    .notifications-heading-copy { flex:1; }
    .notifications-heading-copy .eyebrow { color:#39815f; font-size:.78rem; font-weight:700; }
    .notifications-heading-copy h2 { margin:.1rem 0; color:#183d2e; font-size:1.35rem; font-weight:800; }
    .notifications-heading-copy p { margin:0; color:#718078; font-size:.9rem; }
    .notifications-summary { display:flex; align-items:center; gap:.45rem; padding:.55rem .85rem; border:1px solid #dcebe1; border-radius:999px; background:#fff; color:#52715f; font-size:.82rem; white-space:nowrap; }
    .notifications-summary strong { color:#176c49; font-size:1rem; }
    .notifications-list { display:grid; gap:.8rem; }
    .notification-card { padding:1.1rem 1.25rem; border:1px solid #e4ebe6; border-radius:1rem; background:#fff; box-shadow:0 4px 15px rgba(24,61,46,.035); }
    .notification-card.is-unread { border-color:#b9dcc7; border-right:4px solid #278357; background:linear-gradient(105deg,#fff 50%,#f7fcf8); }
    .notification-card-top, .notification-card-footer, .notification-title-wrap { display:flex; align-items:center; }
    .notification-card-top, .notification-card-footer { justify-content:space-between; gap:.8rem; }
    .notification-title-wrap { gap:.65rem; min-width:0; }
    .notification-title-wrap h3 { margin:0; color:#183d2e; font-size:1rem; font-weight:750; overflow-wrap:anywhere; }
    .notification-dot { width:.55rem; height:.55rem; flex:0 0 .55rem; border-radius:50%; background:transparent; }
    .is-unread .notification-dot { background:#2e9965; box-shadow:0 0 0 4px #e5f4eb; }
    .notification-status { padding:.25rem .65rem; border-radius:999px; font-size:.74rem; font-weight:700; white-space:nowrap; }
    .notification-status.unread { background:#e4f3e9; color:#176c49; }
    .notification-status.read { background:#f0f3f1; color:#718078; }
    .notification-body { margin:.85rem 0 1rem; color:#40564a; line-height:1.9; white-space:pre-line; overflow-wrap:anywhere; }
    .notification-card-footer { padding-top:.75rem; border-top:1px solid #eff2f0; }
    .notification-meta { display:flex; flex-wrap:wrap; gap:.4rem; color:#7b8981; font-size:.78rem; }
    .notification-meta-separator { color:#b0b9b3; }
    .notifications-empty { padding:3rem 1rem; border:1px dashed #d7e3db; border-radius:1rem; background:#fbfdfb; text-align:center; }
    .notifications-empty-icon { display:grid; place-items:center; width:3.2rem; height:3.2rem; margin:0 auto .85rem; border-radius:50%; background:#e8f4ed; color:#277c53; font-size:1.5rem; }
    .notifications-empty h3 { color:#254c39; font-size:1rem; font-weight:750; }
    .notifications-empty p { margin:0; color:#77857c; font-size:.88rem; }
    .notifications-pagination { margin-top:1.25rem; }
    @media(max-width:575.98px) { .notifications-heading { align-items:flex-start; padding:1rem; } .notifications-heading-icon { flex-basis:2.7rem; width:2.7rem; height:2.7rem; } .notifications-heading-copy h2 { font-size:1.15rem; } .notifications-heading-copy p { font-size:.8rem; } .notifications-summary { flex-direction:column; gap:0; padding:.4rem .65rem; } .notification-card { padding:1rem; } .notification-card-footer { align-items:flex-start; flex-direction:column; } }
</style>
@endpush
