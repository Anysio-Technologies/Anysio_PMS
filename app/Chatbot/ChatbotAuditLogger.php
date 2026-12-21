<?php

namespace App\Chatbot;

use Anysio\Chatbot\Events\AnswerRated;
use Anysio\Chatbot\Events\QuestionAnswered;
use Anysio\Chatbot\Events\ToolCalled;
use Anysio\Chatbot\FormTool;
use Anysio\Chatbot\Models\Conversation;
use Anysio\Chatbot\ToolRegistry;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Writes the chatbot's activity into PMS's audit log (/audit-logs).
 *
 * The question and answer text is NOT copied here: owner ruling R-10 keeps it only 90 days
 * (chatbot_conversations, pruned daily), while audit rows are kept for good. The row links to the
 * conversation, so the text can be read there while it exists.
 */
class ChatbotAuditLogger
{
    public function questionAnswered(QuestionAnswered $event): void
    {
        $this->write($event->userId, 'chatbot question',
            $event->conversationId ? Conversation::class : User::class,
            $event->conversationId ?? $this->actorId($event->userId),
            [
                'conversation_id' => $event->conversationId,
                'answered_from' => $event->foundNothing() ? 'no matching handbook chapter' : 'handbook',
                'chapters' => array_values(array_unique(array_column($event->sources, 'title'))),
                'searched' => $event->system,
            ] + ($event->readImage ? ['photo' => true] : []));
    }

    public function answerRated(AnswerRated $event): void
    {
        $this->write($event->userId, $event->rating === 'up' ? 'chatbot answer helpful' : 'chatbot answer not helpful',
            Conversation::class, $event->conversationId, ['conversation_id' => $event->conversationId]);
    }

    public function toolCalled(ToolCalled $event): void
    {
        [$type, $id] = $this->record($event);

        $form = app(ToolRegistry::class)->find($event->tool) instanceof FormTool;
        $done = $form ? 'chatbot form prepared' : 'chatbot lookup';

        $this->write($event->userId, $event->succeeded ? $done : $done.' failed', $type, $id, [
            'tool' => $event->tool,
            // Audit rows are kept for good, so a prepared form logs which fields, not the person's details.
            'input' => $form ? array_keys($event->input) : $event->input,
            'page' => $event->context,
        ]);
    }

    /** The lease or invoice that was looked up; the user themself when none (e.g. a search). */
    private function record(ToolCalled $event): array
    {
        $leaseId = $event->input['lease_id'] ?? $event->context['lease_id'] ?? null;
        $invoiceNo = $event->input['invoice_no'] ?? $event->context['invoice_no'] ?? null;

        if ($event->tool === 'invoice_void_check' && $invoiceNo && ($invoice = Invoice::where('invoice_no', $invoiceNo)->latest('created_at')->first())) {
            return [Invoice::class, (string) $invoice->id];
        }
        if ($leaseId && Lease::whereKey($leaseId)->exists()) {
            return [Lease::class, (string) $leaseId];
        }

        return [User::class, $this->actorId($event->userId)];
    }

    private function actorId(int|string|null $userId): string
    {
        return (string) ($userId ?? Auth::id());
    }

    private function write(int|string|null $userId, string $event, string $type, int|string $id, array $values): void
    {
        // A failed audit write is logged, but never stops the chatbot from answering.
        rescue(fn () => AuditLog::create([
            'user_id' => $userId === null ? Auth::id() : (string) $userId,
            'event' => $event,
            'auditable_type' => $type,
            'auditable_id' => (string) $id,
            'old_values' => null,
            'new_values' => $values,
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
        ]));
    }
}
