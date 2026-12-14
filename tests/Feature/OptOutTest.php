<?php

namespace Tests\Feature;

use App\Domains\Comms\Commands\ProcessNotificationQueue;
use App\Domains\Comms\Controllers\TwilioWebhookController;
use App\Domains\Comms\Services\ConsentService;
use App\Domains\Comms\Services\NotificationService;
use App\Domains\Comms\Services\OptOut;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

/** Feature #19: SMS STOP/START keywords and one-click email unsubscribe. */
class OptOutTest extends TestCase
{
    private const CUSTOMER = '8f14e45f-ceea-467f-a0e6-3a2f1b2c9d01';
    // Produced by the Express API with the same secret: tokens must match across backends.
    private const EXPRESS_TOKEN = 'OGYxNGU0NWYtY2VlYS00NjdmLWEwZTYtM2EyZjFiMmM5ZDAx.CReiOXPi9MLDskQ0PbCjyC9sjqgXsuqEHQftdEcCfQg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setEnv('UNSUBSCRIBE_SECRET', 'test-secret');
        $this->setEnv('PUBLIC_API_URL', 'https://api.example.com/');
        $this->setEnv('TWILIO_AUTH_TOKEN', null);
        $this->setEnv('TWILIO_WEBHOOK_BASE_URL', null);

        // Minimal copies of the canonical tables this feature touches.
        Schema::create('users', function (Blueprint $t) { $t->string('id')->primary(); $t->string('tenant_id'); });
        Schema::create('customers', function (Blueprint $t) { $t->string('id')->primary(); $t->string('user_id'); });
        Schema::create('customer_phones', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('customer_id'); $t->string('phone_number'); $t->boolean('receives_sms')->nullable();
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('customer_id')->unique();
            $t->boolean('sms_enabled')->nullable(); $t->boolean('email_enabled')->nullable(); $t->boolean('voice_enabled')->nullable();
            $t->timestamp('opt_out_timestamp')->nullable(); $t->timestamp('tcpa_consent_date')->nullable(); $t->timestamps();
        });
        Schema::create('contact_logs', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('tenant_id'); $t->string('customer_id'); $t->string('channel');
            $t->string('direction'); $t->text('summary')->nullable(); $t->timestamp('chronological_timestamp')->nullable();
        });
        Schema::create('notification_queue', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('customer_id'); $t->string('channel'); $t->string('contact_target');
            $t->text('message_content'); $t->string('status')->default('pending'); $t->text('error_log')->nullable();
            $t->timestamp('scheduled_for')->nullable(); $t->timestamp('processed_at')->nullable();
        });

        DB::table('users')->insert([['id' => 'u1', 'tenant_id' => 't1'], ['id' => 'u2', 'tenant_id' => 't2']]);
        DB::table('customers')->insert([['id' => self::CUSTOMER, 'user_id' => 'u1'], ['id' => 'c2', 'user_id' => 'u2']]);
        DB::table('customer_phones')->insert([
            ['id' => 'p1', 'customer_id' => self::CUSTOMER, 'phone_number' => '+15551234567', 'receives_sms' => true],
            ['id' => 'p2', 'customer_id' => 'c2', 'phone_number' => '+15551234567', 'receives_sms' => true],
        ]);
    }

    private function setEnv(string $name, ?string $value): void
    {
        if ($value === null) { putenv($name); unset($_ENV[$name]); return; }
        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
    }

    protected function tearDown(): void
    {
        foreach (['UNSUBSCRIBE_SECRET', 'PUBLIC_API_URL', 'TWILIO_AUTH_TOKEN', 'TWILIO_WEBHOOK_BASE_URL'] as $name) $this->setEnv($name, null);
        parent::tearDown();
    }

    public function test_keyword_classification(): void
    {
        foreach (['STOP', 'stop', ' Stop. ', 'STOPALL', 'unsubscribe', 'Cancel', 'END', 'quit', 'revoke', 'opt out', 'Opt-Out', 'OPTOUT'] as $body) {
            $this->assertSame(OptOut::OPT_OUT, OptOut::classifySmsKeyword($body), $body);
        }
        foreach (['START', 'start', 'Unstop', 'yes'] as $body) {
            $this->assertSame(OptOut::OPT_IN, OptOut::classifySmsKeyword($body), $body);
        }
        foreach (['please stop by tomorrow', 'Can you cancel my Tuesday visit?', 'HELP', '', null, 42] as $body) {
            $this->assertNull(OptOut::classifySmsKeyword($body));
        }
    }

    public function test_tokens_match_express_and_reject_tampering(): void
    {
        $this->assertSame(self::EXPRESS_TOKEN, OptOut::signUnsubscribeToken(self::CUSTOMER));
        $this->assertSame(self::CUSTOMER, OptOut::verifyUnsubscribeToken(self::EXPRESS_TOKEN));
        [, $sig] = explode('.', self::EXPRESS_TOKEN);
        $other = explode('.', OptOut::signUnsubscribeToken('someone-else'))[0];
        $this->assertNull(OptOut::verifyUnsubscribeToken("{$other}.{$sig}"));
        $this->assertNull(OptOut::verifyUnsubscribeToken('garbage'));
        $this->assertNull(OptOut::verifyUnsubscribeToken(self::EXPRESS_TOKEN.'.extra'));
        $this->setEnv('UNSUBSCRIBE_SECRET', 'other-secret');
        $this->assertNull(OptOut::verifyUnsubscribeToken(self::EXPRESS_TOKEN));
    }

    public function test_headers(): void
    {
        $url = OptOut::buildUnsubscribeUrl(self::CUSTOMER);
        $this->assertStringStartsWith('https://api.example.com/api/v1/public/unsubscribe?token=', $url);
        $this->assertSame(['List-Unsubscribe' => "<{$url}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'], OptOut::listUnsubscribeHeaders(self::CUSTOMER));
        $this->setEnv('UNSUBSCRIBE_SECRET', null);
        $this->assertNull(OptOut::listUnsubscribeHeaders(self::CUSTOMER));
    }

    public function test_stop_then_start_through_the_webhook(): void
    {
        $res = $this->withoutMiddleware()->post('/api/v1/webhooks/twilio/sms', ['From' => '+15551234567', 'Body' => 'STOP']);
        $res->assertStatus(200);
        $this->assertStringContainsString('<Response', $res->getContent());
        $this->assertSame(2, DB::table('notification_preferences')->where('sms_enabled', false)->whereNotNull('opt_out_timestamp')->count());
        $this->assertSame(0, DB::table('customer_phones')->where('receives_sms', true)->count());
        $this->assertEqualsCanonicalizing(['t1', 't2'], DB::table('contact_logs')->where('summary', 'like', '%opt-out%')->pluck('tenant_id')->all());

        $this->withoutMiddleware()->post('/api/v1/webhooks/twilio/sms', ['From' => '+15551234567', 'Body' => 'start'])->assertStatus(200);
        $this->assertSame(2, DB::table('notification_preferences')->where('sms_enabled', true)->whereNotNull('tcpa_consent_date')->count());
        $this->assertSame(2, DB::table('customer_phones')->where('receives_sms', true)->count());
    }

    public function test_normal_message_is_logged_for_the_owning_tenant(): void
    {
        DB::table('customer_phones')->where('id', 'p2')->delete();
        $this->withoutMiddleware()->post('/api/v1/webhooks/twilio/sms', ['From' => '+15551234567', 'Body' => 'Running late?'])->assertStatus(200);
        $log = DB::table('contact_logs')->first();
        $this->assertSame('t1', $log->tenant_id);
        $this->assertSame('Received SMS: Running late?', $log->summary);
        $this->assertSame(0, DB::table('notification_preferences')->count());
    }

    public function test_signature_is_required_when_auth_token_is_set(): void
    {
        $this->setEnv('TWILIO_AUTH_TOKEN', 'real-token');
        $this->setEnv('TWILIO_WEBHOOK_BASE_URL', 'https://api.example.com');
        $params = ['From' => '+15551234567', 'Body' => 'STOP'];
        $this->withoutMiddleware()->post('/api/v1/webhooks/twilio/sms', $params)->assertStatus(403);
        $this->assertSame(0, DB::table('notification_preferences')->count());

        $signature = (new RequestValidator('real-token'))->computeSignature('https://api.example.com/api/v1/webhooks/twilio/sms', $params);
        $this->withoutMiddleware()->post('/api/v1/webhooks/twilio/sms', $params, ['X-Twilio-Signature' => $signature])->assertStatus(200);
        $this->assertSame(2, DB::table('notification_preferences')->count());
    }

    public function test_unsubscribe_get_shows_form_and_post_unsubscribes_once(): void
    {
        $get = $this->withoutMiddleware()->get('/api/v1/public/unsubscribe?token='.self::EXPRESS_TOKEN);
        $get->assertStatus(200);
        $this->assertStringContainsString('<form method="post"', $get->getContent());
        $this->assertSame(0, DB::table('notification_preferences')->count());

        $post = $this->withoutMiddleware()->post('/api/v1/public/unsubscribe?token='.self::EXPRESS_TOKEN, ['List-Unsubscribe' => 'One-Click']);
        $post->assertStatus(200);
        $this->assertStringContainsString('You are unsubscribed', $post->getContent());
        $this->assertFalse((bool) DB::table('notification_preferences')->where('customer_id', self::CUSTOMER)->value('email_enabled'));

        $this->withoutMiddleware()->post('/api/v1/public/unsubscribe?token='.self::EXPRESS_TOKEN)->assertStatus(200);
        $this->assertSame(1, DB::table('contact_logs')->where('channel', 'EMAIL')->count());
    }

    public function test_unsubscribe_rejects_bad_token_and_unknown_customer(): void
    {
        $this->withoutMiddleware()->post('/api/v1/public/unsubscribe?token=nope')->assertStatus(400);
        $this->withoutMiddleware()->get('/api/v1/public/unsubscribe?token=nope')->assertStatus(400);
        $unknown = OptOut::signUnsubscribeToken('11111111-2222-3333-4444-555555555555');
        $this->withoutMiddleware()->post('/api/v1/public/unsubscribe?token='.$unknown)->assertStatus(404);
    }

    public function test_channel_defaults_and_queue_skips_opted_out(): void
    {
        $this->assertTrue(ConsentService::channelAllowed(self::CUSTOMER, 'SMS'));
        $this->assertTrue(ConsentService::channelAllowed(self::CUSTOMER, 'EMAIL'));
        $this->assertFalse(ConsentService::channelAllowed(self::CUSTOMER, 'VOICE'));

        ConsentService::applySmsKeyword('+15551234567', OptOut::OPT_OUT, 'STOP');
        DB::table('notification_queue')->insert([
            ['id' => 'n1', 'customer_id' => self::CUSTOMER, 'channel' => 'SMS', 'contact_target' => '+15551234567', 'message_content' => 'Hi', 'scheduled_for' => now()->subMinute()],
            ['id' => 'n2', 'customer_id' => self::CUSTOMER, 'channel' => 'EMAIL', 'contact_target' => 'a@example.com', 'message_content' => 'Body', 'scheduled_for' => now()->subMinute()],
        ]);
        $svc = new class extends NotificationService {
            public array $sent = [];
            public function __construct() {}
            public function sendSMS($to, $body) { $this->sent[] = ['sms', $to]; return ['success' => true]; }
            public function sendEmail($to, $subject, $text, $html = null, $customerId = null) { $this->sent[] = ['email', $to, $customerId]; return ['success' => true]; }
        };
        $this->assertSame(0, (new ProcessNotificationQueue())->handle($svc));
        $this->assertSame([['email', 'a@example.com', self::CUSTOMER]], $svc->sent);
        $this->assertSame('skipped', DB::table('notification_queue')->where('id', 'n1')->value('status'));
        $this->assertSame('Opted out', DB::table('notification_queue')->where('id', 'n1')->value('error_log'));
        $this->assertSame('completed', DB::table('notification_queue')->where('id', 'n2')->value('status'));
    }

    public function test_send_email_adds_unsubscribe_headers(): void
    {
        config(['mail.default' => 'array']);
        $svc = new class extends NotificationService { public function __construct() {} };
        $svc->sendEmail('a@example.com', 'Hi', 'Body', null, self::CUSTOMER);
        $message = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertStringStartsWith('<https://api.example.com/api/v1/public/unsubscribe?token=', $message->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
    }
}
