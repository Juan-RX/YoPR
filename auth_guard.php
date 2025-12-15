<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Opcional: si quieres además forzar recarga cuando se use el botón atrás,
// puedes incluir este header:
header('Cache-Control: post-check=0, pre-check=0', false);
