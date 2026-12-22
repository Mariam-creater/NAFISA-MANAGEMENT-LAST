<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'tenant_name_snapshot',
        'room_id',
        'receipt_serial_no',
        'amount_received',
        'base_rent_charged',
        'tax_amount',
        'total_due',
        'balance_remaining',
        'payment_status',
        'payment_method',
        'payment_date',
        'billing_month',
        'pdf_path',
        'notes',
    ];

    protected $casts = [
        'amount_received' => 'integer',
        'base_rent_charged' => 'integer',
        'tax_amount' => 'integer',
        'total_due' => 'integer',
        'balance_remaining' => 'integer',
        'payment_status' => 'string',
        'payment_date' => 'date',
    ];

    protected $appends = [
        'receipt_url',
        'formatted_amount',
        'formatted_balance',
        'is_partial',
        'billing_month_label',
        'whatsapp_receipt_url',
    ];

    protected static function booted(): void
    {
        static::saving(function (Payment $payment) {
            if (empty($payment->tenant_name_snapshot) && $payment->tenant_id) {
                $payment->tenant_name_snapshot = Tenant::withTrashed()
                    ->where('id', $payment->tenant_id)
                    ->value('full_name');
            }
            if ($payment->total_due !== null && $payment->amount_received !== null) {
                $payment->balance_remaining = max(0, (int) ($payment->total_due - $payment->amount_received));
                if ($payment->amount_received >= $payment->total_due) {
                    $payment->payment_status = $payment->amount_received > $payment->total_due ? 'overpaid' : 'paid';
                } else {
                    $payment->payment_status = 'partial';
                }
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    protected function receiptUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->pdf_path && Storage::disk('public')->exists($this->pdf_path)
                ? Storage::url($this->pdf_path)
                : null
        );
    }

    protected function formattedAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => number_format($this->amount_received) . ' UGX'
        );
    }

    protected function balanceRemaining(): Attribute
    {
        return Attribute::make(
            get: fn () => max(0, $this->total_due - $this->amount_received)
        );
    }

    protected function formattedBalance(): Attribute
    {
        return Attribute::make(
            get: fn () => number_format($this->balance_remaining) . ' UGX'
        );
    }

    protected function isPartial(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->amount_received < $this->total_due
        );
    }

    protected function billingMonthLabel(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->billing_month && preg_match('/^\d{4}-\d{2}$/', $this->billing_month)) {
                    try {
                        return \Illuminate\Support\Carbon::createFromFormat('Y-m', $this->billing_month)->format('F Y');
                    } catch (\Throwable $e) {
                        return $this->billing_month;
                    }
                }
                return $this->payment_date
                    ? \Illuminate\Support\Carbon::parse($this->payment_date)->format('F Y')
                    : date('F Y');
            }
        );
    }

    protected function whatsappReceiptUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => app(\App\Services\NotificationService::class)->buildReceiptWhatsAppUrl($this)
        );
    }
}
