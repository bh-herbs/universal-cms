<?php

return [
    'switcher' => 'Languages',
    'translations' => 'Translations',
    'title' => ':title: :language',
    'status' => 'Status of the translation',
    'status_hint' => 'A translation is visible only while the entry itself is published.',
    'states' => [
        'none' => 'no translation',
        'draft' => 'draft',
        'published' => 'published',
    ],
    'publishing' => 'Publishing',
    'slug' => 'Address in this language',
    'slug_hint' => 'Empty: made from the title.',
    'slug_taken' => 'Another entry already has this address in this language.',
    'save' => 'Save the translation',
    'saved' => 'The translation is saved',
    'back' => 'Back',
    'view' => 'Open on the site',
    'delete' => 'Delete the translation',
    'settings_hint' => 'An empty field shows the text of the main language.',
    'extra' => 'Other languages of the site',
    'extra_hint' => 'Their pages open with a prefix, such as /uz/about. The admin panel stays in the main language.',
    'main_fixed' => 'The site already has translations, so the main language cannot be changed. Delete the translations first.',
    'address_taken' => 'The address :address is used by a page of the site. Change it first, then turn on the language.',
];
