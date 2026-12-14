<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class SalesInvoicesExport implements FromCollection, WithHeadings, WithMapping
{
    public function __construct(private readonly Collection $invoices)
    {
    }

    public function collection(): Collection
    {
        return $this->invoices;
    }

    public function headings(): array
    {
        return [
            'Számlaszám',
            'Partner',
            'Fizetési mód',
            'Kelt',
            'Határidő',
            'Bruttó',
            'Kintlévőség',
            'Állapot',
            'Fizetés',
            'Típus',
            'Bizonylat',
            'Megjegyzés',
        ];
    }

    public function map($invoice): array
    {
        $paymentMethods = [
            'bank_transfer' => 'átutalás',
            'cash' => 'készpénz',
            'cod' => 'utánvét',
            'credit_card' => 'bankkártya',
        ];

        $statuses = [
            'draft' => 'Piszkozat',
            'issued' => 'Kiállítva',
            'cancelled' => 'Érvénytelenítve',
        ];

        $paymentStatuses = [
            'unpaid' => 'Nincs kifizetve',
            'paid' => 'Kifizetve',
            'partially_paid' => 'Részben van kifizetve',
            'overdue' => 'Lejárt',
        ];

        $invoiceTypes = [
            'storno' => 'Sztornó',
            'normal' => 'Papír',
            'electronic' => 'E-számla',
            'correction' => 'Helyesbítő',
        ];

        $docType = (string) $invoice->document_type;
        if ($docType === 'final') {
            $documentTypeLabel = !empty($invoice->prepayment_of_sales_invoice_id) ? 'Végszámla' : 'Számla';
        } else {
            $docTypes = [
                'prepayment' => 'Előleg számla',
                'proforma' => 'Díjbekérő',
                'corrective' => 'Helyesbítő',
                'storno' => 'Sztornó',
            ];
            $documentTypeLabel = $docTypes[$docType] ?? ucfirst($docType);
        }

        return [
            (string) $invoice->invoice_number,
            (string) $invoice->partner_name,
            $paymentMethods[$invoice->payment_method] ?? ucfirst((string) $invoice->payment_method),
            $invoice->issued_at ? $invoice->issued_at->format('Y-m-d') : '',
            $invoice->due_at ? $invoice->due_at->format('Y-m-d') : '',
            (float) $invoice->gross_total,
            (float) $invoice->outstanding_amount,
            $statuses[$invoice->status] ?? ucfirst((string) $invoice->status),
            $paymentStatuses[$invoice->payment_status] ?? ucfirst((string) $invoice->payment_status),
            $invoiceTypes[$invoice->invoice_type] ?? ucfirst((string) $invoice->invoice_type),
            $documentTypeLabel,
            (string) ($invoice->note ?? ''),
        ];
    }
}
