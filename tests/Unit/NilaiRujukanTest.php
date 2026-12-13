<?php

use App\Support\NilaiRujukan as N;

test('rentang numerik menandai tinggi dan rendah, mengikuti jenis kelamin', function () {
    expect(N::tandai('L: 13,0–17,0; P: 12,0–15,0', '12,5', 'L'))->toBe('L')
        ->and(N::tandai('L: 13,0–17,0; P: 12,0–15,0', '12,5', 'P'))->toBeNull()
        ->and(N::tandai('L: 13,0–17,0; P: 12,0–15,0', '16', 'P'))->toBe('H')
        ->and(N::tandai('L: 13,0–17,0; P: 12,0–15,0', '14', 'L'))->toBeNull()
        // Jenis kelamin tidak diketahui pada rujukan khusus L/P: tidak ditandai.
        ->and(N::tandai('L: 13,0–17,0; P: 12,0–15,0', '5', null))->toBeNull();
});

test('batas atas dan bawah, serta format angka Indonesia', function () {
    expect(N::tandai('< 200', '250'))->toBe('H')->and(N::tandai('< 200', '199'))->toBeNull()
        ->and(N::tandai('> 40', '35'))->toBe('L')->and(N::tandai('> 40', '41'))->toBeNull()
        // 4.000 adalah empat ribu, bukan empat koma nol.
        ->and(N::tandai('4.000–10.000', '3.500'))->toBe('L')->and(N::tandai('4.000–10.000', '5000'))->toBeNull()
        ->and(N::tandai('1,003–1,030', '1,040'))->toBe('H');
});

test('hasil kualitatif dan rujukan yang tidak dikenali', function () {
    expect(N::tandai('Negatif', 'Positif (+)'))->toBe('A')->and(N::tandai('Negatif', 'negatif'))->toBeNull()
        ->and(N::tandai('Non-reaktif', 'Reaktif'))->toBe('A')
        ->and(N::tandai('Kuning', 'Merah'))->toBeNull()
        ->and(N::tandai(null, '10'))->toBeNull()->and(N::tandai('< 200', ''))->toBeNull()->and(N::tandai('< 200', 'abc'))->toBeNull();
});
