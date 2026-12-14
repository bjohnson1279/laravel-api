<?php

namespace App\Domains\Comms\Controllers;

use App\Domains\Comms\Services\ConsentService;
use App\Domains\Comms\Services\EventBus;
use App\Domains\Comms\Services\OptOut;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Twilio\Security\RequestValidator;
use Twilio\TwiML\MessagingResponse;
use Twilio\TwiML\VoiceResponse;

class TwilioWebhookController extends Controller
{
    /**
     * Twilio webhooks are public, so they must prove they came from Twilio.
     * Validation runs whenever TWILIO_AUTH_TOKEN is configured. Set
     * TWILIO_WEBHOOK_BASE_URL to the public origin Twilio calls when the API
     * sits behind a proxy, because the signature covers the exact URL.
     */
    public static function isValidTwilioRequest(Request $request): bool
    {
        $authToken = getenv('TWILIO_AUTH_TOKEN') ?: ($_ENV['TWILIO_AUTH_TOKEN'] ?? null);
        if (!$authToken) return true;
        $signature = $request->header('X-Twilio-Signature');
        if (!$signature) return false;
        $base = getenv('TWILIO_WEBHOOK_BASE_URL') ?: ($_ENV['TWILIO_WEBHOOK_BASE_URL'] ?? $request->getSchemeAndHttpHost());
        $url = rtrim($base, '/').$request->getRequestUri();
        return (new RequestValidator($authToken))->validate($signature, $url, $request->request->all());
    }

    public function handleInboundSms(Request $request)
    {
        if (!self::isValidTwilioRequest($request)) {
            return response('Invalid Twilio signature', 403);
        }

        $from = (string) $request->input('From', '');
        $body = $request->input('Body');

        $action = OptOut::classifySmsKeyword($body);
        if ($action && $from !== '') {
            // STOP / START are consent changes, logged per customer by ConsentService.
            ConsentService::applySmsKeyword($from, $action, trim((string) $body));
        } elseif ($from !== '') {
            // Webhooks carry no session, so the tenant comes from the customer that owns the number.
            $owner = DB::table('customer_phones')
                ->join('customers', 'customers.id', '=', 'customer_phones.customer_id')
                ->join('users', 'users.id', '=', 'customers.user_id')
                ->where('customer_phones.phone_number', $from)
                ->select('customer_phones.customer_id', 'users.tenant_id')
                ->first();

            if ($owner) {
                $log = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $owner->tenant_id,
                    'customer_id' => $owner->customer_id,
                    'channel' => 'SMS',
                    'direction' => 'INBOUND',
                    'summary' => "Received SMS: {$body}",
                ];
                DB::table('contact_logs')->insert($log);
                EventBus::broadcastEvent('sms_received', $log, $owner->tenant_id);
            }
        }

        // Empty TwiML: Twilio sends the carrier-required STOP/START confirmations itself.
        return response((string) new MessagingResponse(), 200)->header('Content-Type', 'text/xml');
    }

    public function handleVoiceGather(Request $request)
    {
        if (!self::isValidTwilioRequest($request)) {
            return response('Invalid Twilio signature', 403);
        }

        $digits = $request->input('Digits');
        $twiml = new VoiceResponse();

        if ($digits === '1') {
            $twiml->say('Connecting you to customer service.');
            $twiml->dial(env('CUSTOMER_SERVICE_NUMBER', '+18005550199'));
        } else {
            $twiml->say('Invalid input. Goodbye.');
        }

        return response($twiml, 200)->header('Content-Type', 'text/xml');
    }
}
