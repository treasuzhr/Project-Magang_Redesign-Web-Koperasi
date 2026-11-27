<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LoginCaptchaController extends Controller
{
    public function issue(Request $request): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($index = 0; $index < 6; $index++) {
                $code .= $characters[random_int(0, strlen($characters) - 1)];
            }
        } while ($code === $request->session()->get('captcha_answer'));
        $request->session()->put('captcha_answer', $code);
        $request->session()->put('captcha_answer_created_at', now()->timestamp);

        return $code;
    }

    public function __invoke(Request $request): Response
    {
        $code = $request->session()->get('captcha_answer');
        $createdAt = $request->session()->get('captcha_answer_created_at');
        $isExpired = ! is_numeric($createdAt) || now()->timestamp - (int) $createdAt > 180;

        if ($request->boolean('refresh') || $isExpired || ! is_string($code) || ! preg_match('/\A[A-HJ-NP-Z2-9]{6}\z/', $code)) {
            $code = $this->issue($request);
        }

        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagepng')) {
            throw new \RuntimeException('Ekstensi GD diperlukan untuk menampilkan captcha login.');
        }

        $image = imagecreatetruecolor(220, 76);
        $background = imagecolorallocate($image, 245, 248, 242);
        imagefill($image, 0, 0, $background);
        imagealphablending($image, true);

        $colors = [
            imagecolorallocate($image, 14, 59, 43),
            imagecolorallocate($image, 49, 90, 37),
            imagecolorallocate($image, 76, 122, 16),
        ];
        $font = 5;

        for ($index = 0; $index < 6; $index++) {
            $glyphWidth = imagefontwidth($font);
            $glyphHeight = imagefontheight($font);
            $glyph = imagecreatetruecolor($glyphWidth, $glyphHeight);
            $transparent = imagecolorallocatealpha($glyph, 0, 0, 0, 127);
            imagefill($glyph, 0, 0, $transparent);
            imagesavealpha($glyph, true);
            imagestring($glyph, $font, 0, 0, $code[$index], $colors[$index % count($colors)]);

            $width = random_int(22, 27);
            $height = random_int(38, 44);
            $scaled = imagecreatetruecolor($width, $height);
            imagealphablending($scaled, false);
            $scaledTransparent = imagecolorallocatealpha($scaled, 0, 0, 0, 127);
            imagefill($scaled, 0, 0, $scaledTransparent);
            imagesavealpha($scaled, true);
            imagecopyresampled($scaled, $glyph, 0, 0, 0, 0, $width, $height, $glyphWidth, $glyphHeight);

            $rotated = imagerotate($scaled, random_int(-25, 25), $scaledTransparent);
            imagesavealpha($rotated, true);
            imagecopy(
                $image,
                $rotated,
                12 + ($index * 30) + random_int(-2, 2),
                random_int(12, 21),
                0,
                0,
                imagesx($rotated),
                imagesy($rotated),
            );
            imagedestroy($glyph);
            imagedestroy($scaled);
            imagedestroy($rotated);
        }

        $lineColor = imagecolorallocatealpha($image, 86, 119, 90, 55);
        imagesetthickness($image, 2);
        for ($line = 0; $line < 3; $line++) {
            imageline($image, random_int(0, 30), random_int(16, 60), random_int(190, 219), random_int(12, 62), $lineColor);
        }
        for ($curve = 0; $curve < 2; $curve++) {
            imagearc($image, random_int(50, 170), random_int(24, 54), random_int(45, 95), random_int(24, 44), random_int(0, 180), random_int(181, 359), $lineColor);
        }
        imagesetthickness($image, 1);
        $noiseColor = imagecolorallocatealpha($image, 76, 122, 16, 75);
        for ($dot = 0; $dot < 32; $dot++) {
            imagesetpixel($image, random_int(2, 217), random_int(2, 73), $noiseColor);
        }

        ob_start();
        imagepng($image);
        imagedestroy($image);
        $png = ob_get_clean();

        return response($png)->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
