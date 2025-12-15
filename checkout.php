<?php
// checkout.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suscripciones Premium - YoPracticando</title>
    <script src="https://js.stripe.com/v3/"></script>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; margin: 0; padding: 20px; }
        .container { max-width: 800px; margin: 0 auto; }
        h1 { text-align: center; color: #333; }
        .plans-container { display: flex; justify-content: center; gap: 20px; flex-wrap: wrap; }
        .plan-card { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1); width: 200px; text-align: center; }
        .plan-card h2 { color: #007bff; margin: 0 0 10px; }
        .price { margin: 10px 0; }
        .amount { font-size: 1.5em; font-weight: bold; color: #333; }
        .period { font-size: 0.9em; color: #666; }
        .features { list-style: none; padding: 0; margin: 10px 0; }
        .features li { color: #666; font-size: 0.9em; }
        .subscribe-btn { background-color: #007bff; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-size: 1em; }
        .subscribe-btn:hover { background-color: #0056b3; }
        .subscribe-btn:disabled { background-color: #cccccc; cursor: not-allowed; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Elige tu plan</h1>
        <div class="plans-container">
            <div class="plan-card">
                <h2>Básico</h2>
                <div class="price">
                    <span class="amount">1 MXN</span>
                    <span class="period">/mes</span>
                </div>
                <ul class="features">
                    <li>Acceso básico</li>
                    <li>Soporte por correo</li>
                </ul>
                <button class="subscribe-btn" data-price-id="price_1RB0dzH0kpgdEo6UkpaoNKYk" data-plan="Básico">Suscribirse</button>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('.subscribe-btn').forEach(button => {
            button.addEventListener('click', async (e) => {
                const priceId = e.target.dataset.priceId;
                const planName = e.target.dataset.plan;
                button.disabled = true;
                button.innerHTML = 'Procesando...';
                try {
                    const response = await fetch('/procesar_checkout.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ priceId, planName })
                    });
                    const data = await response.json();
                    if (data.url) {
                        window.location.href = data.url;
                    } else {
                        throw new Error(data.error || 'Error desconocido');
                    }
                } catch (error) {
                    alert(`Error: ${error.message}`);
                    button.disabled = false;
                    button.innerHTML = 'Suscribirse';
                }
            });
        });
    </script>
</body>
</html>