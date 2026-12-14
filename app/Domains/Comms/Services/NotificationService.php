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

    /**
     * Sends an email. Pass $customerId for any email to a customer: it adds the
     * one-click List-Unsubscribe headers (RFC 8058) and an unsubscribe footer.
     */
    public function sendEmail($to, $subject, $text, $html = null, $customerId = null)
    {
        $headers = $customerId ? OptOut::listUnsubscribeHeaders((string) $customerId) : null;
        $unsubscribeUrl = $customerId ? OptOut::buildUnsubscribeUrl((string) $customerId) : null;
        if ($unsubscribeUrl) {
            $text .= "\n\n--\nUnsubscribe from these emails: {$unsubscribeUrl}";
        }

        Mail::raw($text, function ($message) use ($to, $subject, $headers) {
            $message->to($to)
                    ->subject($subject);
            foreach ($headers ?? [] as $name => $value) {
                $message->getSymfonyMessage()->getHeaders()->addTextHeader($name, $value);
            }
        });
        
        return ['success' => true];
    }
}
