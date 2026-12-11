<?php

namespace App\Console\Commands;

use App\Models\Permintaan;
use App\Models\Permintaan_komplain;
use App\Support\HelpdeskTicketRules;
use Illuminate\Console\Command;

/**
 * Menandai tiket aktif yang sudah melewati batas sesi 24 jam sebagai Hangus.
 * Perhitungan memakai aturan terpusat HelpdeskTicketRules agar:
 * - reopened_at memberi sesi baru, dan
 * - status Pending menjeda timer sementara.
 */
class ExpireOverdueTickets extends Command
{
    protected $signature = 'tickets:expire-overdue';

    protected $description = 'Hanguskan tiket komplain & permintaan yang melewati batas waktu 24 jam aktif';

    public const STATUS_EXPIRED_ID = 6;

    public function handle(): int
    {
        $expiredKomplain = 0;
        $expiredPermintaan = 0;

        $activeStatuses = array_values(array_diff(
            [1, HelpdeskTicketRules::STATUS_DITUGASKAN_ID, 2, 3],
            HelpdeskTicketRules::TERMINAL_STATUS_IDS
        ));

        foreach (Permintaan_komplain::whereIn('status_id', $activeStatuses)->get() as $ticket) {
            $result = HelpdeskTicketRules::evaluateAndEnforceExpiration($ticket, true);
            if ($result['is_expired']) {
                $expiredKomplain++;
            }
        }

        $this->info("Expired {$expiredKomplain} komplain (permintaan IT tidak menggunakan batas hangus 24 jam).");
        return self::SUCCESS;
    }
}
