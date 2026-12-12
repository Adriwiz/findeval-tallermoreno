<?php
// Reglas de tarifa de la appointment del taller (usadas por panel.php y por el terminal del taller)

function tarifa_por_tipo($tipo) {
    switch ($tipo) {
        case 'revision':  return 45.00;
        case 'frenos':    return 90.00;
        case 'emision':   return 35.00;
        case 'diagnostico': return 55.00;
        default: return 0.00;
    }
}

// Precio final: tarifa base + minutos de mano de obra x 28 EUR, con 10 % de descuento
// a partir del tercer año de fidelidad
function calcular_precio($tipo, $minutos, $anios_fidelidad = 0) {
    $base = tarifa_por_tipo($tipo);
    $mano_obra = max(0, (int)$minutos) * 28 / 60;
    $total = $base + $mano_obra;
    if ((int)$anios_fidelidad >= 3) {
        $total = $total * 0.9;
    }
    return round($total, 2);
}
