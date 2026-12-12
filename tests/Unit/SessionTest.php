<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SessionTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAplicaConfiguracionSeguraDeSesion(): void
    {
        $_SERVER['HTTPS'] = 'on';

        secure_session_start();

        self::assertSame('TMSECURESESSID', session_name());
        self::assertSame(PHP_SESSION_ACTIVE, session_status());

        $params = session_get_cookie_params();

        self::assertSame('/', $params['path']);
        self::assertTrue($params['secure']);
        self::assertTrue($params['httponly']);
        self::assertSame('Strict', $params['samesite']);

        self::assertSame('1', ini_get('session.use_strict_mode'));
        self::assertSame('1', ini_get('session.use_only_cookies'));
        self::assertSame('0', ini_get('session.use_trans_sid'));
    }
}
