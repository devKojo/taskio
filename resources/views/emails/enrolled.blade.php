 <!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="x-apple-disable-message-reformatting" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>You were enrolled</title>

    <!-- Preheader (appears in inbox preview) -->
    <style>
        .preheader { display:none !important; visibility:hidden; opacity:0; color:transparent; height:0; width:0; max-height:0; max-width:0; overflow:hidden; }
    </style>

    <!-- Basic responsive styles (most critical styles are inlined below for client compatibility) -->
    <style>
        @media screen and (max-width: 600px) {
            .container { width: 100% !important; padding: 16px !important; }
            .two-column { display:block !important; width:100% !important; }
            .stack { display:block !important; width:100% !important; }
            .hero-title { font-size: 20px !important; }
            .footer-links { display:block !important; text-align:center !important; margin:8px 0; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f6f8fb; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; color:#0f1724;">
{{-- Preheader text for inbox preview --}}
<span class="preheader">
    You’ve been enrolled in "{{ $classGroup->title ?? 'a class' }}" — starts {{ $classGroup->starts_at ? \Carbon\Carbon::parse($classGroup->starts_at)->format('F j, Y') : 'TBD' }}.
  </span>

<!-- Outer wrapper -->
<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="min-width:100%; background-color:#f6f8fb;">
    <tr>
        <td align="center" style="padding:24px;">
            <!-- Container -->
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="680" class="container" style="width:680px; max-width:680px; background-color:#ffffff; border-radius:12px; box-shadow:0 6px 18px rgba(15,23,36,0.08); overflow:hidden;">
                <!-- Header -->
                <tr>
                    <td style="padding:20px 28px; border-bottom:1px solid #eef2f7;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td align="left" style="vertical-align:middle;">
                                    {{-- Logo: replace with your logo or leave text brand --}}
                                    <a href="{{ config('app.url') }}" target="_blank" style="display:inline-block; text-decoration:none;">
                                        @if(config('app.logo'))
                                            <img src="{{ config('app.logo') }}" width="140" alt="{{ config('app.name') }} logo" style="display:block; border:0; max-width:140px; height:auto;">
                                        @else
                                            <span style="font-weight:700; font-size:18px; color:#0f1724;">{{ config('app.name') }}</span>
                                        @endif
                                    </a>
                                </td>
                                <td align="right" style="vertical-align:middle; font-size:13px; color:#6b7280;">
                                    <span>New Enrollment</span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Hero -->
                <tr>
                    <td style="padding:28px;">
                        <h1 class="hero-title" style="margin:0 0 12px 0; font-size:24px; line-height:1.2; color:#0f1724; font-weight:600;">
                            You’ve been enrolled — <span style="color:#2563eb;">{{ $classGroup->name ?? 'Untitled class' }}</span>
                        </h1>

                        <p style="margin:0 0 18px 0; color:#374151; font-size:15px; line-height:1.5;">
                            Hi {{ $user->name ?? 'Student' }},<br>
                            Good news — <strong>{{ $instructor->name ?? 'Your instructor' }}</strong> has enrolled you in this class. Below are the details.
                        </p>

                        <!-- Two-column details -->
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:16px;">
                            <tr>
                                <td style="padding:0; vertical-align:top;">
                                    <table role="presentation" cellpadding="0" cellspacing="0" width="100%">
                                        <tr>
                                            <td style="padding:12px; background:#f8fafc; border-radius:8px; border:1px solid #eef2f7;">
                                                <strong style="display:block; font-size:13px; color:#111827; margin-bottom:6px;">Start</strong>
                                                <div style="font-size:15px; color:#374151;">
                                                    {{ $classGroup->created_at ? \Carbon\Carbon::parse($classGroup->created_at)->toDayDateTimeString() : 'TBD' }}
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>

                                <td style="width:16px;">&nbsp;</td>

                                <td style="padding:0; vertical-align:top;">
                                    <table role="presentation" cellpadding="0" cellspacing="0" width="100%">
                                        <tr>
                                            <td style="padding:12px; background:#f8fafc; border-radius:8px; border:1px solid #eef2f7;">
                                                <strong style="display:block; font-size:13px; color:#111827; margin-bottom:6px;">Instructor</strong>
                                                <div style="font-size:15px; color:#374151;">
                                                    {{ $instructor->name ?? 'TBD' }}
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>

                        <!-- Description -->
                        @if(!empty($classGroup->description))
                            <div style="margin-top:18px; color:#374151; font-size:15px; line-height:1.6;">
                                {{ \Illuminate\Support\Str::limit($classGroup->description, 300) }}
                            </div>
                        @endif

                        <!-- CTA -->
                        <div style="margin-top:22px;">
                            <a
                                href="{{ url(route('classes.show', $classGroup->id)) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                role="button"
                                aria-label="View class details for {{ $classGroup->title ?? 'class' }}"
                                style="display:inline-block; text-decoration:none; padding:12px 20px; border-radius:8px; background:#2563eb; color:#ffffff; font-weight:600; font-size:15px; box-shadow:0 6px 18px rgba(37,99,235,0.12);"
                            >
                                View class details
                            </a>

                            <a
                                href="{{ url(route('dashboard')) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                style="display:inline-block; margin-left:12px; text-decoration:none; padding:10px 16px; border-radius:8px; border:1px solid #e6eefc; color:#2563eb; font-weight:600; font-size:14px;"
                            >
                                Go to dashboard
                            </a>
                        </div>
                    </td>
                </tr>

                <!-- Support / quick links -->
                <tr>
                    <td style="padding:0 28px 20px 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px dashed #eef2f7; padding-top:16px;">
                            <tr>
                                <td style="font-size:13px; color:#6b7280;">
                                    Need help? Reply to this email or contact <a href="mailto:{{ config('mail.from.address') }}" style="color:#2563eb; text-decoration:none;">{{ config('mail.from.address') }}</a>.
                                </td>
                                <td align="right" style="font-size:13px; color:#6b7280;">
                                    <span style="display:inline-block; margin-left:12px;">ID: <code style="background:#f3f4f6; padding:2px 6px; border-radius:4px; font-size:12px;">{{ $classGroup->id ?? '—' }}</code></span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background:#f8fafc; padding:18px 28px; border-top:1px solid #eef2f7;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="font-size:13px; color:#6b7280;">
                                    <strong style="color:#0f1724;">{{ config('app.name') }}</strong><br>
                                    {{ config('app.description') ?? 'Learn with the best — anywhere.' }}
                                </td>
                                <td align="right" style="font-size:13px; color:#6b7280;">
                                    <div class="footer-links" style="white-space:nowrap;">
                                        <a href="{{ url('/help') }}" style="color:#6b7280; text-decoration:none; margin-right:12px;">Help</a>
                                        <a href="{{ url('/terms') }}" style="color:#6b7280; text-decoration:none; margin-right:12px;">Terms</a>
                                        <a href="{{ url('/privacy') }}" style="color:#6b7280; text-decoration:none;">Privacy</a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td colspan="2" style="padding-top:12px; font-size:12px; color:#9ca3af;">
                                    If you didn't expect this email, you can <a href="#" style="color:#2563eb; text-decoration:none;">contact support</a> or <a href="#" style="color:#2563eb; text-decoration:none;">unsubscribe</a>.
                                </td>
                            </tr>

                            <tr>
                                <td colspan="2" style="padding-top:10px; font-size:12px; color:#9ca3af;">
                                    © {{ date('Y') }} {{ config('app.name') }} — {{ config('app.url') }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

            </table> <!-- /container -->
        </td>
    </tr>
</table>
</body>
</html>
