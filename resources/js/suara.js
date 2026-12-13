/** Membacakan panggilan antrean dengan suara peramban (bahasa Indonesia). Contoh: "A-007" -> "Nomor antrean A tujuh". */
export function bacakan(nomor, poli) {
    if (!('speechSynthesis' in window) || !nomor) return;

    const [huruf, angka] = String(nomor).split('-');
    const teks = `Nomor antrean ${huruf} ${parseInt(angka, 10) || angka}${poli ? `, silakan menuju ${poli}` : ''}`;
    const ucapan = new SpeechSynthesisUtterance(teks);
    ucapan.lang = 'id-ID';
    ucapan.rate = 0.9;
    window.speechSynthesis.cancel();
    window.speechSynthesis.speak(ucapan);
}
