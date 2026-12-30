<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Isi kop surat ditulis lewat editor lalu dicetak apa adanya, jadi HTML-nya disaring dulu:
 * hanya elemen tata letak, gaya yang aman, dan gambar yang diunggah ke SIMPUS sendiri.
 */
class KopSurat
{
    public static function bersihkan(?string $html): ?string
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(200_000)->allowRelativeMedias()
            ->withAttributeSanitizer(new class implements AttributeSanitizerInterface
            {
                private const GAYA = ['text-align', 'width', 'height', 'aspect-ratio', 'font-size', 'font-family', 'color', 'background-color', 'border', 'border-color', 'border-style', 'border-width', 'margin-left', 'margin-right', 'float',
                    'margin', 'margin-top', 'margin-bottom', 'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
                    'border-top', 'border-bottom', 'border-left', 'border-right', 'border-collapse', 'line-height', 'letter-spacing', 'font-weight', 'font-style',
                    'text-transform', 'text-decoration', 'vertical-align', 'max-width', 'display', 'justify-content', 'align-items', 'gap', 'flex'];

                public function getSupportedElements(): ?array
                {
                    return null;
                }

                public function getSupportedAttributes(): array
                {
                    return ['style', 'src'];
                }

                public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
                {
                    if ($attribute === 'src') {
                        return preg_match('#^/dokumen/kop/[A-Za-z0-9]+\.(png|jpe?g)$#', $value) === 1 ? $value : null;
                    }

                    $aman = [];
                    foreach (explode(';', $value) as $baris) {
                        [$nama, $isi] = array_pad(array_map(trim(...), explode(':', $baris, 2)), 2, '');

                        if (in_array(strtolower($nama), self::GAYA, true) && preg_match('/^[\w #.,%()\/\'"-]+$/', $isi) === 1 && stripos($isi, 'url') === false) {
                            $aman[] = strtolower($nama).':'.$isi;
                        }
                    }

                    return $aman ? implode(';', $aman) : null;
                }
            });

        foreach (['div', 'p', 'h1', 'h2', 'h3', 'h4', 'span', 'strong', 'b', 'i', 'em', 'u', 's', 'br', 'hr', 'ul', 'ol', 'li', 'figure', 'figcaption', 'thead', 'tbody', 'tr', 'colgroup', 'col'] as $elemen) {
            $config = $config->allowElement($elemen, ['class', 'style']);
        }
        $config = $config->allowElement('table', ['class', 'style', 'border', 'cellpadding', 'cellspacing', 'width', 'align'])
            ->allowElement('td', ['class', 'style', 'colspan', 'rowspan', 'width', 'align', 'valign'])
            ->allowElement('th', ['class', 'style', 'colspan', 'rowspan', 'width', 'align', 'valign'])
            ->allowElement('img', ['class', 'style', 'src', 'alt', 'width', 'height']);

        $bersih = trim((new HtmlSanitizer($config))->sanitizeFor('body', (string) $html));

        return $bersih === '' ? null : $bersih;
    }
}
