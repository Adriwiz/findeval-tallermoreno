<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testEscapaEtiquetasHTML(): void
    {
        $resultado = e('<script>alert("test")</script>');

        self::assertSame(
            '&lt;script&gt;alert(&quot;test&quot;)&lt;/script&gt;',
            $resultado
        );
    }

    public function testEscapaComillasSimples(): void
    {
        self::assertSame(
            'O&#039;Reilly',
            e("O'Reilly")
        );
    }

    public function testAceptaValoresNoString(): void
    {
        self::assertSame('123', e(123));
    }

    public function testSustituyeUTF8Invalido(): void
    {
        self::assertSame("\u{FFFD}", e("\xB1"));
    }

    public function testGeneraTokenCSRFDe64CaracteresHexadecimales(): void
    {
        $token = csrf_token();

        self::assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $token
        );
    }

    public function testMantieneElTokenDuranteLaSesion(): void
    {
        $primero = csrf_token();
        $segundo = csrf_token();

        self::assertSame($primero, $segundo);
    }

    public function testGeneraUnNuevoTokenCuandoSeEliminaElAnterior(): void
    {
        $primero = csrf_token();

        unset($_SESSION['csrf_token']);

        $segundo = csrf_token();

        self::assertNotSame($primero, $segundo);
    }
}
