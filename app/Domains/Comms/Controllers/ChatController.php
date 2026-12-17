<?php

namespace App\Domains\Comms\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\CannedResponse;
use App\Models\ContactLog;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ChatController extends Controller
{

    protected function getTenantId(Request $request): string
    {
        return $request->attributes->get('tenant_id');
    }

    /**
     * List conversations with customer details, unread count, and last message.
     */
    public function getConversations(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $status = $request->query('status');
        $customerId = $request->query('customerId');
        $assignedCsrId = $request->query('assignedCsrId');

        $query = ChatConversation::where('tenant_id', $tenantId)
            ->with(['customer', 'assignedCsr', 'messages' => function ($q) {
                $q->reorder('created_at', 'desc')->limit(1); // the relation itself sorts ascending
            }])
            ->orderBy('last_message_at', 'desc');

        if ($status && $status !== 'ALL') {
            $query->where('status', $status);
        }
        if ($customerId) {
            $query->where('customer_id', $customerId);
        }
        if ($assignedCsrId) {
            $query->where('assigned_csr_id', $assignedCsrId);
        }

        $conversations = $query->get()->map(function ($conv) {
            $unreadCount = ChatMessage::where('conversation_id', $conv->id)
                ->where('is_read', false)
                ->where('sender_type', 'CUSTOMER')
                ->count();

            return array_merge($conv->toArray(), [
                'unread_count' => $unreadCount,
                'unreadCount' => $unreadCount,
                'lastMessage' => $conv->messages->first(),
            ]);
        });

        return response()->json($conversations);
    }

    /**
     * Get single conversation with full message history and mark customer messages read.
     */
    public function getConversation(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $conv = ChatConversation::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with(['customer', 'assignedCsr', 'messages'])
            ->first();

        if (!$conv) {
            return response()->json(['error' => 'Conversation not found'], 404);
        }

        // Mark incoming customer messages as read
        ChatMessage::where('conversation_id', $id)
            ->where('is_read', false)
            ->where('sender_type', 'CUSTOMER')
            ->update(['is_read' => true]);

        return response()->json($conv);
    }

    /**
     * Start a new chat conversation and optionally send initial message.
     */
    public function createConversation(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $customerId = $request->input('customerId') ?? $request->input('customer_id');

        if (!$customerId) {
            return response()->json(['error' => 'customerId is required'], 400);
        }

        $customer = Customer::whereHas('user', fn($q) => $q->where('tenant_id', $tenantId))->find($customerId);
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }

        $conv = ChatConversation::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'customer_id' => $customerId,
            'subject' => $request->input('subject', 'General Customer Inquiry'),
            'status' => 'WAITING_ON_AGENT',
            'last_message_at' => Carbon::now(),
        ]);

        $initialMessage = $request->input('initialMessage') ?? $request->input('initial_message');
        $createdMsg = null;

        if ($initialMessage) {
            $senderType = $request->input('senderType', 'CUSTOMER');
            $senderName = $request->input('senderName', $customer->name);

            $createdMsg = ChatMessage::create([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'conversation_id' => $conv->id,
                'sender_type' => $senderType,
                'sender_name' => $senderName,
                'message_text' => trim($initialMessage),
                'is_read' => false,
                'created_at' => Carbon::now(),
            ]);

            // Persist to contact_logs
            ContactLog::create([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'channel' => 'CHAT',
                'direction' => $senderType === 'CUSTOMER' ? 'INBOUND' : 'OUTBOUND',
                'summary' => trim($initialMessage),
                'chronological_timestamp' => Carbon::now(),
            ]);
        }

        return response()->json(array_merge($conv->toArray(), [
            'initialMessage' => $createdMsg,
        ]), 201);
    }

    /**
     * Send a message in a conversation (Customer or CSR).
     */
    public function sendMessage(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $messageText = $request->input('messageText') ?? $request->input('message_text');

        if (!$messageText || !trim($messageText)) {
            return response()->json(['error' => 'messageText cannot be empty'], 400);
        }

        $conv = ChatConversation::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with('customer')
            ->first();

        if (!$conv) {
            return response()->json(['error' => 'Conversation not found'], 404);
        }

        $senderType = $request->input('senderType', $request->input('sender_type', 'CSR'));
        $senderId = $request->input('senderId', $request->input('sender_id'));
        $senderName = $request->input('senderName', $request->input('sender_name', $senderType === 'CSR' ? 'Customer Support' : $conv->customer->name));

        // 1. Create message
        $message = ChatMessage::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'conversation_id' => $id,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'sender_name' => $senderName,
            'message_text' => trim($messageText),
            'is_read' => false,
            'created_at' => Carbon::now(),
        ]);

        // 2. Update conversation
        $newStatus = $senderType === 'CUSTOMER' ? 'WAITING_ON_AGENT' : 'WAITING_ON_CUSTOMER';
        $conv->last_message_at = Carbon::now();
        $conv->status = $conv->status === 'RESOLVED' ? 'OPEN' : $newStatus;
        if ($senderType === 'CSR' && $senderId && !$conv->assigned_csr_id) {
            $conv->assigned_csr_id = $request->attributes->get('user_id');
        }
        $conv->save();

        // 3. Persist to contact_logs
        ContactLog::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'customer_id' => $conv->customer_id,
            'user_id' => $senderType === 'CSR' ? $senderId : null,
            'channel' => 'CHAT',
            'direction' => $senderType === 'CUSTOMER' ? 'INBOUND' : 'OUTBOUND',
            'summary' => trim($messageText),
            'chronological_timestamp' => Carbon::now(),
        ]);

        return response()->json($message, 201);
    }

    /**
     * Update conversation status or CSR assignment.
     */
    public function updateConversation(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $conv = ChatConversation::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$conv) {
            return response()->json(['error' => 'Conversation not found'], 404);
        }

        if ($request->has('status')) {
            $conv->status = $request->input('status');
        }
        if ($request->has('assignedCsrId') || $request->has('assigned_csr_id')) {
            $conv->assigned_csr_id = $request->input('assignedCsrId', $request->input('assigned_csr_id'));
            abort_if($conv->assigned_csr_id && !\App\Models\User::where('id',$conv->assigned_csr_id)->where('tenant_id',$tenantId)->whereIn('role',['SUPER_ADMIN','MANAGER','CUSTOMER_SERVICE_REP'])->exists(),404,'Assignee not found');
        }
        if ($request->has('subject')) {
            $conv->subject = $request->input('subject');
        }

        $conv->save();

        return response()->json($conv);
    }

    /**
     * List canned responses for CSR quick-reply.
     */
    public function getCannedResponses(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $responses = CannedResponse::where('tenant_id', $tenantId)
            ->orderBy('shortcut', 'asc')
            ->get();

        return response()->json($responses);
    }

    /**
     * Create a new canned response template.
     */
    public function createCannedResponse(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $shortcut = $request->input('shortcut');
        $title = $request->input('title');
        $content = $request->input('content');

        if (!$shortcut || !$title || !$content) {
            return response()->json(['error' => 'shortcut, title, and content are required'], 400);
        }

        $shortcut = str_starts_with($shortcut, '/') ? $shortcut : '/' . $shortcut;

        $canned = CannedResponse::create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'shortcut' => $shortcut,
            'title' => $title,
            'category' => $request->input('category', 'GENERAL'),
            'content' => $content,
            'created_at' => Carbon::now(),
        ]);

        return response()->json($canned, 201);
    }
}
