<?php

namespace App\Domains\Comms\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerPhone;
use App\Models\ContactLog;
use Illuminate\Http\Request;
use Twilio\TwiML\MessagingResponse;
use Twilio\TwiML\VoiceResponse;

class TwilioWebhookController extends Controller
{
    public function handleInboundSms(Request $request)
    {
        $from = $request->input('From');
        $body = $request->input('Body');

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
            
            \App\Domains\Comms\Services\EventBus::broadcastEvent(
                'sms_received',
                $log->toArray(),
                $customerPhone->customer->user->tenantId ?? $customerPhone->customer->user->tenant_id ?? null
            );
        }

        $twiml = new MessagingResponse();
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
