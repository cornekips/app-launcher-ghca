<?php

declare(strict_types=1);

namespace Ghca\Platforms\Auth;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use OTPHP\TOTP;

/**
 * TOTP secret/QR generation and verification, using locally-generated
 * SVG QR codes (the shared secret never leaves the server, unlike
 * third-party QR rendering APIs).
 */
final class TwoFactor
{
    public function __construct(private string $issuer)
    {
    }

    public function generateSecret(string $accountLabel): TOTP
    {
        $totp = TOTP::generate();
        $totp->setLabel($accountLabel);
        $totp->setIssuer($this->issuer);
        return $totp;
    }

    public function fromSecret(string $secret, string $accountLabel): TOTP
    {
        $totp = TOTP::createFromSecret($secret);
        $totp->setLabel($accountLabel);
        $totp->setIssuer($this->issuer);
        return $totp;
    }

    public function verify(string $secret, string $accountLabel, string $code): bool
    {
        $code = trim($code);
        if ($code === '' || !preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $totp = $this->fromSecret($secret, $accountLabel);
        return $totp->verify($code, null, 1);
    }

    public function qrCodeSvg(TOTP $totp): string
    {
        $renderer = new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd());
        $writer = new Writer($renderer);
        return $writer->writeString($totp->getProvisioningUri());
    }
}
