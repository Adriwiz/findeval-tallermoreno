<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TarifasTest extends TestCase
{
    public static function tarifasProvider(): array
    {
        return [
            'revision' => ['revision', 45.00],
            'frenos' => ['frenos', 90.00],
            'emision' => ['emision', 35.00],
            'diagnostico' => ['diagnostico', 55.00],
            'tipo desconocido' => ['otro', 0.00],
        ];
    }

    #[DataProvider('tarifasProvider')]
    public function testTarifaPorTipo(string $tipo, float $esperado): void
    {
        self::assertSame($esperado, tarifa_por_tipo($tipo));
    }

    public static function preciosProvider(): array
    {
        return [
            'revision una hora' => ['revision', 60, 0, 73.00],
            'frenos sin descuento' => ['frenos', 60, 2, 118.00],
            'frenos con descuento' => ['frenos', 60, 3, 106.20],
            'diagnostico treinta segundos de trabajo no' => ['diagnostico', 1, 0, 55.47],
            'minutos negativos' => ['revision', -15, 0, 45.00],
            'tipo desconocido' => ['otro', 60, 0, 28.00],
        ];
    }

    #[DataProvider('preciosProvider')]
    public function testCalcularPrecio(
        string $tipo,
        int $minutos,
        int $anios,
        float $esperado
    ): void {
        self::assertSame(
            $esperado,
            calcular_precio($tipo, $minutos, $anios)
        );
    }

    public function testElDescuentoEmpiezaEnElTercerAnio(): void
    {
        $precioSegundoAnio = calcular_precio('frenos', 60, 2);
        $precioTercerAnio = calcular_precio('frenos', 60, 3);

        self::assertSame(118.00, $precioSegundoAnio);
        self::assertSame(106.20, $precioTercerAnio);
    }
}
