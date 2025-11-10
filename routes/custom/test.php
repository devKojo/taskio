<?php


use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/test', function (Request $request) {
    // safety: only allow from local or internal IPs in dev — remove in production
    if (!app()->isLocal() && $request->ip() !== '127.0.0.1') {
        abort(403, 'Forbidden');
    }

    $to = '';
    $subject = $request->query('subject', 'Debug: Raw test email');
    $bodyPlain = "Plain text test email sent at " . now()->toDateTimeString();
    $bodyHtml = "<p><strong>HTML test email</strong></p><p>Sent at " . now()->toDateTimeString() . "</p>";

    // Choose which to test: 'plain' or 'html'
    $mode = $request->query('mode', 'plain');

    try {
        if ($mode === 'html') {
            // send raw HTML without a Blade view
            Mail::send([], [], function ($message) use ($to, $subject, $bodyHtml) {
                $message->to($to)
                    ->subject($subject)
                    ->from(config('mail.from.address'), config('app.name'))
                    // setBody accepts content and content-type
                    ->setBody($bodyHtml, 'text/html');
            });
        } else {
            // plain-text raw
            Mail::raw($bodyPlain, function ($message) use ($to, $subject) {
                $message->to($to)
                    ->subject($subject)
                    ->from(config('mail.from.address'), config('app.name'));
            });
        }

        return response()->json([
            'ok' => true,
            'mode' => $mode,
            'to' => $to,
            'message' => 'Mail send attempted (no exception thrown). Check inbox & mail provider logs.',
        ]);
    } catch (\Throwable $e) {
        // Log with details for deeper inspection
        Log::error('Debug raw mail failed', [
            'to' => $to,
            'mode' => $mode,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);

        // Return helpful debugging JSON (dev only)
        return response()->json([
            'ok' => false,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'to' => $to,
            'mode' => $mode,
        ], 500);
    }
});
