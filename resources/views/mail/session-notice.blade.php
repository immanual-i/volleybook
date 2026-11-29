<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $heading }}</title></head>
<body style="margin:0;background:#f4f4f5;font-family:Arial,sans-serif;color:#18181b;line-height:1.6">
    <main style="max-width:580px;margin:32px auto;background:white;padding:32px;border-radius:12px">
        <p style="color:#0f766e;font-weight:bold">VolleyHub</p><h1 style="font-size:24px">{{ $heading }}</h1>
        <h2 style="font-size:18px">{{ $title }}</h2><p>{{ $date }}</p><p><strong>Status:</strong> {{ $status }}</p>
        @if ($reason)<p><strong>Organiser message:</strong> {{ $reason }}</p>@endif
        @if ($kind === 'waitlist_vacancy')<p>An organiser must review the next eligible waitlisted player. Overflow still needs explicit approval. No place is assigned automatically.</p>@endif
        @if ($kind === 'booking_requested')<p>A request reserves no place until an authorised organiser approves it.</p>@endif
        <p><a href="{{ $url }}" style="color:#0f766e">View session</a></p><p style="font-size:12px;color:#71717a">This notice concerns your private volleyball group. Sign in to view current session details.</p>
    </main>
</body></html>
