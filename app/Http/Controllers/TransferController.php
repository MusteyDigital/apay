<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientFundsException;
use App\Services\IdempotencyGuard;
use App\Services\WalletService;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function __construct(
        private WalletService $wallets,
        private IdempotencyGuard $idempotency,
    ) {}

    /**
     * Wallet-to-wallet transfer. Client MUST send a unique
     * Idempotency-Key header (a UUID generated client-side) so that a
     * retried tap/network timeout never moves money twice.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'to_wallet_id' => 'required|uuid|exists:wallets,id',
            'amount_minor' => 'required|integer|min:1',
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');
        abort_if(!$idempotencyKey, 400, 'Idempotency-Key header is required.');

        $fromWalletId = $request->user()->wallet->id;

        try {
            $result = $this->idempotency->once(
                scope: 'wallet.transfer',
                key: $idempotencyKey,
                operation: fn () => $this->wallets->transfer(
                    fromWalletId: $fromWalletId,
                    toWalletId: $validated['to_wallet_id'],
                    amountMinor: $validated['amount_minor'],
                    reference: $idempotencyKey,
                ),
            );
        } catch (InsufficientFundsException $e) {
            return response()->json(['error' => 'insufficient_funds'], 422);
        }

        return response()->json(['status' => 'success', 'data' => $result]);
    }
}
