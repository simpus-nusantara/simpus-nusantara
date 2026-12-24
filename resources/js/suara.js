/** Suara panggilan antrean dari peramban: nada bel dan ucapan bahasa Indonesia. */
let audio = null;

/** Peramban baru mengizinkan suara setelah ada klik, jadi ini dipanggil dari tombol. */
export async function siapkanSuara() {
    const Konteks = window.AudioContext ?? window.webkitAudioContext;
    if (Konteks) {
        audio ??= new Konteks();
        await audio.resume();
    }
}

/** Nada bel dua ketukan sebelum panggilan. */
export function bel() {
    if (!audio) return Promise.resolve();

    [880, 660].forEach((frekuensi, i) => {
        const mulai = audio.currentTime + i * 0.45;
        const nada = audio.createOscillator();
        const volume = audio.createGain();
        nada.frequency.value = frekuensi;
        volume.gain.setValueAtTime(0.4, mulai);
        volume.gain.exponentialRampToValueAtTime(0.001, mulai + 0.9);
        nada.connect(volume).connect(audio.destination);
        nada.start(mulai);
        nada.stop(mulai + 0.9);
    });

    return new Promise((selesai) => setTimeout(selesai, 1400));
}

/**
 * Contoh: "A-007" -> "Nomor antrean A 7, atas nama Budi Santoso, silakan menuju Poli Umum".
 * Selesai setelah ucapan berakhir.
 */
export function bacakan(nomor, poli, nama) {
    if (!('speechSynthesis' in window) || !nomor) return Promise.resolve();

    const [huruf, angka] = String(nomor).split('-');
    const teks = [
        `Nomor antrean ${huruf} ${parseInt(angka, 10) || angka}`,
        // Huruf kecil agar nama berhuruf kapital tidak dieja.
        nama && `atas nama ${nama.toLowerCase()}`,
        poli && `silakan menuju ${poli}`,
    ].filter(Boolean).join(', ');
    const ucapan = new SpeechSynthesisUtterance(teks);
    ucapan.lang = 'id-ID';
    ucapan.voice = window.speechSynthesis.getVoices().find((v) => v.lang.replace('_', '-') === 'id-ID') ?? null;
    ucapan.rate = 0.9;

    return new Promise((selesai) => {
        // Sebagian peramban tidak pernah mengirim "end"; antrean suara tidak boleh macet.
        const batas = setTimeout(selesai, 15000);
        ucapan.onend = ucapan.onerror = () => {
            clearTimeout(batas);
            selesai();
        };
        window.speechSynthesis.cancel();
        window.speechSynthesis.speak(ucapan);
    });
}
