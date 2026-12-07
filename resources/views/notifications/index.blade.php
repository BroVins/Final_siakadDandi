@extends('layouts.app')
@section('title','Notifikasi')
@section('content')
<div class="page-heading"><div><h1>Notifikasi</h1><p>Informasi pengajuan dan keputusan Smart Study Planner serta KRS.</p></div>@if(auth()->user()->unreadNotifications()->exists())<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn secondary" type="submit">Tandai semua dibaca</button></form>@endif</div>
<section class="panel"><div class="list">
@forelse($notifications as $notification)
<article class="announcement" style="padding:1rem;border-bottom:1px solid var(--line)"><div class="split"><strong>{{ $notification->data['title'] ?? 'Notifikasi akademik' }}</strong>@if(!$notification->read_at)<span class="status badge-submitted">Baru</span>@endif</div><p>{{ $notification->data['message'] ?? '' }}</p><small class="muted">{{ $notification->created_at->format('d/m/Y H:i') }}</small><div class="actions" style="margin-top:.75rem"><form method="post" action="{{ route('notifications.read',$notification->id) }}">@csrf<button class="btn secondary" type="submit">{{ $notification->read_at?'Buka':'Baca dan buka' }}</button></form></div></article>
@empty
<p class="empty">Belum ada notifikasi akademik.</p>
@endforelse
</div><div class="panel-body">{{ $notifications->links() }}</div></section>
@endsection
