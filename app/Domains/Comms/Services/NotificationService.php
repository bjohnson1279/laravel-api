<?php

namespace App\Domains\Comms\Services;

use Twilio\Rest\Client;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    protected $twilioClient;

    public function __construct()
    {
        $sid = env('TWILIO_ACCOUNT_SID', 'AC_mock');
        $token = env('TWILIO_AUTH_TOKEN', 'mock_token');
        $this->twilioClient = new Client($sid, $token);
    }

    public function sendSMS($to, $body)
    {
        $message = $this->twilioClient->messages->create($to, [
            'from' => env('TWILIO_PHONE_NUMBER', '+1234567890'),
            'body' => $body,
        ]);
        
        return ['success' => true, 'messageId' => $message->sid];
    }

    public function sendRobocall($to, $message)
    {
        $twiml = "<Response>
                    <Gather numDigits=\"1\" action=\"/api/webhooks/twilio/voice-gather\">
                        <Say>{$message}. Press 1 to connect to customer service.</Say>
                    </Gather>
                    <Say>We didn't receive any input. Goodbye!</Say>
                  </Response>";

        $call = $this->twilioClient->calls->create($to, env('TWILIO_PHONE_NUMBER', '+1234567890'), [
            'twiml' => $twiml
        ]);

        return ['success' => true, 'callId' => $call->sid];
    }

    public function sendEmail($to, $subject, $text, $html = null)
    {
        Mail::raw($text, function ($message) use ($to, $subject) {
            $message->to($to)
                    ->subject($subject);
        });
        
        return ['success' => true];
    }
}
