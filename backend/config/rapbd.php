<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Verifikasi usulan
    |--------------------------------------------------------------------------
    |
    | Sementara dimatikan: usulan yang dikirim langsung berstatus Disetujui dan
    | masuk rekapitulasi. Isi VERIFICATION_REQUIRED=true untuk mengembalikan
    | alur Diajukan -> diperiksa verifikator (bersama saklar menu di frontend).
    |
    */

    'verification_required' => (bool) env('VERIFICATION_REQUIRED', false),

];
