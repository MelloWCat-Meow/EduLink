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
