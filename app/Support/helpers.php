<?php

use App\Services\FonnteService;

if (!function_exists('kirimWA')) {
    /**
     * Helper global untuk mengirim pesan WhatsApp via Fonnte dari mana saja di aplikasi.
     */
    function kirimWA(string $nomor, string $pesan): array
    {
        return app(FonnteService::class)->sendMessage($nomor, $pesan);
    }
}
