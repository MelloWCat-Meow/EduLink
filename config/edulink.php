<?php

/*
| An empty entry in .env (e.g. "EDULINK_EMAIL_ADMIN=") counts as not set, so
| the documented default applies instead of an empty string.
*/
$isi = fn (string $kunci): mixed => in_array(env($kunci), [null, ''], true) ? null : env($kunci);

return [

    /*
    | Shown in the landing and dashboard footers, so viewers know this is a
    | preview build.
    */

    'versi' => 'v0.9 Beta',

    /*
    |--------------------------------------------------------------------------
    | Mode QA
    |--------------------------------------------------------------------------
    |
    | Testing aids for the QA branch: the QA ribbon, the /qa panel (quick
    | account switch, data reset, latest emailed links), the time machine on
    | order pages and today as a start date. On only with EDULINK_QA=true,
    | and never with APP_ENV=production, whatever EDULINK_QA says.
    | App\Support\ModeQa::aktif() is the single check.
    |
    */

    'qa' => filter_var($isi('EDULINK_QA'), FILTER_VALIDATE_BOOL) && env('APP_ENV', 'production') !== 'production',

    /*
    | Version of the Terms (/syarat-ketentuan) and Privacy Policy
    | (/kebijakan-privasi) a new account agrees to. Change it whenever either
    | document changes; it is stored in akun_pengguna.versi_kebijakan.
    */

    'versi_kebijakan' => '2026-11',

    /*
    | Where tutors ask the academic team for changes only an admin may make,
    | such as their subjects and levels.
    */

    'email_admin' => $isi('EDULINK_EMAIL_ADMIN') ?? 'akademik@edulink.test',

    /*
    | Where account holders send data protection requests (access, correction,
    | deletion). Shown on the Privacy Policy; set the real address before launch.
    */

    'email_privasi' => $isi('EDULINK_EMAIL_PRIVASI') ?? 'privasi@edulink.test',

];
