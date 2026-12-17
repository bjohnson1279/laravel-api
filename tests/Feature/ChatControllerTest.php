<?php

namespace Tests\Feature;

use App\Domains\Comms\Controllers\ChatController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\CanonicalTables;
use Tests\TestCase;

class ChatControllerTest extends TestCase
{
    use CanonicalTables;

    private const TENANT = '10000000-0000-4000-8000-000000000001';
    private const OTHER_TENANT = '10000000-0000-4000-8000-000000000099';
    private const CSR = '20000000-0000-4000-8000-000000000002';
    private const CUSTOMER_USER = '20000000-0000-4000-8000-000000000003';
    private const CUSTOMER = '50000000-0000-4000-8000-000000000005';
    private const FOREIGN_CUSTOMER = '50000000-0000-4000-8000-000000000055';

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonicalTables('users', 'customers', 'chat_conversations', 'chat_messages', 'canned_responses', 'contact_logs');
        DB::table('users')->insert([
            ['id' => self::CSR, 'tenant_id' => self::TENANT, 'email' => 'csr@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER_SERVICE_REP'],
            ['id' => self::CUSTOMER_USER, 'tenant_id' => self::TENANT, 'email' => 'pat@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER'],
            ['id' => '20000000-0000-4000-8000-000000000009', 'tenant_id' => self::OTHER_TENANT, 'email' => 'x@example.com', 'password_hash' => 'x', 'role' => 'CUSTOMER'],
        ]);
        DB::table('customers')->insert([
            ['id' => self::CUSTOMER, 'user_id' => self::CUSTOMER_USER, 'name' => 'Pat Customer'],
            ['id' => self::FOREIGN_CUSTOMER, 'user_id' => '20000000-0000-4000-8000-000000000009', 'name' => 'Elsewhere'],
        ]);
    }

    private function request(string $method = 'GET', array $data = [], string $tenant = self::TENANT): Request
    {
        $request = Request::create('/api/v1/chat', $method, $data);
        $request->attributes->set('tenant_id', $tenant);
        $request->attributes->set('user_id', self::CSR);
        return $request;
    }

    private function conversation(string $id, string $status = 'OPEN', string $tenant = self::TENANT, string $at = '2026-12-01 10:00:00'): void
    {
        DB::table('chat_conversations')->insert(['id' => $id, 'tenant_id' => $tenant, 'customer_id' => self::CUSTOMER, 'status' => $status, 'subject' => 'Ants', 'last_message_at' => $at]);
    }

    private function message(string $conversation, string $sender, bool $read, string $at): void
    {
        DB::table('chat_messages')->insert(['id' => uniqid('m', true), 'tenant_id' => self::TENANT, 'conversation_id' => $conversation, 'sender_type' => $sender,
            'sender_name' => $sender, 'message_text' => "$sender at $at", 'is_read' => $read, 'created_at' => $at]);
    }

    public function test_conversations_list_with_filters_unread_counts_and_last_message(): void
    {
        $this->conversation('c-open', 'OPEN', self::TENANT, '2026-12-02 00:00:00');
        $this->conversation('c-done', 'RESOLVED', self::TENANT, '2026-12-01 00:00:00');
        $this->conversation('c-foreign', 'OPEN', self::OTHER_TENANT);
        $this->message('c-open', 'CUSTOMER', false, '2026-12-01 09:00:00');
        $this->message('c-open', 'CUSTOMER', false, '2026-12-01 09:05:00');
        $this->message('c-open', 'CSR', false, '2026-12-01 09:10:00');
        DB::table('chat_conversations')->where('id', 'c-done')->update(['assigned_csr_id' => self::CSR]);

        $all = (new ChatController())->getConversations($this->request('GET', ['status' => 'ALL']))->getData(true);
        $this->assertSame(['c-open', 'c-done'], array_column($all, 'id'));
        $this->assertSame(2, $all[0]['unreadCount']);
        $this->assertSame('CSR at 2026-12-01 09:10:00', $all[0]['lastMessage']['message_text']);
        $this->assertSame('Pat Customer', $all[0]['customer']['name']);

        $filtered = (new ChatController())->getConversations($this->request('GET', ['status' => 'RESOLVED', 'customerId' => self::CUSTOMER, 'assignedCsrId' => self::CSR]))->getData(true);
        $this->assertSame(['c-done'], array_column($filtered, 'id'));
    }

    public function test_opening_a_conversation_marks_customer_messages_read(): void
    {
        $this->conversation('c1');
        $this->message('c1', 'CUSTOMER', false, '2026-12-01 09:00:00');
        $this->message('c1', 'CSR', false, '2026-12-01 09:01:00');

        $conv = (new ChatController())->getConversation($this->request(), 'c1')->getData(true);

        $this->assertCount(2, $conv['messages']);
        $this->assertSame([['CSR', 0], ['CUSTOMER', 1]], DB::table('chat_messages')->orderBy('sender_type')->get()->map(fn ($m) => [$m->sender_type, (int) $m->is_read])->all());
        $this->assertSame(404, (new ChatController())->getConversation($this->request('GET', [], self::OTHER_TENANT), 'c1')->getStatusCode());
    }

    public function test_create_conversation_validates_the_customer_and_logs_the_first_message(): void
    {
        $chat = new ChatController();
        $this->assertSame(400, $chat->createConversation($this->request('POST'))->getStatusCode());
        $this->assertSame(404, $chat->createConversation($this->request('POST', ['customerId' => self::FOREIGN_CUSTOMER]))->getStatusCode());

        $bare = $chat->createConversation($this->request('POST', ['customer_id' => self::CUSTOMER]));
        $this->assertSame(201, $bare->getStatusCode());
        $this->assertSame(['General Customer Inquiry', 'WAITING_ON_AGENT', null], [$bare->getData(true)['subject'], $bare->getData(true)['status'], $bare->getData(true)['initialMessage']]);

        $withMessage = $chat->createConversation($this->request('POST', ['customerId' => self::CUSTOMER, 'subject' => 'Wasps', 'initialMessage' => '  Nest by the door  ', 'senderType' => 'CSR']))->getData(true);
        $this->assertSame(['Nest by the door', 'Pat Customer'], [$withMessage['initialMessage']['message_text'], $withMessage['initialMessage']['sender_name']]);
        $log = DB::table('contact_logs')->sole();
        $this->assertSame(['CHAT', 'OUTBOUND', 'Nest by the door'], [$log->channel, $log->direction, $log->summary]);
    }

    public function test_send_message_updates_status_assignment_and_contact_log(): void
    {
        $this->conversation('c1', 'RESOLVED');
        $this->conversation('c2', 'OPEN');
        $chat = new ChatController();

        $this->assertSame(400, $chat->sendMessage($this->request('POST', ['messageText' => '   ']), 'c1')->getStatusCode());
        $this->assertSame(404, $chat->sendMessage($this->request('POST', ['messageText' => 'hi']), 'missing')->getStatusCode());

        $sent = $chat->sendMessage($this->request('POST', ['messageText' => ' On our way ', 'senderId' => self::CSR]), 'c1');
        $this->assertSame([201, 'Customer Support', 'On our way'], [$sent->getStatusCode(), $sent->getData(true)['sender_name'], $sent->getData(true)['message_text']]);
        $this->assertSame(['OPEN', self::CSR], [DB::table('chat_conversations')->where('id', 'c1')->value('status'), DB::table('chat_conversations')->where('id', 'c1')->value('assigned_csr_id')]);

        $chat->sendMessage($this->request('POST', ['message_text' => 'Thanks', 'sender_type' => 'CUSTOMER']), 'c2');
        $this->assertSame('WAITING_ON_AGENT', DB::table('chat_conversations')->where('id', 'c2')->value('status'));
        $this->assertSame('Pat Customer', DB::table('chat_messages')->where('conversation_id', 'c2')->value('sender_name'));

        $chat->sendMessage($this->request('POST', ['messageText' => 'Any update?']), 'c2');
        $this->assertSame('WAITING_ON_CUSTOMER', DB::table('chat_conversations')->where('id', 'c2')->value('status'));
        $this->assertSame(['INBOUND', 'OUTBOUND', 'OUTBOUND'], DB::table('contact_logs')->orderBy('direction')->pluck('direction')->all());
    }

    public function test_update_conversation_changes_fields_and_checks_the_assignee(): void
    {
        $this->conversation('c1');
        $chat = new ChatController();
        $this->assertSame(404, $chat->updateConversation($this->request('PATCH', ['status' => 'RESOLVED']), 'missing')->getStatusCode());

        $updated = $chat->updateConversation($this->request('PATCH', ['status' => 'RESOLVED', 'assignedCsrId' => self::CSR, 'subject' => 'Ants (resolved)']), 'c1')->getData(true);
        $this->assertSame(['RESOLVED', self::CSR, 'Ants (resolved)'], [$updated['status'], $updated['assigned_csr_id'], $updated['subject']]);

        $this->assertSame(null, $chat->updateConversation($this->request('PATCH', ['assigned_csr_id' => null]), 'c1')->getData(true)['assigned_csr_id']);

        try {
            $chat->updateConversation($this->request('PATCH', ['assignedCsrId' => self::CUSTOMER_USER]), 'c1');
            $this->fail('A customer cannot be assigned');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_canned_responses_are_tenant_scoped_and_prefixed(): void
    {
        $chat = new ChatController();
        $this->assertSame(400, $chat->createCannedResponse($this->request('POST', ['shortcut' => 'eta']))->getStatusCode());

        $created = $chat->createCannedResponse($this->request('POST', ['shortcut' => 'eta', 'title' => 'ETA', 'content' => 'About 20 minutes']))->getData(true);
        $this->assertSame(['/eta', 'GENERAL'], [$created['shortcut'], $created['category']]);
        $chat->createCannedResponse($this->request('POST', ['shortcut' => '/bye', 'title' => 'Bye', 'content' => 'Thanks!', 'category' => 'CLOSING']));
        $chat->createCannedResponse($this->request('POST', ['shortcut' => '/x', 'title' => 'X', 'content' => 'x'], self::OTHER_TENANT));

        $this->assertSame(['/bye', '/eta'], array_column($chat->getCannedResponses($this->request())->getData(true), 'shortcut'));
    }
}
