<?php

namespace App\Domains\Comms\Controllers;

use App\Domains\Comms\Services\ConsentService;
use App\Domains\Comms\Services\OptOut;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Feature #19: public one-click email unsubscribe (RFC 8058).
 * GET only shows a confirmation page, so link scanners that prefetch URLs
 * can't unsubscribe anyone. POST does the unsubscribe; mail clients send it
 * with the body "List-Unsubscribe=One-Click".
 */
class UnsubscribeController extends Controller
{
    private function page(string $title, string $body, int $status = 200)
    {
        $title = e($title);
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            ."<title>{$title}</title><style>body{font-family:system-ui,sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem;color:#1f2937}"
            .'button{font:inherit;padding:.6rem 1.2rem;border:0;border-radius:.4rem;background:#1d4ed8;color:#fff;cursor:pointer}</style>'
            ."</head><body><h1>{$title}</h1>{$body}</body></html>";
        return response($html, $status)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    private function customerId(Request $request): ?string
    {
        $id = OptOut::verifyUnsubscribeToken($request->query('token', $request->input('token')));
        return ($id && Str::isUuid($id)) ? $id : null;
    }

    public function show(Request $request)
    {
        if (!$this->customerId($request)) {
            return $this->page('Link not valid', '<p>This unsubscribe link is invalid or incomplete. Reply to any of our emails and we will remove you.</p>', 400);
        }
        $token = rawurlencode((string) $request->query('token'));
        return $this->page(
            'Unsubscribe from emails',
            '<p>Click below to stop receiving emails from us. Appointment and billing texts are not affected.</p>'
            ."<form method=\"post\" action=\"?token={$token}\"><button type=\"submit\">Unsubscribe</button></form>"
        );
    }

    public function unsubscribe(Request $request)
    {
        $customerId = $this->customerId($request);
        if (!$customerId) {
            return $this->page('Link not valid', '<p>This unsubscribe link is invalid or incomplete.</p>', 400);
        }
        try {
            $found = ConsentService::unsubscribeEmail($customerId);
        } catch (\Throwable $e) {
            report($e);
            return $this->page('Something went wrong', '<p>Please try again in a few minutes.</p>', 500);
        }
        if (!$found) {
            return $this->page('Not found', '<p>We could not find this subscription. It may already have been removed.</p>', 404);
        }
        return $this->page('You are unsubscribed', '<p>You will no longer receive emails from us. You can turn them back on any time from your customer portal.</p>');
    }
}
