<?php

namespace App\Services;

use App\Models\KasTransaksi;
use Carbon\Carbon;
use DateTimeInterface;

class KasService
{
    /**
     * Cash ledger entry (spec §6.6). Only tunai flows land here; QRIS/transfer
     * are not cash and are reported from payments/pelunasan instead.
     */
    public function catat(
        string $arah,
        float $amount,
        string $sourceType,
        ?int $sourceId = null,
        ?string $note = null,
        ?DateTimeInterface $occurredAt = null,
    ): KasTransaksi {
        if (! in_array($arah, ['masuk', 'keluar'], true)) {
            throw new \InvalidArgumentException("Arah kas tidak dikenal: {$arah}");
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Nominal kas harus lebih dari nol.');
        }

        return KasTransaksi::create([
            'arah' => $arah,
            'amount' => $amount,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'occurred_at' => $occurredAt ? Carbon::instance($occurredAt) : now(),
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }
}
