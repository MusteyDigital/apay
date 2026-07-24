<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'currency', 'balance_minor', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function virtualAccounts(): HasMany
    {
        return $this->hasMany(VirtualAccount::class);
    }

    /**
     * Recompute balance straight from the ledger. Use this to reconcile —
     * balance_minor on this row is a cache, this is the truth.
     */
    public function reconciledBalance(): int
    {
        $credits = $this->ledgerEntries()->where('direction', 'credit')->sum('amount_minor');
        $debits = $this->ledgerEntries()->where('direction', 'debit')->sum('amount_minor');

        return (int) ($credits - $debits);
    }
}
