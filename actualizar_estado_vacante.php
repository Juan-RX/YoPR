<?php

if ($stmt->execute()) {
    // Crear notificación según el estado
    $tipo = $nuevo_estado === 'activa' ? 'vacante_activada' : 'vacante_pausada';
    $mensaje = $nuevo_estado === 'activa' ? 
        "Has activado la vacante \"$titulo\"." : 
        "Has pausado la vacante \"$titulo\".";
    
    crearNotificacion(
        $usuario_id,
        $tipo,
        $nuevo_estado === 'activa' ? 'Vacante activada' : 'Vacante pausada',
        $mensaje,
        "mis-vacantes.php"
    );
    
    $_SESSION['success_message'] = "Estado de la vacante actualizado correctamente.";
    header("Location: mis-vacantes.php");
    exit;
} else {
    $_SESSION['error_message'] = "Error al actualizar el estado de la vacante.";
    header("Location: mis-vacantes.php");
    exit;
} 