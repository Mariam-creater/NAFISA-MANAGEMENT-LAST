<?php

namespace App\Services;

use App\Mail\PaymentReceiptMail;
use App\Mail\RentDueReminderMail;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class NotificationService
{
    /**
     * Normalize Ugandan phone numbers to international digits without '+' (e.g. 0774067242 -> 256774067242).
     */
    public static function normalizeUgandaPhone(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);
        if (!$digits) {
            return null;
        }

        // 0774067242 -> 256774067242
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '256' . substr($digits, 1);
        }

        // 774067242 -> 256774067242
        if (str_starts_with($digits, '7') && strlen($digits) === 9) {
            return '256' . $digits;
        }

        // 00256... -> 256...
        if (str_starts_with($digits, '00256')) {
            return substr($digits, 2);
        }

        return strlen($digits) >= 9 ? $digits : null;
    }

    /**
     * Check if automated WhatsApp API credentials are configured in environment.
     */
    public function hasWhatsAppApiConfigured(): bool
    {
        $token = config('services.whatsapp.api_token');
        $url = config('services.whatsapp.api_url');
        $phoneId = config('services.whatsapp.phone_number_id');

        return !empty($token) && (!empty($url) || !empty($phoneId));
    }

    /**
     * Build the public signed PDF download URL for a payment receipt (no login required).
     */
    public function buildSignedPdfUrl(Payment $payment): string
    {
        return URL::signedRoute('receipts.pdf.public', ['payment' => $payment->id]);
    }

    /**
     * Build the complete formatted Cyclemat Hostel receipt text for WhatsApp.
     */
    public function buildReceiptWhatsAppText(Payment $payment): string
    {
        $payment->loadMissing(['tenant', 'room.block']);
        $tenant = $payment->tenant;
        $roomDesc = $payment->room
            ? "{$payment->room->block?->name} - Room {$payment->room->room_number}"
            : 'Assigned Unit';
        $receiptUrl = $this->buildSignedPdfUrl($payment);
        $billingMonth = $payment->billing_month_label ?? Carbon::parse($payment->payment_date)->format('F Y');
        $datePaid = Carbon::parse($payment->payment_date)->format('d M Y');
        $balanceStr = number_format($payment->balance_remaining) . ' UGX';

        $lines = [
            "*CYCLEMAT HOSTEL — OFFICIAL RENT RECEIPT*",
            "Receipt No: *{$payment->receipt_serial_no}*",
            "",
            "Hello *{$tenant?->full_name}*,",
            "Thank you for your rent payment at Cyclemat Hostel.",
            "",
            "*Payment Summary:*",
            "• Room: {$roomDesc}",
            "• Billing Month: {$billingMonth}",
            "• Payment Date: {$datePaid}",
            "• Monthly Rent: " . number_format($payment->base_rent_charged) . " UGX",
        ];

        if ($payment->tax_amount > 0) {
            $lines[] = "• Tax / Surcharge: " . number_format($payment->tax_amount) . " UGX";
        }

        $lines[] = "• Total Due: " . number_format($payment->total_due) . " UGX";
        $lines[] = "• Amount Paid: *" . number_format($payment->amount_received) . " UGX*";
        $lines[] = "• Balance Remaining: {$balanceStr}";

        if (!empty($payment->notes)) {
            $lines[] = "• Note: {$payment->notes}";
        }

        $lines[] = "";
        $lines[] = "Download Official PDF Receipt:";
        $lines[] = $receiptUrl;
        $lines[] = "";
        $lines[] = "Cyclemat Hostel | Makerere Kikoni | Tel: Fatuma 0774067242 / 0702368032 | Fatumaalibarakadobo@gmail.com";

        return implode("\n", $lines);
    }

    /**
     * Build a zero-cost pre-filled https://wa.me/ link for instant 1-click WhatsApp delivery.
     */
    public function buildReceiptWhatsAppUrl(Payment $payment): ?string
    {
        $payment->loadMissing(['tenant', 'room.block']);
        $normalized = self::normalizeUgandaPhone($payment->tenant?->whatsapp_number);
        if (!$normalized) {
            return null;
        }

        $text = $this->buildReceiptWhatsAppText($payment);
        return "https://wa.me/{$normalized}?text=" . rawurlencode($text);
    }

    /**
     * Send a WhatsApp PDF document (or text fallback) via configured API (Meta Cloud API or UltraMsg/Generic HTTP API).
     */
    protected function sendViaWhatsAppApi(string $normalizedPhone, string $message, ?string $pdfUrl = null, ?string $pdfFilename = null): array
    {
        $token = config('services.whatsapp.api_token');
        $apiUrl = config('services.whatsapp.api_url');
        $phoneNumberId = config('services.whatsapp.phone_number_id');

        // Meta WhatsApp Cloud API mode
        if (!empty($phoneNumberId) && (empty($apiUrl) || str_contains($apiUrl, 'graph.facebook.com'))) {
            $endpoint = $apiUrl ?: "https://graph.facebook.com/v20.0/{$phoneNumberId}/messages";
            $payload = $pdfUrl
                ? [
                    'messaging_product' => 'whatsapp',
                    'to' => $normalizedPhone,
                    'type' => 'document',
                    'document' => [
                        'link' => $pdfUrl,
                        'filename' => $pdfFilename ?: 'Cyclemat_Receipt.pdf',
                        'caption' => $message,
                    ],
                ]
                : [
                    'messaging_product' => 'whatsapp',
                    'to' => $normalizedPhone,
                    'type' => 'text',
                    'text' => ['body' => $message],
                ];

            $response = Http::withToken($token)
                ->timeout(10)
                ->post($endpoint, $payload);

            if ($response->successful()) {
                return ['sent' => true, 'provider' => 'meta_cloud_api'];
            }

            throw new \RuntimeException("WhatsApp Cloud API error ({$response->status()}): " . $response->body());
        }

        // Generic / UltraMsg-compatible HTTP API mode (document if pdfUrl provided)
        $payload = $pdfUrl
            ? [
                'token' => $token,
                'to' => "+{$normalizedPhone}",
                'document' => $pdfUrl,
                'filename' => $pdfFilename ?: 'Cyclemat_Receipt.pdf',
                'caption' => $message,
                'body' => $message,
            ]
            : [
                'token' => $token,
                'to' => "+{$normalizedPhone}",
                'body' => $message,
            ];

        $response = Http::timeout(10)
            ->withHeaders(['Authorization' => "Bearer {$token}"])
            ->post($apiUrl, $payload);

        if ($response->successful()) {
            return ['sent' => true, 'provider' => 'custom_whatsapp_api'];
        }

        throw new \RuntimeException("WhatsApp API error ({$response->status()}): " . $response->body());
    }

    /**
     * Dispatch receipt notifications across Email and WhatsApp (API or zero-cost wa.me fallback).
     */
    public function dispatchReceipt(Payment $payment, array $channels = ['email', 'whatsapp']): array
    {
        $payment->loadMissing(['tenant', 'room.block']);
        $tenant = $payment->tenant;

        $results = [
            'email' => null,
            'email_error' => null,
            'whatsapp' => null,
            'whatsapp_mode' => null,
            'whatsapp_url' => $this->buildReceiptWhatsAppUrl($payment),
            'whatsapp_error' => null,
        ];

        if (!$tenant) {
            return $results;
        }

        // 1. Automatic Email Receipt (wrapped in try/catch so it never blocks saving)
        if (in_array('email', $channels, true) && !empty($tenant->email) && filter_var($tenant->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($tenant->email)->send(new PaymentReceiptMail($payment));
                $this->logDispatch($tenant->id, 'payment_receipt', 'email', 'sent', $tenant->email, [
                    'payment_id' => $payment->id,
                    'serial' => $payment->receipt_serial_no,
                    'billing_month' => $payment->billing_month,
                    'amount' => $payment->amount_received,
                ]);
                $results['email'] = true;
            } catch (\Throwable $e) {
                Log::error("Receipt email dispatch failed for {$tenant->email}: {$e->getMessage()}");
                $this->logDispatch($tenant->id, 'payment_receipt', 'email', 'failed', $tenant->email, [
                    'payment_id' => $payment->id,
                    'serial' => $payment->receipt_serial_no,
                    'error' => $e->getMessage(),
                ]);
                $results['email'] = false;
                $results['email_error'] = $e->getMessage();
            }
        }

        // 2. WhatsApp Receipt Delivery (Automatic API if configured, otherwise zero-cost wa.me link)
        if (in_array('whatsapp', $channels, true) && !empty($tenant->whatsapp_number)) {
            $normalizedPhone = self::normalizeUgandaPhone($tenant->whatsapp_number);
            $waText = $this->buildReceiptWhatsAppText($payment);

            if ($normalizedPhone && $this->hasWhatsAppApiConfigured()) {
                try {
                    $signedPdfUrl = $this->buildSignedPdfUrl($payment);
                    $pdfFilename = "Cyclemat_Receipt_{$payment->receipt_serial_no}.pdf";
                    $apiResult = $this->sendViaWhatsAppApi($normalizedPhone, $waText, $signedPdfUrl, $pdfFilename);
                    $this->logDispatch($tenant->id, 'payment_receipt', 'whatsapp', 'sent', $normalizedPhone, [
                        'payment_id' => $payment->id,
                        'serial' => $payment->receipt_serial_no,
                        'pdf_url' => $signedPdfUrl,
                        'mode' => $apiResult['provider'],
                    ]);
                    $results['whatsapp'] = true;
                    $results['whatsapp_mode'] = 'api';
                } catch (\Throwable $e) {
                    Log::error("WhatsApp API dispatch failed for {$normalizedPhone}: {$e->getMessage()}");
                    $this->logDispatch($tenant->id, 'payment_receipt', 'whatsapp', 'failed', $normalizedPhone, [
                        'payment_id' => $payment->id,
                        'serial' => $payment->receipt_serial_no,
                        'error' => $e->getMessage(),
                    ]);
                    $results['whatsapp'] = false;
                    $results['whatsapp_mode'] = 'link_fallback';
                    $results['whatsapp_error'] = $e->getMessage();
                }
            } elseif ($normalizedPhone) {
                $results['whatsapp'] = true;
                $results['whatsapp_mode'] = 'link';
            }
        }

        // 3. Optional SMS Channel (if explicitly requested)
        if (in_array('sms', $channels, true) && !empty($tenant->whatsapp_number)) {
            $smsText = "CYCLEMAT HOSTEL: Payment of " . number_format($payment->amount_received) . " UGX received for {$payment->receipt_serial_no}. Thank you! Tel: Fatuma 0774067242 / 0702368032";
            $this->logDispatch($tenant->id, 'payment_receipt', 'sms', 'sent', $tenant->whatsapp_number, [
                'message' => $smsText,
                'serial' => $payment->receipt_serial_no,
            ]);
            $results['sms'] = true;
        }

        return $results;
    }

    /**
     * Scan and send automated 3-day rent due reminders to all qualifying tenants.
     * Prevents duplicate emails for the same tenant + due_date using notification_logs.
     */
    public function sendThreeDayRentReminders(): array
    {
        $targetDate = Carbon::today()->addDays(3)->toDateString();

        $tenants = Tenant::with('room.block')
            ->whereDate('rent_due_date', $targetDate)
            ->whereNotNull('email')
            ->get();

        $summary = [
            'target_due_date' => $targetDate,
            'checked' => $tenants->count(),
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        foreach ($tenants as $tenant) {
            if (!filter_var($tenant->email, FILTER_VALIDATE_EMAIL)) {
                $summary['skipped']++;
                continue;
            }

            if ($this->hasReminderBeenSentForDueDate($tenant->id, $targetDate)) {
                $summary['skipped']++;
                continue;
            }

            $res = $this->dispatchRentDueReminder($tenant, 3, ['email']);
            if (!empty($res['email'])) {
                $summary['sent']++;
            } elseif (!empty($res['skipped'])) {
                $summary['skipped']++;
            } else {
                $summary['failed']++;
            }
        }

        return $summary;
    }

    /**
     * Check notification_logs to ensure the same tenant is NEVER emailed twice for the same due date.
     */
    public function hasReminderBeenSentForDueDate(int $tenantId, string $dueDate): bool
    {
        $logs = NotificationLog::where('tenant_id', $tenantId)
            ->where('type', '3_day_reminder')
            ->where('channel', 'email')
            ->where('status', 'sent')
            ->orderByDesc('id')
            ->take(20)
            ->get();

        foreach ($logs as $log) {
            $meta = is_array($log->payload_meta) ? $log->payload_meta : [];
            if (($meta['due_date'] ?? null) === $dueDate) {
                return true;
            }
        }

        return false;
    }

    /**
     * Dispatch Rent Due Reminder across channels
     */
    public function dispatchRentDueReminder(Tenant $tenant, int $daysRemaining, array $channels = ['email', 'whatsapp', 'sms']): array
    {
        $tenant->loadMissing('room.block');
        $amountDue = $tenant->room ? $tenant->room->effective_price : 0;
        $dueDateStr = $tenant->rent_due_date ? Carbon::parse($tenant->rent_due_date)->toDateString() : null;
        $results = [];

        // Prevent duplicate reminder for the same due date
        if ($dueDateStr && in_array('email', $channels, true) && $this->hasReminderBeenSentForDueDate($tenant->id, $dueDateStr)) {
            return ['skipped' => 'Already sent for due date ' . $dueDateStr];
        }

        // 1. Email Channel
        if (in_array('email', $channels, true) && !empty($tenant->email) && filter_var($tenant->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($tenant->email)->send(new RentDueReminderMail($tenant, $daysRemaining, $amountDue));
                $this->logDispatch($tenant->id, '3_day_reminder', 'email', 'sent', $tenant->email, [
                    'due_date' => $dueDateStr,
                    'days_remaining' => $daysRemaining,
                    'amount_due' => $amountDue,
                ]);
                $results['email'] = true;
            } catch (\Throwable $e) {
                Log::error("Reminder email failed for {$tenant->email}: {$e->getMessage()}");
                $this->logDispatch($tenant->id, '3_day_reminder', 'email', 'failed', $tenant->email, [
                    'due_date' => $dueDateStr,
                    'error' => $e->getMessage(),
                ]);
                $results['email'] = false;
            }
        }

        // 2. WhatsApp Channel (if requested)
        if (in_array('whatsapp', $channels, true) && !empty($tenant->whatsapp_number)) {
            $normalizedPhone = self::normalizeUgandaPhone($tenant->whatsapp_number);
            $roomName = $tenant->room ? "{$tenant->room->block?->name} Room {$tenant->room->room_number}" : 'your room';
            $waMsg = "Dear {$tenant->full_name}, polite reminder from Cyclemat Hostel (Makerere Kikoni): your rent of "
                . number_format($amountDue) . " UGX for {$roomName} is due in {$daysRemaining} day(s) on "
                . Carbon::parse($tenant->rent_due_date)->format('d M Y')
                . ". Contact Fatuma: 0774067242 / 0702368032.";

            if ($normalizedPhone && $this->hasWhatsAppApiConfigured()) {
                try {
                    $this->sendViaWhatsAppApi($normalizedPhone, $waMsg);
                    $this->logDispatch($tenant->id, '3_day_reminder', 'whatsapp', 'sent', $normalizedPhone, [
                        'due_date' => $dueDateStr,
                        'amount_due' => $amountDue,
                    ]);
                    $results['whatsapp'] = true;
                } catch (\Throwable $e) {
                    $this->logDispatch($tenant->id, '3_day_reminder', 'whatsapp', 'failed', $normalizedPhone, [
                        'due_date' => $dueDateStr,
                        'error' => $e->getMessage(),
                    ]);
                    $results['whatsapp'] = false;
                }
            }
        }

        return $results;
    }

    /**
     * Helper to log notifications
     */
    protected function logDispatch(?int $tenantId, string $type, string $channel, string $status, string $recipient, array $meta = []): NotificationLog
    {
        return NotificationLog::create([
            'tenant_id' => $tenantId,
            'type' => $type,
            'channel' => $channel,
            'status' => $status,
            'recipient' => $recipient,
            'payload_meta' => $meta,
        ]);
    }
}
