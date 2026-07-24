<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WalletService
{
    /**
     * Credit a wallet (e.g. inbound funding, transfer received).
     * $reference must be unique per real-world event (e.g. provider webhook id)
     * so retried webhooks never double-credit.
     */
    public function credit(string $walletId, int $amountMinor, string $type, string $reference, array $metadata = []): LedgerEntry
    {
        $this->assertPositive($amountMinor);

        return DB::transaction(function () use ($walletId, $amountMinor, $type, $reference, $metadata) {
            $wallet = Wallet::where('id', $walletId)->lockForUpdate()->firstOrFail();

            $newBalance = $wallet->balance_minor + $amountMinor;

            $entry = LedgerEntry::create([
                'transaction_id' => (string) Str::uuid(),
                'wallet_id' => $wallet->id,
                'direction' => 'credit',
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $newBalance,
                'type' => $type,
                'reference' => $reference,
                'metadata' => $metadata,
                'created_at' => now(),
            ]);

            $wallet->update(['balance_minor' => $newBalance]);

            return $entry;
        });
    }

    /**
     * Debit a wallet (e.g. outbound transfer, bill payment).
     * Throws InsufficientFundsException if balance can't cover it.
     * Row lock prevents two concurrent debits from both reading a stale balance.
     */
    public function debit(string $walletId, int $amountMinor, string $type, string $reference, array $metadata = []): LedgerEntry
    {
        $this->assertPositive($amountMinor);

        return DB::transaction(function () use ($walletId, $amountMinor, $type, $reference, $metadata) {
            $wallet = Wallet::where('id', $walletId)->lockForUpdate()->firstOrFail();

            if ($wallet->balance_minor < $amountMinor) {
                throw new InsufficientFundsException($walletId, $amountMinor, $wallet->balance_minor);
            }

            $newBalance = $wallet->balance_minor - $amountMinor;

            $entry = LedgerEntry::create([
                'transaction_id' => (string) Str::uuid(),
                'wallet_id' => $wallet->id,
                'direction' => 'debit',
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $newBalance,
                'type' => $type,
                'reference' => $reference,
                'metadata' => $metadata,
                'created_at' => now(),
            ]);

            $wallet->update(['balance_minor' => $newBalance]);

            return $entry;
        });
    }

    /**
     * Wallet-to-wallet transfer: one debit + one credit, same transaction_id,
     * both wallets locked in a fixed order (by id) to avoid deadlocks between
     * two transfers going opposite directions at the same time.
     */
    public function transfer(string $fromWalletId, string $toWalletId, int $amountMinor, string $reference, array $metadata = []): array
    {
        $this->assertPositive($amountMinor);

        return DB::transaction(function () use ($fromWalletId, $toWalletId, $amountMinor, $reference, $metadata) {
            [$firstId, $secondId] = [$fromWalletId, $toWalletId];
            sort([$firstId, $secondId]); // consistent lock order

            $wallets = Wallet::whereIn('id', [$fromWalletId, $toWalletId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $from = $wallets[$fromWalletId];
            $to = $wallets[$toWalletId];

            if ($from->balance_minor < $amountMinor) {
                throw new InsufficientFundsException($fromWalletId, $amountMinor, $from->balance_minor);
            }

            $transactionId = (string) Str::uuid();
            $now = now();

            $fromBalanceAfter = $from->balance_minor - $amountMinor;
            $toBalanceAfter = $to->balance_minor + $amountMinor;

            $debitEntry = LedgerEntry::create([
                'transaction_id' => $transactionId,
                'wallet_id' => $from->id,
                'direction' => 'debit',
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $fromBalanceAfter,
                'type' => 'transfer_out',
                'reference' => $reference . ':debit',
                'metadata' => array_merge($metadata, ['counterparty_wallet_id' => $to->id]),
                'created_at' => $now,
            ]);

            $creditEntry = LedgerEntry::create([
                'transaction_id' => $transactionId,
                'wallet_id' => $to->id,
                'direction' => 'credit',
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $toBalanceAfter,
                'type' => 'transfer_in',
                'reference' => $reference . ':credit',
                'metadata' => array_merge($metadata, ['counterparty_wallet_id' => $from->id]),
                'created_at' => $now,
            ]);

            $from->update(['balance_minor' => $fromBalanceAfter]);
            $to->update(['balance_minor' => $toBalanceAfter]);

            return ['debit' => $debitEntry, 'credit' => $creditEntry];
        });
    }

    private function assertPositive(int $amountMinor): void
    {
        if ($amountMinor <= 0) {
            throw new \InvalidArgumentException('Amount must be a positive integer in minor units.');
        }
    }
}
