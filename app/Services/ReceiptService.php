<?php

namespace App\Services;

use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class ReceiptService
{
    /**
     * Generate the next atomic receipt serial number.
     * Format: CMH-{YEAR}-{0001}
     */
    public function generateNextSerialNumber(): string
    {
        $year = date('Y');
        $prefix = "CMH-{$year}-";

        // Query highest serial number for current year
        $latestPayment = Payment::where('receipt_serial_no', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        if ($latestPayment) {
            $parts = explode('-', $latestPayment->receipt_serial_no);
            $lastIndex = (int) end($parts);
            $nextIndex = $lastIndex + 1;
        } else {
            $nextIndex = 1;
        }

        return sprintf('%s%04d', $prefix, $nextIndex);
    }

    /**
     * Render PDF binary directly in memory (always works regardless of disk persistence)
     */
    public function renderPdfBinary(Payment $payment): string
    {
        $payment->loadMissing(['tenant', 'room.block']);

        $pdf = Pdf::loadView('receipts.pdf', [
            'payment' => $payment,
        ])
            ->setOption([
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'dpi' => 96,
                'defaultFont' => 'Helvetica',
            ])
            ->setPaper('a4', 'portrait');

        return $pdf->output();
    }

    /**
     * Generate PDF and save to disk
     */
    public function generateAndSavePdf(Payment $payment): string
    {
        $binary = $this->renderPdfBinary($payment);

        $year = date('Y', strtotime($payment->payment_date));
        $dir = "receipts/{$year}";
        $filename = "Cyclemat_Receipt_{$payment->receipt_serial_no}.pdf";
        $relativePath = "{$dir}/{$filename}";

        Storage::disk('public')->makeDirectory($dir);
        Storage::disk('public')->put($relativePath, $binary);

        $payment->update(['pdf_path' => $relativePath]);

        return $relativePath;
    }

    /**
     * Get binary PDF stream for download or browser view (always generates fresh in memory if needed)
     */
    public function getPdfBinary(Payment $payment): string
    {
        return $this->renderPdfBinary($payment);
    }
}
