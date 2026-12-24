<?php

// На проверку носителю языка: «yo‘naltirish» (редирект), «ichki papka» (подпапка), «domen ildizi» (корень домена).
return [
    'title' => 'SEO',
    'social' => [
        'title' => 'Ijtimoiy tarmoqlardagi havolalar',
        'description' => 'Sayt havolasi ulashilganda odamlar nimani ko‘radi. Blog yozuvida uning muqovasi, sarlavhasi va tavsifi ko‘rsatiladi.',
        'image' => 'Standart rasm',
        'image_hint' => 'O‘z rasmi yo‘q sahifalar uchun. 1200 × 630 piksel, JPG yoki PNG.',
        'twitter' => 'X (Twitter) akkaunti',
    ],
    'robots' => [
        'description' => 'Qidiruv tizimlariga qayerga kirmaslik kerakligini aytadi. Manzili: :url',
        'hint' => 'Bo‘sh maydon: standart matn ishlatiladi, hammasiga ruxsat berilgan.',
        'subfolder' => 'Sayt ichki papkada joylashgan, qidiruv tizimlari esa robots.txt faylini faqat domen ildizida o‘qiydi. Bu satrlarni o‘sha yerdagi faylga qo‘shing.',
        'static_file' => 'public papkasida robots.txt fayli bor. Veb-server bu matn o‘rniga o‘sha faylni beradi. Faylni pastdagi tugma bilan o‘chiring.',
        'remove' => 'robots.txt faylini o‘chirish',
        'remove_warning' => 'Uning o‘rniga shu sahifadagi matn ishlaydi. Hozir faylda: :text',
        'removed' => 'Fayl o‘chirildi',
        'not_removed' => 'Faylni o‘chirib bo‘lmadi. public/robots.txt faylini xosting fayl menejerida o‘chiring.',
    ],
    'redirects' => [
        'title' => 'Yo‘naltirishlar',
        'singular' => 'yo‘naltirish',
        'from' => 'Eski manzil',
        'from_hint' => 'Sayt ildizidan, parametrlar bilan ham mumkin: /index.php?id=5. Bunday manzilli sahifa mavjud bo‘lsa ham, yo‘naltirish ishlaydi.',
        'to' => 'Yangi manzil',
        'to_hint' => 'Sayt sahifasi yoki boshqa saytning to‘liq manzili.',
        'hits' => 'O‘tishlar',
        'last_hit' => 'Oxirgi o‘tish',
        'errors' => [
            'from' => 'Shu saytning / bilan boshlanadigan manzilini kiriting.',
            'protected' => 'Bu manzildan yo‘naltirib bo‘lmaydi.',
            'exists' => 'Bu manzildan yo‘naltirish allaqachon bor.',
            'to' => '/ yoki https:// bilan boshlanadigan manzil kiriting.',
            'loop' => 'Yo‘naltirishlar eski manzilga qaytaradi.',
        ],
    ],
];
