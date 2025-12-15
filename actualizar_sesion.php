<?php
session_start();

if (isset($_POST['actualizar_foto'])) {
    unset($_SESSION['foto_perfil']);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Solicitud inválida']);
}
?>