<?php
// Descarga de presupuestos (PDF/texto) generados por el taller
include_once __DIR__ . '/config.php';

$archivo = $_GET['f'] ?? 'PRES-2026-001.txt';
readfile(RUTA_PRESUPUESTOS . '/' . $archivo);
