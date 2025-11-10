<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>New assignment published</title>
</head>
<body style="font-family: system-ui, -apple-system, Roboto, 'Helvetica Neue', Arial; color: #111827;">
<div style="max-width:600px;margin:0 auto;padding:24px;">
    <h2 style="margin:0 0 8px;">New assignment published</h2>

    <p style="margin:0 0 12px;">
        Hello {{ $user->name ?? 'Student' }},<br/>
        A new assignment has been published{{ $class ? (' for ' . ($class->name ?? $class->code ?? 'your class')) : '' }}.
    </p>

    <div style="border:1px solid #e6e7ee;padding:12px;border-radius:8px;margin:12px 0;">
        <strong>{{ $document->title ?? 'Assignment' }}</strong>
        @if(!empty($document->description))
            <div style="margin-top:6px;color:#6b7280;">{{ $document->description }}</div>
        @endif
        <div style="margin-top:8px;font-size:13px;color:#6b7280;">
            Published: {{ optional($document->created_at)->format('F j, Y') ?? '—' }}
        </div>
    </div>

    {{-- Prefer a link because attachments may be large and slow: --}}
    <p>
        <a href="{{ $document->download_url ?? $document->file_url ?? url('/') }}" style="display:inline-block;padding:10px 14px;background:#111827;color:#fff;border-radius:6px;text-decoration:none;">
            Download / View assignment
        </a>
    </p>

    <p style="margin-top:18px;color:#6b7280;font-size:13px;">If you have trouble accessing the file, contact your instructor.</p>

    <hr style="margin-top:20px;border:none;border-top:1px solid #eef2ff;"/>

    <p style="font-size:12px;color:#9ca3af;">This is an automated message.</p>
</div>
</body>
</html>
