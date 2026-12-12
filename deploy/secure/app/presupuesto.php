<?php
// Descarga de presupuestos generados por el taller
include_once __DIR__ . '/config.php';

$archivo = $_GET['f'] ?? 'PRES-2026-001.txt';
readfile(BUDGET_DIR . '/' . $archivo);
