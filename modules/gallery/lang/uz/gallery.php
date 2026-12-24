<?php

// На проверку носителю языка: «shortkod», «izoh» (подпись к фото).
return [
    'title' => 'Galereya',
    'no_albums' => 'Hozircha albomlar yo‘q.',
    'no_photos' => 'Albomda hozircha rasmlar yo‘q.',
    'count' => 'Rasmlar: :count',
    'photo' => ':total rasmdan :number-rasm',
    'all' => 'Barcha albomlar',
    'close' => 'Yopish',
    'previous' => 'Orqaga',
    'next' => 'Oldinga',
    'pages' => 'Albomlar sahifalari',
    'statuses' => [
        'draft' => 'Qoralama',
        'published' => 'E’lon qilingan',
    ],
    'albums' => [
        'title' => 'Galereya',
        'singular' => 'albom',
        'name' => 'Nomi',
        'slug' => 'Manzil',
        'slug_hint' => 'Albom /gallery/manzil sahifasida ochiladi. Sahifa yoki yozuvga joylashtirish uchun: :code',
        'shortcode' => 'Shortkod',
        'description' => 'Tavsif',
        'status' => 'Holati',
        'open' => 'Saytda ochish',
        'delete_hint' => 'Rasmlar media fayllarda qoladi.',
    ],
    'settings' => [
        'strip' => 'Yuklashda asl fayllardan suratga olish ma’lumotlarini (EXIF, GPS) o‘chirish',
        'strip_hint' => 'Joy, vaqt va kamera fayldan olib tashlanadi, sifat va burilish o‘zgarmaydi. Shu paytdan boshlab albomga yuklanadigan rasmlarga ta’sir qiladi. Media fayllardagi mavjud rasmlar o‘zgarmaydi.',
    ],
    'photos' => [
        'not_cleaned' => 'Ba’zi rasmlardan suratga olish ma’lumotlari o‘chirilmadi',
        'not_cleaned_hint' => 'Fayllar o‘zgarishsiz saqlandi, ularda suratga olingan joy bo‘lishi mumkin. Ularni oddiy JPEG sifatida saqlab, qayta yuklang.',
        'title' => 'Rasmlar',
        'singular' => 'rasm',
        'caption' => 'Izoh',
        'file' => 'Fayl',
        'files' => 'Rasmlar',
        'upload' => 'Rasm yuklash',
        'choose' => 'Media fayllardan tanlash',
        'added' => 'Qo‘shilgan rasmlar: :count',
        'delete_hint' => 'Rasm albomdan olib tashlanadi, fayl media fayllarda qoladi.',
    ],
];
