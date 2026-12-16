<?php

namespace App\Domains\Comms\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerPhone;
use App\Models\ContactLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Twilio\TwiML\MessagingResponse;
use Twilio\TwiML\VoiceResponse;

class TwilioWebhookController extends Controller
{
    private const STOP_KEYWORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'];

    public function handleInboundSms(Request $request)
    {
        $from = $request->input('From');
        $body = $request->input('Body');
        $isStop = in_array(strtoupper(trim((string) $body)), self::STOP_KEYWORDS, true);
        $twiml = new MessagingResponse();

        $customerPhone = CustomerPhone::where('phoneNumber', $from)
            ->with('customer.user')
            ->first();

        if ($customerPhone && $customerPhone->customer && $customerPhone->customer->user) {
            $log = ContactLog::create([
                'tenantId' => $customerPhone->customer->user->tenantId,
                'customerId' => $customerPhone->customerId,
                'channel' => 'SMS',
                'direction' => 'INBOUND',
                'summary' => "Received SMS: {$body}"
            ]);

            if ($isStop) {
                $customerId = $customerPhone->customerId ?? $customerPhone->customer_id;
                $now = now();
                DB::table('notification_preferences')->updateOrInsert(
                    ['customer_id' => $customerId],
                    [
                        'sms_enabled' => false,
                        'opt_out_timestamp' => $now,
                        'updated_at' => $now,
                    ]
                );
                $twiml->message('You have been unsubscribed from SMS notifications.');
            }
            
            \App\Domains\Comms\Services\EventBus::broadcastEvent(
                'sms_received',
                $log->toArray(),
                $customerPhone->customer->user->tenantId ?? $customerPhone->customer->user->tenant_id ?? null
            );
        }

        return response($twiml, 200)->header('Content-Type', 'text/xml');
    }

    public function handleVoiceGather(Request $request)
    {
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
