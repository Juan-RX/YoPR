<?php
// cancel.php

session_start();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pago Cancelado</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .cancel-container {
            text-align: center;
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        h1 {
            color: #1f2937;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }
        p {
            color: #6b7280;
            font-size: 1rem;
        }
    </style>
</head>
<body>
    <div class="cancel-container">
        <h1>Pago Cancelado</h1>
        <p>El proceso de pago fue cancelado. Puedes intentarlo de nuevo.</p>
        <a href="checkout.php">Volver a los planes</a>
    </div>
</body>
</html>