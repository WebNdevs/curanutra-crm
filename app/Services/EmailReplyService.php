<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class EmailReplyService
{
    /**
     * Send an outbound email reply immediately via the configured mailer and record it on the thread.
     *
     * @return array{ok: bool, message?: Message, to?: string, error?: string}
     */
    public function sendConversationReply(
        Conversation $conversation,
        string $replyText,
        ?string $subject,
        int $actorUserId
    ): array {
        $conversation->loadMissing('contact');
        $to = trim((string) ($conversation->contact?->normalized_email ?? ''));

        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Customer email address is missing on this contact.'];
        }

        if (!$this->isLiveMailerConfigured()) {
            return [
                'ok' => false,
                'error' => 'Email SMTP is not configured yet (MAIL_MAILER=' . config('mail.default') . '). Add SMTP settings in Coolify first.',
            ];
        }

        $cleanSubject = trim((string) $subject);
        if ($cleanSubject === '') {
            $cleanSubject = 'Re: Your CuraNutra Inquiry';
        }
        $cleanSubject = Str::limit(str_replace(["\r", "\n"], ' ', $cleanSubject), 190, '');

        $contactName = trim((string) ($conversation->contact?->display_name ?? ''));
        $metaJson = json_encode([
            'delivery_channel' => 'email',
            'to' => $to,
            'subject' => $cleanSubject,
        ]);
        $key = 'cn-email-' . Str::uuid()->toString();

        try {
            Mail::raw($replyText, function ($mail) use ($to, $contactName, $cleanSubject): void {
                if ($contactName !== '') {
                    $mail->to($to, $contactName);
                } else {
                    $mail->to($to);
                }
                $mail->subject($cleanSubject);
            });
        } catch (\Throwable $e) {
            $failureCode = Str::limit($e->getMessage(), 95, '');
            Message::query()->create([
                'conversation_id' => $conversation->id,
                'idempotency_key' => $key,
                'direction' => 'outbound',
                'sender_type' => 'agent',
                'sender_user_id' => $actorUserId,
                'message_type' => 'email',
                'policy_decision' => 'agent_email_failed',
                'body' => $replyText,
                'media_metadata_json' => $metaJson,
                'provider_status' => 'failed',
                'failure_code' => $failureCode,
            ]);

            AuditService::log('user', $actorUserId, 'conversation.email_failed', 'conversation', $conversation->id, [
                'to' => LeadService::maskEmail($to),
                'error' => Str::limit($e->getMessage(), 180, ''),
            ]);

            Log::warning('SMTP email reply failed', [
                'conversation_id' => $conversation->id,
                'actor_user_id' => $actorUserId,
                'error' => Str::limit($e->getMessage(), 180, ''),
            ]);

            return ['ok' => false, 'error' => 'Email delivery failed. Please check SMTP configuration in deployment settings.'];
        }

        $now = now();
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'idempotency_key' => $key,
            'direction' => 'outbound',
            'sender_type' => 'agent',
            'sender_user_id' => $actorUserId,
            'message_type' => 'email',
            'policy_decision' => 'agent_email_sent',
            'body' => $replyText,
            'media_metadata_json' => $metaJson,
            'provider_status' => 'sent',
            'sent_at' => $now,
        ]);

        $conversation->update([
            'status' => 'waiting_customer',
            'last_outbound_at' => $now,
            'last_message_at' => $now,
        ]);

        AuditService::log('user', $actorUserId, 'conversation.email_sent', 'conversation', $conversation->id, [
            'message_id' => $message->id,
            'to' => LeadService::maskEmail($to),
        ]);

        return ['ok' => true, 'message' => $message, 'to' => $to];
    }

    public static function isLiveMailerConfigured(): bool
    {
        if (app()->runningUnitTests()) {
            return true;
        }

        $mailer = (string) config('mail.default', 'log');
        if ($mailer === 'log' || $mailer === 'array') {
            return false;
        }
        if ($mailer === 'smtp') {
            $host = trim((string) config('mail.mailers.smtp.host', ''));
            $port = (int) config('mail.mailers.smtp.port', 2525);
            $hasAuth = !empty(config('mail.mailers.smtp.username'));

            return $host !== '' && ($host !== '127.0.0.1' || $hasAuth || $port !== 2525);
        }

        return true;
    }
}
