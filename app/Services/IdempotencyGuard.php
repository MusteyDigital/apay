<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class IdempotencyGuard
{
    /**
     * Run $operation exactly once for a given ($scope, $key). If this
     * (scope, key) was already processed, returns the cached response
     * instead of re-running $operation.
     *
     * Use this to wrap: transfer requests (key = client-supplied request id),
     * webhook handlers (key = provider's event id), bill payment requests, etc.
     */
    public function once(string $scope, string $key, callable $operation): mixed
    {
        return DB::transaction(function () use ($scope, $key, $operation) {
            $existing = DB::table('idempotency_keys')
                ->where('key', $key)
                ->where('scope', $scope)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return json_decode($existing->response_snapshot, true);
            }

            // Claim the key BEFORE running the operation so a concurrent
            // duplicate request blocks on the row lock above, not on a race.
            DB::table('idempotency_keys')->insert([
                'key' => $key,
                'scope' => $scope,
                'response_snapshot' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $result = $operation();

            DB::table('idempotency_keys')
                ->where('key', $key)
                ->where('scope', $scope)
                ->update([
                    'response_snapshot' => json_encode($result),
                    'updated_at' => now(),
                ]);

            return $result;
        });
    }
}
