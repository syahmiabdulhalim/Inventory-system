<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Codes from an authenticator app (TOTP, RFC 6238), with one-time recovery codes for a lost phone. */
class TwoFactor
{
    public function __construct(private Google2FA $google = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->google->generateSecretKey(32);
    }

    /** The QR code the app scans, as SVG (shapes only, no text from the user). */
    public function qrSvg(User $user): string
    {
        $url = $this->google->getQRCodeUrl(config('app.name'), $user->email, $user->two_factor_secret);

        return (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);
    }

    /** A 6-digit code from the app, allowed 30 seconds either side; each code works once. */
    public function verify(User $user, ?string $code): bool
    {
        $code = preg_replace('/\D/', '', (string) $code);
        if (strlen($code) !== 6 || ! $user->two_factor_secret) {
            return false;
        }
        $key = 'two-factor-step:'.$user->id;
        $step = $this->google->verifyKeyNewer($user->two_factor_secret, $code, Cache::get($key), 1);
        if ($step === false) {
            return false;
        }
        Cache::put($key, $step === true ? $this->google->getTimestamp() : $step, now()->addMinutes(5));

        return true;
    }

    /** Uses up a recovery code; spaces and case don't matter. */
    public function useRecoveryCode(User $user, ?string $code): bool
    {
        $code = strtolower(preg_replace('/\s+/', '', (string) $code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = collect($codes)->search(fn ($saved) => hash_equals($saved, $code));
        if ($code === '' || $index === false) {
            return false;
        }
        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => strtolower(Str::random(5).'-'.Str::random(5)))->all();
    }
}
