<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReceiptService
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
        private readonly CurrencyAmount $money,
    ) {}

    public function issuePending(): int
    {
        $count = 0;
        DB::table('donations')->where('status', 'confirmed')->where('receipt_status', 'pending')->whereNotNull('receipt_email')
            ->orderBy('confirmed_at')->chunkById(100, function ($donations) use (&$count): void {
                foreach ($donations as $donation) $count += $this->issueForDonation($donation->id) ? 1 : 0;
            }, 'id');
        return $count;
    }

    public function issueForDonation(string $donationId): bool
    {
        $receipt = DB::transaction(function () use ($donationId): ?object {
            $donation = DB::table('donations')->where('id', $donationId)->where('status', 'confirmed')->whereNotNull('receipt_email')->lockForUpdate()->first();
            if (! $donation) return null;
            $existing = DB::table('donation_receipts')->where('donation_id', $donationId)->first();
            if ($existing) return null;
            $receiptId = (string) Str::uuid();
            $number = 'RCT-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
            DB::table('donation_receipts')->insert(['id' => $receiptId, 'donation_id' => $donationId, 'receipt_number' => $number, 'email' => $donation->receipt_email, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('donations')->where('id', $donationId)->update(['receipt_status' => 'issued', 'updated_at' => now()]);
            return (object) ['id' => $receiptId, 'number' => $number, 'donation' => $donation];
        });
        if (! $receipt) return false;

        $donation = $receipt->donation;
        $fundName = DB::table('giving_funds')->where('id', $donation->fund_id)->value('name') ?: 'Ministry giving';
        $donorName = trim((string) ($donation->donor_name ?: 'Friend'));
        $this->notifications->email(
            eventType: 'giving.receipt.issued', idempotencyKey: 'giving-receipt:'.$receipt->id,
            templateKey: 'giving_receipt', recipient: $donation->receipt_email,
            variables: [
                'donor_name' => $donorName,
                'amount' => $this->money->major((int) $donation->amount_minor, $donation->currency).' '.strtoupper($donation->currency),
                'fund_name' => $fundName, 'receipt_reference' => $receipt->number,
            ],
            recipientName: $donorName, subjectType: 'donation', subjectId: $donation->id,
            sourceType: 'donation_receipt', sourceId: $receipt->id, attemptNow: false,
        );
        return true;
    }
}
