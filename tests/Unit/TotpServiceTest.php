<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Auth\TotpService;
use InvalidArgumentException;
use Tests\TestCase;

class TotpServiceTest extends TestCase
{
    public function test_cumple_vector_oficial_rfc_6238_sha1(): void
    {
        $service = app(TotpService::class);
        // Secreto RFC 6238 ASCII "12345678901234567890" en Base32.
        $rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        // Vector RFC 6238 t = 59 => 94287082 (últimos 6 dígitos = 287082).
        $this->assertSame('287082', $service->getCurrentCode($rfcSecret, 59));
        // Vector RFC 6238 t = 1111111109 => 07081804 (últimos 6 dígitos = 081804).
        $this->assertSame('081804', $service->getCurrentCode($rfcSecret, 1111111109));
    }

    public function test_genera_secreto_base32_valido_y_qr_svg_local(): void
    {
        $service = app(TotpService::class);
        $secret = $service->generateSecret();

        $this->assertSame(TotpService::SECRET_LENGTH, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);

        $uri = $service->provisioningUri('admin@centinela.local', $secret, 'Centinela');
        $this->assertStringStartsWith('otpauth://totp/Centinela:admin%40centinela.local?', $uri);
        $this->assertStringContainsString("secret={$secret}", $uri);
        $this->assertStringContainsString('issuer=Centinela', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);

        $svg = $service->qrCodeSvg($uri, 180);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringNotContainsString('<image', $svg);
        $this->assertStringNotContainsString('href="http', $svg);
    }

    public function test_verifica_ventana_de_tolerancia_y_rechaza_codigos_fuera_de_ventana(): void
    {
        $service = app(TotpService::class);
        $secret = $service->generateSecret();
        $now = 1_765_000_000;

        $prevCode = $service->getCurrentCode($secret, $now - 30);
        $currCode = $service->getCurrentCode($secret, $now);
        $nextCode = $service->getCurrentCode($secret, $now + 30);
        $tooOldCode = $service->getCurrentCode($secret, $now - 90);

        $this->assertNotNull($service->verifyCode($secret, $prevCode, $now));
        $this->assertNotNull($service->verifyCode($secret, $currCode, $now));
        $this->assertNotNull($service->verifyCode($secret, $nextCode, $now));
        $this->assertNull($service->verifyCode($secret, $tooOldCode, $now));
        $this->assertNull($service->verifyCode($secret, '12345', $now));
        $this->assertNull($service->verifyCode($secret, 'abcdef', $now));
    }

    public function test_genera_y_consume_codigos_de_recuperacion_de_un_solo_uso(): void
    {
        $service = app(TotpService::class);
        $plainCodes = $service->generateRecoveryCodes();

        $this->assertCount(TotpService::RECOVERY_CODES_COUNT, $plainCodes);
        $this->assertCount(TotpService::RECOVERY_CODES_COUNT, array_unique($plainCodes));

        foreach ($plainCodes as $code) {
            $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        }

        $hashed = $service->hashRecoveryCodes($plainCodes);
        $this->assertNotContains($plainCodes[0], $hashed);

        // Acepta mayúsculas/minúsculas y sin guion.
        $remaining = $service->consumeRecoveryCode($hashed, strtolower(str_replace('-', '', $plainCodes[0])));
        $this->assertIsArray($remaining);
        $this->assertCount(TotpService::RECOVERY_CODES_COUNT - 1, $remaining);

        // El mismo código ya no puede volver a utilizarse.
        $this->assertNull($service->consumeRecoveryCode($remaining, $plainCodes[0]));
        $this->assertNull($service->consumeRecoveryCode($remaining, 'ZZZZ-ZZZZ'));
    }

    public function test_rechaza_secreto_base32_invalido(): void
    {
        $service = app(TotpService::class);

        $this->expectException(InvalidArgumentException::class);
        $service->getCurrentCode('INVALIDO!@#$');
    }
}
