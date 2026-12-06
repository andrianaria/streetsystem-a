(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.RollRockReportUtils = factory();
    }
}(this, function () {
    function toYMD(date) {
        if (!(date instanceof Date) || isNaN(date.getTime())) return '';
        return date.getFullYear() + '-' + ('0' + (date.getMonth() + 1)).slice(-2) + '-' + ('0' + date.getDate()).slice(-2);
    }

    function parseYMD(value) {
        if (value instanceof Date) return value;
        var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || '').slice(0, 10));
        if (!match) return null;
        var date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
        return date.getFullYear() === Number(match[1]) && date.getMonth() === Number(match[2]) - 1 && date.getDate() === Number(match[3]) ? date : null;
    }

    function validDateRange(start, end) {
        return /^\d{4}-\d{2}-\d{2}$/.test(start) && /^\d{4}-\d{2}-\d{2}$/.test(end) && start <= end;
    }

    function presetRange(now, preset) {
        now = now instanceof Date && !isNaN(now.getTime()) ? now : new Date();
        var start;
        var end;
        if (preset === 'previous_month') {
            start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            end = new Date(now.getFullYear(), now.getMonth(), 0);
        } else if (preset === 'current_year') {
            start = new Date(now.getFullYear(), 0, 1);
            end = now;
        } else if (preset === 'previous_year') {
            start = new Date(now.getFullYear() - 1, 0, 1);
            end = new Date(now.getFullYear() - 1, 11, 31);
        } else {
            start = new Date(now.getFullYear(), now.getMonth(), 1);
            end = now;
            preset = 'current_month';
        }
        return { preset: preset, start: toYMD(start), end: toYMD(end) };
    }

    var DAILY_MOTIVATIONS = [
        { emoji: '(^_^)/', text: 'Hidup itu seperti kerupuk, kena air mata langsung melempem.' },
        { emoji: '(ง\'̀-\'́)ง', text: 'Uang memang bukan segalanya, tapi segalanya butuh uang.' },
        { emoji: '(ﾉ◕ヮ◕)ﾉ*:･ﾟ✧', text: 'Rajin pangkal pandai, rebahan pangkal nyaman.' },
        { emoji: '(•̀ᴗ•́)و', text: 'Jangan mengejar yang pergi, nanti lupa jam pulang.' },
        { emoji: '(⌐■_■)', text: 'Dompet kosong itu sunyi, bahkan jangkrik ikut hemat.' },
        { emoji: '(づ｡◕‿‿◕｡)づ', text: 'Kalau hati kosong, jangan diisi chat mantan.' },
        { emoji: '(ง ื▿ ื)ว', text: 'Rencana hari ini: bertahan sampai jam makan.' },
        { emoji: '(｡•̀ᴗ-)✧', text: 'Aku bukan malas, cuma sedang menghemat gerakan.' },
        { emoji: '(￣▽￣)b', text: 'Dewasa itu tahu kapan serius, kapan pura-pura paham.' },
        { emoji: '(っ˘ڡ˘ς)', text: 'Perut kenyang belum tentu bahagia, tapi lumayan dekat.' },
        { emoji: '(¬‿¬)', text: 'Jodoh memang tidak ke mana, tapi kamu juga jangan ke mana-mana.' },
        { emoji: '(づ￣ ³￣)づ', text: 'Jangan terlalu serius, nanti hidup merasa menang.' },
        { emoji: '(•_•)', text: 'Hari ini mungkin biasa, yang penting tidak luar biasa mahal.' },
        { emoji: '(งツ)ว', text: 'Kalau hidup terasa berat, mungkin kebanyakan bawa perasaan.' },
        { emoji: 'ヽ(•‿•)ノ', text: 'Semangat itu gratis, makanya sering habis duluan.' },
        { emoji: '(๑•̀ㅂ•́)و✧', text: 'Jangan takut memulai, saldo akhir bulan lebih menakutkan.' },
        { emoji: '(ಥ‿ಥ)', text: 'Kadang butuh pelukan, kadang cukup tanggal gajian.' },
        { emoji: '(づ￣ ³￣)づ', text: 'Kalau dia membuatmu bingung, mungkin itu jawabannya.' },
        { emoji: '(ﾉ◕ヮ◕)ﾉ', text: 'Kamu tidak tertinggal, cuma mengambil jalan memutar.' },
        { emoji: '(¬_¬)', text: 'Jangan tunggu chat dia, tunggu promo ongkir saja.' },
        { emoji: '(•̀ᴗ•́)و ̑̑', text: 'Satu kebaikan sehari, biar karma tidak bingung.' },
        { emoji: '(^人^)', text: 'Semoga yang naik hari ini mood, bukan cuma harga.' },
        { emoji: '(☞ﾟヮﾟ)☞', text: 'Pilih pasangan yang menenangkan, bukan yang menambah notifikasi.' },
        { emoji: '(ง°ل͜°)ง', text: 'Boleh berharap tinggi, asal punya tangga.' },
        { emoji: '(o_O)', text: 'Kalau hidup terasa random, berarti episodenya belum selesai.' },
        { emoji: '(｡•́‿•̀｡)', text: 'Tidak semua yang pergi harus dikejar, mungkin memang buru-buru.' },
        { emoji: '(づ｡◕‿‿◕｡)づ', text: 'Berdamai dengan masa lalu, biar masa depan tidak ikut capek.' },
        { emoji: 'ヾ(⌐■_■)ノ♪', text: 'Kalau belum kaya, minimal jangan miskin senyum.' },
        { emoji: '(￣^￣)ゞ', text: 'Misi hari ini: tetap waras sampai jam pulang.' },
        { emoji: '(ﾉ≧∀≦)ﾉ', text: 'Kalau belum dapat jodoh, minimal dapat tempat parkir.' }
    ];

    function dailyMotivation(date) {
        date = date instanceof Date && !isNaN(date.getTime()) ? date : new Date();
        var dateKey = date.getFullYear() * 10000 + (date.getMonth() + 1) * 100 + date.getDate();
        return DAILY_MOTIVATIONS[dateKey % DAILY_MOTIVATIONS.length];
    }

    return {
        toYMD: toYMD,
        parseYMD: parseYMD,
        validDateRange: validDateRange,
        presetRange: presetRange,
        dailyMotivation: dailyMotivation
    };
}));
