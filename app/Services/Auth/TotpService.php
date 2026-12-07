<?php

declare(strict_types=1);

namespace App\Services\Auth;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

/**
 * Servicio TOTP compatible con RFC 6238 / RFC 4226 (Google Authenticator, Aegis, Authy)
 * con generación 100 % local de códigos QR en SVG y códigos de recuperación de un solo uso.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const SECRET_LENGTH = 32;

    public const DIGITS = 6;

    public const PERIOD = 30;

    public const WINDOW = 1;

    public const RECOVERY_CODES_COUNT = 8;

    public function generateSecret(int $length = self::SECRET_LENGTH): string
    {
        $bytes = random_bytes($length);
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[ord($bytes[$i]) & 31];
        }

        return $secret;
    }

    public function formatSecretForManualEntry(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    public function getCurrentCode(string $secret, ?int $timestamp = null): string
    {
        $timeSlice = intdiv($timestamp ?? time(), self::PERIOD);

        return $this->codeForTimeSlice($secret, $timeSlice);
    }

    /**
     * Valida un código TOTP de 6 dígitos dentro de una ventana de ±1 período (30 s).
     * Devuelve el time-slice validado (para protección anti-replay) o null si es inválido.
     */
    public function verifyCode(string $secret, string $code, ?int $timestamp = null): ?int
    {
        $normalized = preg_replace('/[\s-]+/', '', $code) ?? '';

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $normalized)) {
            return null;
        }

        $currentSlice = intdiv($timestamp ?? time(), self::PERIOD);

        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            $slice = $currentSlice + $offset;
            if ($slice < 0) {
                continue;
            }

            if (hash_equals($this->codeForTimeSlice($secret, $slice), $normalized)) {
                return $slice;
            }
        }

        return null;
    }

    public function provisioningUri(string $accountEmail, string $secret, ?string $issuer = null): string
    {
        $resolvedIssuer = $issuer ?: (string) config('app.name', 'Centinela');
        $label = rawurlencode($resolvedIssuer).':'.rawurlencode($accountEmail);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            rawurlencode(strtoupper($secret)),
            rawurlencode($resolvedIssuer),
            self::DIGITS,
            self::PERIOD,
        );
    }

    public function qrCodeSvg(string $provisioningUri, int $size = 200): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 1),
            new SvgImageBackEnd,
        );

        $svg = (new Writer($renderer))->writeString($provisioningUri);
        $cleanSvg = preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;

        return trim($cleanSvg);
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = self::RECOVERY_CODES_COUNT): array
    {
        $alphabetLength = strlen(self::RECOVERY_ALPHABET);
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $partA = '';
            $partB = '';
            for ($j = 0; $j < 4; $j++) {
                $partA .= self::RECOVERY_ALPHABET[random_int(0, $alphabetLength - 1)];
                $partB .= self::RECOVERY_ALPHABET[random_int(0, $alphabetLength - 1)];
            }
            $codes[] = "{$partA}-{$partB}";
        }

        return $codes;
    }

    public function hashRecoveryCode(string $code): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    /**
     * @param  list<string>  $plainCodes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_values(array_map(
            fn (string $code): string => $this->hashRecoveryCode($code),
            $plainCodes,
        ));
    }

    /**
     * Valida y consume (un solo uso) un código de recuperación en tiempo constante.
     * Devuelve la lista restante de hashes o null si el código no coincide.
     *
     * @param  list<string>  $hashedCodes
     * @return list<string>|null
     */
    public function consumeRecoveryCode(array $hashedCodes, string $inputCode): ?array
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $inputCode) ?? '');
        if (strlen($normalized) < 8) {
            return null;
        }

        $candidateHash = hash_hmac('sha256', $normalized, (string) config('app.key'));
        $matchedIndex = null;

        foreach ($hashedCodes as $index => $storedHash) {
            if (is_string($storedHash) && hash_equals($storedHash, $candidateHash)) {
                $matchedIndex = $index;
            }
        }

        if ($matchedIndex === null) {
            return null;
        }

        unset($hashedCodes[$matchedIndex]);

        return array_values($hashedCodes);
    }

    private function codeForTimeSlice(string $secret, int $timeSlice): string
    {
        $binaryKey = $this->base32Decode($secret);
        $high = ($timeSlice >> 32) & 0xFFFFFFFF;
        $low = $timeSlice & 0xFFFFFFFF;
        $binaryTime = pack('N2', $high, $low);

        $hash = hash_hmac('sha1', $binaryTime, $binaryKey, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $binaryCode = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $otp = $binaryCode % (10 ** self::DIGITS);

        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $cleaned = strtoupper(preg_replace('/[\s=-]+/', '', $secret) ?? '');
        if ($cleaned === '') {
            throw new InvalidArgumentException('La clave secreta Base32 no puede estar vacía.');
        }

        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $length = strlen($cleaned);
        for ($i = 0; $i < $length; $i++) {
            $position = strpos(self::BASE32_ALPHABET, $cleaned[$i]);
            if ($position === false) {
                throw new InvalidArgumentException('La clave secreta contiene caracteres Base32 inválidos.');
            }

            $buffer = ($buffer << 5) | $position;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
