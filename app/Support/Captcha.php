<?php

namespace App\Support;

/**
 * Captcha penjumlahan sederhana berbasis gambar (GD). Jawaban hanya ada di sesi server.
 */
class Captcha
{
    private const KUNCI = 'captcha_jawaban';

    public static function baru(): void
    {
        $a = random_int(2, 29);
        $b = random_int(2, 9);
        session()->put(self::KUNCI, ['a' => $a, 'b' => $b, 'hasil' => $a + $b]);
    }

    /** Cocokkan jawaban; setiap pengecekan menghabiskan soal agar tidak bisa dipakai ulang. */
    public static function cocok(mixed $jawaban): bool
    {
        $soal = session()->pull(self::KUNCI);

        return $soal !== null
            && is_scalar($jawaban)
            && preg_match('/^\s*\d{1,3}\s*$/', (string) $jawaban) === 1
            && (int) $jawaban === $soal['hasil'];
    }

    public static function gambar(): string
    {
        if (! session()->has(self::KUNCI)) {
            self::baru();
        }
        $soal = session()->get(self::KUNCI);

        $w = 260;
        $h = 90;
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocate($img, 238, 241, 245));

        for ($i = 0; $i < 4; $i++) {
            $c = imagecolorallocate($img, random_int(170, 225), random_int(170, 225), random_int(170, 225));
            imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
        }
        for ($i = 0; $i < 120; $i++) {
            imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), imagecolorallocate($img, random_int(100, 200), random_int(100, 200), random_int(100, 200)));
        }

        $teks = [(string) $soal['a'], '+', (string) $soal['b']];
        $x = 18;
        foreach ($teks as $t) {
            foreach (str_split($t) as $ch) {
                $warna = imagecolorallocate($img, random_int(10, 120), random_int(10, 120), random_int(10, 120));
                self::huruf($img, $ch, $x, random_int(16, 22), $warna);
                $x += 46;
            }
            $x += 8;
        }
        for ($i = 0; $i < 1; $i++) {
            imageline($img, random_int(0, 40), random_int(10, $h - 10), random_int($w - 40, $w), random_int(10, $h - 10), imagecolorallocate($img, random_int(0, 150), random_int(0, 150), random_int(0, 150)));
        }

        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** Huruf bawaan GD diperbesar dengan resampling agar mudah dibaca manusia. */
    private static function huruf(\GdImage $img, string $ch, int $x, int $y, int $warna): void
    {
        $kecil = imagecreatetruecolor(9, 15);
        imagesavealpha($kecil, true);
        imagefill($kecil, 0, 0, imagecolorallocatealpha($kecil, 0, 0, 0, 127));
        imagestring($kecil, 5, 0, 0, $ch, imagecolorallocate($kecil, 0, 0, 0));
        $skala = random_int(44, 50);
        $lebar = (int) ($skala * 9 / 15 * 1.25);
        $besar = imagecreatetruecolor($lebar, $skala);
        imagesavealpha($besar, true);
        imagefill($besar, 0, 0, imagecolorallocatealpha($besar, 0, 0, 0, 127));
        imagecopyresized($besar, $kecil, 0, 0, 0, 0, $lebar, $skala, 9, 15);
        // Warnai piksel huruf dengan warna acak.
        for ($i = 0; $i < $lebar; $i++) {
            for ($j = 0; $j < $skala; $j++) {
                if (((imagecolorat($besar, $i, $j) >> 24) & 127) < 60) {
                    imagesetpixel($img, $x + $i, $y + $j, $warna);
                }
            }
        }
    }
}
